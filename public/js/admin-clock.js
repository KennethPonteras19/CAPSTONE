const adminClock = document.querySelector('[data-admin-clock]');

if (adminClock) {
    const manila = {timeZone: 'Asia/Manila'};
    const date = new Intl.DateTimeFormat('en-US', {...manila, month: 'short', day: 'numeric', year: 'numeric'});
    const time = new Intl.DateTimeFormat('en-US', {...manila, hour: 'numeric', minute: '2-digit', second: '2-digit', hour12: true});

    function updateAdminClock() {
        const now = new Date();
        adminClock.dateTime = now.toISOString();
        adminClock.textContent = date.format(now) + ' | ' + time.format(now);
    }

    updateAdminClock();
    setInterval(updateAdminClock, 1000);
}
