# ERMS - Deployment Guide
**Event Registration and Management System - CTU Danao**

This guide covers production deployment for shared hosting, plus the optional features that should only be enabled after the matching migrations are in place.

## 1. Upload the project

1. Log in to your hosting control panel.
2. Open File Manager.
3. Upload the project into your web root, usually `public_html/`.
4. Confirm the public files are reachable at the root of your domain.

If your host supports subfolders, the app can also live in a directory such as `public_html/erms/`, but every path in the app should then match that base URL.

## 2. Create the database

1. Create a new MySQL database and user in your hosting panel.
2. Grant the user full privileges on that database.
3. Open phpMyAdmin and select the new database.
4. Import `db/001_schema.sql`.

Do not uncomment `CREATE DATABASE` or `USE` in the SQL file on shared hosting. The host already created the database for you.

If you are upgrading an existing site, use `db/003_migrate.sql` first, then apply the optional migrations you need.

## 3. Configure the app

The project supports both `config.php` constants and `.env` values.

Recommended approach:

1. Copy `.env.example` to `.env`
2. Fill in the real production values
3. Keep `config.php` as the fallback if you are not using environment variables

Recommended production setup:

```php
define('APP_HTTPS', true);
define('DB_HOST', 'localhost');
define('DB_NAME', 'your_db_name');
define('DB_USER', 'your_db_user');
define('DB_PASS', 'your_db_password');
define('MAIL_METHOD', 'php_mail');
define('MAIL_FROM_ADDRESS', 'no-reply@yourdomain.com');
define('ADMIN_LOGIN_KEY', 'a-strong-random-string');
define('ADMIN_REGISTER_KEY', 'temporary-setup-key');
define('TURNSTILE_ENABLED', true);
define('TURNSTILE_SITE_KEY', 'your-real-site-key');
define('TURNSTILE_SECRET_KEY', 'your-real-secret-key');
```

If you use `.env`, copy `.env.example` to `.env` and fill in the same values there.

Typical `.env` entries:

```env
APP_HTTPS=true
APP_BASE_URL=https://yourdomain.com
APP_NAME=ERMS | CTU Danao
DB_HOST=localhost
DB_NAME=your_db_name
DB_USER=your_db_user
DB_PASS=your_db_password
MAIL_METHOD=php_mail
MAIL_FROM_ADDRESS=no-reply@yourdomain.com
ADMIN_LOGIN_KEY=your-admin-login-key
ADMIN_REGISTER_KEY=
TURNSTILE_ENABLED=true
TURNSTILE_SITE_KEY=your-site-key
TURNSTILE_SECRET_KEY=your-secret-key
GOOGLE_CLIENT_ID=your-google-client-id
GOOGLE_CLIENT_SECRET=your-google-client-secret
PASSKEYS_ENABLED=false
PASSKEYS_REQUIRE_HTTPS=true
PASSKEYS_RP_ID=yourdomain.com
MAINTENANCE_MODE=0
```

## 4. Enable HTTPS

1. Activate SSL in your hosting panel.
2. Confirm `APP_HTTPS = true`.
3. If your host requires manual redirect rules, enable the HTTPS block in `.htaccess`.

HTTPS is required for passkeys and strongly recommended for every login or reset flow.

## 5. Enable email delivery

Password reset, verification, invite, consent, and account recovery flows all depend on email.

Choose one:

- `php_mail` for the simplest shared-hosting setup
- `smtp` if your host allows outbound SMTP
- `resend` if you have a verified sender domain
- `none` only for local development

Make sure `MAIL_FROM_ADDRESS` is a real address on your domain before going live.

## 6. Enable anti-bot protection

1. Create a Cloudflare Turnstile widget.
2. Add your production domain.
3. Copy the site key and secret key into the config.
4. Confirm `TURNSTILE_ENABLED = true`.

Turnstile protects the public login, registration, forgot-password, and organizer registration forms.

## 7. Apply optional migrations

Apply these only when you want the related feature:

| File | Feature |
| --- | --- |
| `db/004_waitlist.sql` | Waitlist support |
| `db/005_avatar.sql` | User avatars |
| `db/006_consent.sql` | Terms and privacy consent tracking |
| `db/007_security_upgrade.sql` | 2FA, device history, and security alerts |
| `db/008_passkeys.sql` | Passkeys / WebAuthn |

Important:

- `db/007_security_upgrade.sql` should be applied before you turn on 2FA or security-alert emails.
- `db/008_passkeys.sql` should be applied before you enable passkeys in the config.
- The code now checks schema readiness before exposing these features, so half-migrated databases do not surface broken UI.

## 8. Create the first admin account

1. Set `ADMIN_REGISTER_KEY` temporarily.
2. Visit `/admin/admin-register.php?key=YOUR_TEMP_KEY`.
3. Register the first admin account.
4. Clear `ADMIN_REGISTER_KEY` after the account is created.
5. Use `/admin/login.php?key=YOUR_ADMIN_LOGIN_KEY` for admin sign-in.

## 9. Invite organizers

1. Sign in as admin.
2. Open the invite page in the admin panel.
3. Generate a one-time invite link.
4. Share it privately.

Invite links expire after 48 hours.

## 10. Go-live checklist

- `APP_HTTPS = true`
- Real DB credentials are set
- `ADMIN_LOGIN_KEY` is strong and private
- `ADMIN_REGISTER_KEY` is cleared after setup
- Real Turnstile keys are configured
- Email sending has been tested
- `db/003_migrate.sql` has been applied if the database already existed
- Optional feature migrations are installed only for the features you want
- The site has been tested from login through dashboard access in both roles

## Troubleshooting

| Symptom | Likely cause | Fix |
| --- | --- | --- |
| Blank white page | PHP error or missing include | Check the error log and `config.php` |
| Database connection failed | Wrong DB credentials | Recheck host, name, user, and password |
| Admin login returns 404 | Missing or wrong key | Use the exact `ADMIN_LOGIN_KEY` |
| Passkeys do not show | Missing migration or disabled flag | Enable the feature and import `db/008_passkeys.sql` |
| 2FA enrollment fails | Missing security migration | Import `db/007_security_upgrade.sql` |
| Waitlist actions fail | Missing waitlist table | Import `db/004_waitlist.sql` |
| Turnstile always fails | Wrong site/secret key or domain | Re-check the Cloudflare dashboard setup |
| Forgot password does nothing | Mail is not configured | Set `MAIL_METHOD` and `MAIL_FROM_ADDRESS` |

## Security note

The app uses prepared statements, CSRF tokens, session protection, role checks, and schema-aware feature gates. Deployment should always include HTTPS, a private admin key, and the appropriate migrations for any optional features you enable.
