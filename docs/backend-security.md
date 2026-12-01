# Backend security

The November 2026 hardening change covers authentication, session identity,
permission delegation, response headers, and vulnerable PHP dependencies.

## Authentication and access

- All regular login forms validate scalar usernames and passwords, limit usernames
  to 255 characters and passwords to 1024 characters, and validate the remember flag.
- Active status and the absence of an archive timestamp are required before a
  login session or remember cookie is issued. Staff roles are checked before login.
- Admin login uses the `admins` provider only. The old `users` fallback has been
  removed because matching numeric IDs across those tables could impersonate a
  different admin. Accounts stored only in `users` must be provisioned through
  System User with reviewed permissions; they are not automatically promoted.
- The session guard rejects models from another provider and invalidates existing
  sessions whose ownership record belongs to a different model or account.
- All regular login forms share a limit of 30 requests per minute per IP and five
  requests per minute per normalized username/IP pair. Changing forms or username
  casing does not reset the budget. Master-key login retains its separate five
  requests per minute per IP limit. Use shared persistent cache storage in production.
- New Admin accounts created by an Admin inherit only that creator's allowed
  Admin modules. Super Admin retains explicit permission assignment. Existing
  saved permissions and the existing Staff creation policy are preserved.
- CSRF validation remains enabled for writes, including login and account creation.

## Responses and deployment

Dynamic responses send `Cache-Control: no-store, private`, `X-Content-Type-Options:
nosniff`, `X-Frame-Options: SAMEORIGIN`, and `Referrer-Policy:
strict-origin-when-cross-origin`. HTTPS responses use one year of HSTS for the
serving hostname. Hostinger redirects HTTP to HTTPS. The Apache-compatible public
configuration covers HSTS on static HTTPS responses and removes `X-Powered-By`.
Static assets retain web-server caching.

The CSP authorizes scripts using a fresh response nonce. In Blade, use
`nonce="{{ Vite::cspNonce() }}"` on trusted scripts and bind UI events with
`addEventListener`. Existing inline styles and the approved font CDNs are allowed.
Same-origin receipt frames are allowed, and pages with Google reCAPTCHA allow its
frame and connection origins. Cross-origin opener, embedder, and resource policies
enforce isolation. The Permissions Policy blocks unused browser capabilities such
as camera, microphone, geolocation, and browser payments.

Session cookies default to Secure in production, with the existing environment
override available for explicitly configured environments.

Install the committed lock file when deploying; copying `composer.lock` alone
does not patch the running dependencies. The Hostinger watcher excludes `vendor`.
Pause that watcher for coordinated dependency updates, install the locked packages,
rebuild Laravel's caches, verify the site, then restore the watcher's previous state.
Keep production HTTPS, `APP_ENV=production`, and `APP_DEBUG=false`.

```sh
composer install --no-dev --prefer-dist --optimize-autoloader
composer check-platform-reqs --no-dev
composer audit --locked
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

No data migration, account password reset, or permission backfill is required.
Do not run demo seeders or regenerate `APP_KEY` for this update.

## Regression checks

```sh
php artisan test --compact --filter='BackendSecurityTest|ModulePermissionsTest|LoginCaptchaTest|RoleLoginTest|SingleSessionLoginTest|LinkedAccountCreationTest|PasswordManagementTest|SuperAdminMasterLoginTest|RecaptchaLoginTest'
php artisan test --compact
```

The tests use an isolated SQLite in-memory database. `BackendSecurityTest` covers
cross-table impersonation, stale ownership, archived logins, malformed credentials,
shared throttle budgets, response headers, and CSRF rejection before account writes.
`ModulePermissionsTest` checks delegation and existing direct-URL restrictions.

## Verification on 2026-11-05

- Focused authentication, security, and permission suite: 227 tests passed, 2,527 assertions.
- Full suite: 329 passed and one pre-existing failure, 3,691 assertions. The failure
  is `StaffWorkflowTest` at line 157, which expects an order number on the customer
  directory even though the current page links to the Orders screen. The same
  failure occurred before these changes (308 passed, one failed).
- Composer validation and local PHP platform requirements passed. The local lock
  file audit and hosted production dependency audit reported no advisories.
- Hostinger installed Laravel 12.71.0 and the updated production dependencies;
  package discovery and config/route/view cache rebuilds succeeded.
- HTTPS checks returned 200 for `/up` and `/login`, 401 for unauthenticated JSON
  requests to Admin, Customer, and Super Admin pages, and 419 for login without a
  CSRF token. Responses included the security headers and no-store directive;
  the login session cookie was Secure and HttpOnly. Password-based live sign-in
  was not exercised; role sign-in and session behavior were verified locally.
- Previous hosted dependencies remain in
  `/home/u136313885/tmta-backups/security-20261105-T2Fkuk/vendor-before`.
  Source-file rollback copies are maintained by the existing Hostinger sync receiver.

References: [Laravel authentication](https://laravel.com/docs/12.x/authentication)
and [Laravel rate limiting](https://laravel.com/docs/12.x/routing#rate-limiting).
