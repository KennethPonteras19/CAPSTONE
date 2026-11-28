// Client-only regression fixture using local components/CSS/JS; does not render Blade.
// Run: node tests/Browser/workspace-shell.cjs (Chrome installed, or CHROME_PATH set).
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const http = require('node:http');
const {spawn} = require('node:child_process');
const root = path.resolve(__dirname, '../..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const clean = html => html.replace(/^@props[^\n]*\n/, '').replace(/{{[\s\S]*?}}/g, 'Staff Member').replace(/@csrf/g, '');
const logoutConfirmation = read('resources/views/partials/logout-confirmation.blade.php').replace(/^@once\s*|@endonce\s*$/g, '');
const account = clean(read('resources/views/components/workspace-account.blade.php'))
    .replace(/@if\(\$account\?->single_session_exempt\)[\s\S]*?@endif/, '')
    .replace(/@if\(\$loginUrl\)[\s\S]*?@else\s*/, '')
    .replace("@include('partials.logout-confirmation')", logoutConfirmation)
    .replace(/^\s*@(?:unless\(\$loginUrl\)|endif|endunless)\s*$/gm, '');
const toggle = read('resources/views/components/sidebar-toggle.blade.php');
let form = read('resources/views/staff/customers.blade.php').split('id="customerForm"')[1].split('</section>')[0];
form = form.slice(form.indexOf('<form')).replace(/{{[\s\S]*?}}/g, '').replace(/@error[^\n]*@enderror/g, '').replace(/@[^\n]*/g, '');
const links = Array.from({length: 16}, (_, i) => `<li><a href="#module-${i}" aria-label="Module ${i}" title="Module ${i}"><i aria-hidden="true">◈</i><span>Module ${i}</span></a></li>`).join('');
const css = files => files.map(file => `<style>${read('public/css/' + file)}</style>`).join('');
function html(customer) {
    const styles = customer ? css(['costumerkiosk_css/base.css', 'customer-workspace.css', 'app.css', 'workspace-shell.css']) : css(['staff/staff-dashboard.css', 'staff/staff-workspace.css', 'admin-sidebar.css', 'app.css', 'workspace-shell.css']);
    const sidebar = customer
        ? `<aside class="sidebar">${toggle}<div class="brand"><div>TMTA Store</div></div><nav class="navigation">${Array.from({length: 8}, (_, i) => `<a class="nav-item" aria-label="Page ${i}" title="Page ${i}" href="#"><svg class="customer-nav-icon" viewBox="0 0 24 24"><circle cx="12" cy="12" r="8"/></svg><span>Page ${i}</span></a>`).join('')}</nav><div class="customer-account">${account}</div></aside>`
        : `<aside class="admin-sidebar">${toggle}<div class="admin-sidebar-brand"><a href="#"><h2 class="admin-sidebar-name">TMTA Hardware</h2></a></div><ul class="admin-sidebar-menu">${links}</ul><div class="admin-sidebar-logout">${account}</div></aside>`;
    return `<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">${styles}${css(['logout-confirmation.css'])}<script>${read('public/js/workspace-shell.js')}</script></head><body class="dashboard-theme ${customer ? 'customer-theme' : 'admin-workspace staff-workspace'}">${sidebar}<main class="${customer ? 'main-content' : 'workspace-main'}"><section class="panel staff-recent-orders"><h2>Recent Orders</h2><div class="table-scroll"><table class="workspace-table"><thead><tr><th>Receipt</th><th>Customer</th></tr></thead><tbody><tr><td>ORDER-001</td><td>Customer</td></tr></tbody></table></div><nav class="workspace-pagination"><p class="pagination-summary">Page 2 of 3 · 35 records</p><div class="pagination-pages"><a class="button secondary">1</a><span class="pagination-current">2</span><a class="button secondary">3</a></div></nav></section><section class="panel">${form}</section></main><script>${read('public/js/logout-confirmation.js')}</script><script>window.fixtureReady=true;</script></body></html>`;
}
const server = http.createServer((req, res) => {res.setHeader('Content-Type', 'text/html'); res.end(html(req.url.includes('customer')));});
const profile = fs.mkdtempSync(path.join(os.tmpdir(), 'tmta-shell-'));
let browser, socket;
(async () => {
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    browser = spawn(process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe', ['--headless=new', '--no-first-run', '--no-default-browser-check', '--remote-debugging-port=0', '--user-data-dir=' + profile, 'about:blank'], {windowsHide: true, stdio: ['ignore', 'ignore', 'pipe']});
    const endpoint = await new Promise((resolve, reject) => {
        let output = ''; browser.on('error', reject);
        browser.stderr.on('data', chunk => {output += chunk; const match = output.match(/DevTools listening on (ws:\/\/[^\s]+)/); if (match) resolve(match[1]);});
        setTimeout(() => reject(new Error('Chrome launch timed out')), 15000).unref();
    });
    const targets = await fetch(new URL('/json/list', endpoint.replace('ws:', 'http:'))).then(response => response.json());
    socket = new WebSocket(targets.find(target => target.type === 'page').webSocketDebuggerUrl);
    await new Promise(resolve => socket.addEventListener('open', resolve, {once: true}));
    let id = 0; const pending = new Map();
    socket.addEventListener('message', event => {const result = JSON.parse(event.data); if (pending.has(result.id)) {pending.get(result.id)(result); pending.delete(result.id);}});
    const send = (method, params = {}) => new Promise(resolve => {const key = ++id; pending.set(key, resolve); socket.send(JSON.stringify({id: key, method, params}));});
    const evaluate = async expression => {
        const result = await send('Runtime.evaluate', {expression, awaitPromise: true, returnByValue: true});
        if (result.result.exceptionDetails) throw new Error(result.result.exceptionDetails.exception?.description || result.result.exceptionDetails.text);
        return result.result.result.value;
    };
    for (const role of ['staff', 'customer']) {
        await send('Page.navigate', {url: `http://127.0.0.1:${server.address().port}/${role}`});
        for (let attempt = 0; attempt < 100; attempt++) {
            if (await evaluate('Boolean(window.fixtureReady)')) break;
            await new Promise(resolve => setTimeout(resolve, 30));
        }
        for (const width of [1920, 1440, 1366, 1024, 768, 390, 320]) {
            await send('Emulation.setDeviceMetricsOverride', {width, height: 900, deviceScaleFactor: 1, mobile: width < 600});
            console.log(await evaluate(`(() => {
                const assert = (value, message) => {if (!value) throw new Error('${role} ${width}: ' + message);};
                const root = document.documentElement;
                const sidebar = document.querySelector('${role === 'staff' ? '.admin-sidebar' : '.sidebar'}');
                const toggle = document.querySelector('[data-sidebar-toggle]');
                const theme = document.querySelector('[data-theme-toggle]');
                root.dataset.sidebarCollapsed = 'false';
                const expandedWidth = sidebar.getBoundingClientRect().width;
                toggle.click();
                assert(toggle.getAttribute('aria-expanded') === 'false', 'Collapse button state');
                if (${width} > 768) assert(sidebar.getBoundingClientRect().width < expandedWidth, 'Sidebar shrinks');
                else assert(getComputedStyle(document.querySelector('${role === 'staff' ? '.admin-sidebar-menu' : '.navigation'}')).display === 'none', 'Mobile menu folds');
                assert(sidebar.scrollWidth <= sidebar.clientWidth + (${width} > 768 ? 15 : 1), 'Only edge handle extends beyond collapsed sidebar');
                const handle = toggle.getBoundingClientRect();
                assert(handle.width === 28 && handle.height === 44, 'Slim edge handle dimensions');
                assert(handle.left >= 0 && handle.right <= innerWidth, 'Handle stays in viewport');
                assert(toggle.contains(document.elementFromPoint(handle.left + handle.width / 2, handle.top + handle.height / 2)), 'Handle remains clickable');
                toggle.click();
                assert(sidebar.getBoundingClientRect().width === expandedWidth, 'Sidebar expands');
                const oldTheme = root.dataset.theme; theme.click();
                assert(root.dataset.theme !== oldTheme, 'Theme toggles');
                assert(localStorage.getItem('tmta-theme') === root.dataset.theme, 'Theme preference saved');
                assert(theme.getAttribute('aria-pressed') === String(root.dataset.theme === 'dark'), 'Accessible theme state');
                assert(getComputedStyle(document.querySelector('.panel')).backgroundColor === (root.dataset.theme === 'dark' ? 'rgb(26, 41, 61)' : 'rgb(255, 255, 255)'), 'Panel colors follow theme');
                for (const button of document.querySelectorAll('.workspace-account-actions button')) {
                    const box = button.getBoundingClientRect(), account = sidebar.getBoundingClientRect();
                    assert(box.width >= 44 && box.height >= 44, 'Touch target size');
                    assert(box.left >= account.left && box.right <= account.right + 1, 'Account buttons fit sidebar');
                }
                const form = document.querySelector('[data-customer-contact-form]');
                form.elements.name.value = '<script>bad</script>';
                assert(!form.elements.name.checkValidity(), 'Name rejects markup');
                form.elements.name.value = 'José Dela Cruz';
                assert(form.elements.name.checkValidity(), 'Unicode name accepted');
                form.elements.phone.value = '09170000000'; form.elements.backup_phone.value = '+63 917 000 0000';
                form.dispatchEvent(new Event('input'));
                assert(!form.elements.backup_phone.checkValidity(), 'Equivalent backup number rejected');
                form.elements.backup_phone.value = '09170000001'; form.dispatchEvent(new Event('input'));
                assert(form.checkValidity(), 'Distinct contact numbers accepted');
                if ('${role}' === 'staff') {
                    assert(getComputedStyle(document.querySelector('th')).backgroundColor === (root.dataset.theme === 'dark' ? 'rgb(41, 65, 94)' : 'rgb(207, 222, 239)'), 'Darker table headings follow theme');
                    const pager = document.querySelector('.workspace-pagination').getBoundingClientRect();
                    const pages = document.querySelector('.pagination-pages').getBoundingClientRect();
                    assert(Math.abs(pager.left + pager.width / 2 - pages.left - pages.width / 2) < 1, 'Pagination centered');
                }
                return 'PASS: ${role} ${width}px theme, collapse, account controls, validation';
            })()`));
            if (process.env.WORKSPACE_SCREENSHOT && [1366, 390].includes(width)) {
                await new Promise(resolve => setTimeout(resolve, 200));
                const capture = await send('Page.captureScreenshot', {format: 'png'});
                fs.writeFileSync(`${process.env.WORKSPACE_SCREENSHOT}-${role}-${width}.png`, Buffer.from(capture.result.data, 'base64'));
            }
        }
        console.log(await evaluate(`(async () => {
            const form = document.querySelector('[data-confirm-logout]');
            const trigger = form.querySelector('button');
            const dialog = document.querySelector('[data-logout-confirmation]');
            const cancel = dialog.querySelector('[value="cancel"]');
            const confirm = dialog.querySelector('[value="logout"]');
            let submissions = 0;
            form.submit = () => { submissions++; };
            const closeAfter = async button => {
                const closed = new Promise(resolve => dialog.addEventListener('close', resolve, {once: true}));
                button.click();
                await closed;
            };
            trigger.focus();
            trigger.click();
            if (!dialog.open || document.activeElement !== cancel) throw new Error('Logout confirmation should open with Cancel focused');
            await closeAfter(cancel);
            if (submissions !== 0 || document.activeElement !== trigger) throw new Error('Cancel should keep the session and restore focus');
            trigger.click();
            await closeAfter(confirm);
            if (submissions !== 1) throw new Error('Confirmation should submit the logout form once');
            return 'PASS: ${role} logout confirmation, cancel, and form submission';
        })()`));
        const expected = await evaluate('document.documentElement.dataset.theme');
        await send('Page.reload');
        for (let attempt = 0; attempt < 100; attempt++) {
            if (await evaluate(`window.fixtureReady && document.documentElement.dataset.theme === '${expected}'`)) break;
            await new Promise(resolve => setTimeout(resolve, 30));
            if (attempt === 99) throw new Error('Theme did not persist across reload');
        }
    }
    console.log('LIMITATION: client fixtures; PHP rendering, database writes and authentication need Laravel tests.');
})().catch(error => {console.error(error); process.exitCode = 1;}).finally(() => {socket?.close(); browser?.kill(); server.close();});
