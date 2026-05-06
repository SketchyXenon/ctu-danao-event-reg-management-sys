# ERMS - Local Development Setup

This guide is for XAMPP or any other local Apache + MySQL stack.

## 1. Put the project in htdocs

Place the project folder inside your local web root:

```text
C:\xampp\htdocs\erms-deploy\
```

Then open:

```text
http://localhost/erms-deploy/
```

## 2. Import the database

1. Open `http://localhost/phpmyadmin`
2. Click the `SQL` tab first
3. Import `db/001_schema.sql`
4. Import `db/002_seed_local.sql`

The seed file adds local test accounts, sample categories, and sample events.

If you want to test optional features locally, also import the related migration:

- `db/004_waitlist.sql` for waitlists
- `db/005_avatar.sql` for avatars
- `db/006_consent.sql` for consent tracking
- `db/007_security_upgrade.sql` for 2FA and device history
- `db/008_passkeys.sql` for passkeys

## 3. Configure the app

Copy the config template:

```bash
cp config.php.example config.php
```

For a simple localhost setup, the defaults are usually enough:

```php
define('APP_HTTPS', false);
define('DB_HOST', 'localhost');
define('DB_NAME', 'event_registration_db');
define('DB_USER', 'root');
define('DB_PASS', '');
define('MAIL_METHOD', 'none');
define('ADMIN_LOGIN_KEY', 'erms-dev-2026');
define('TURNSTILE_ENABLED', false);
define('PASSKEYS_ENABLED', false);
```

If you want to test email verification, password reset, Google sign-in, or passkeys locally, you will need the matching config values and migrations in place.

You can also use `.env` locally instead of editing `config.php`:

```bash
cp .env.example .env
```

Local-friendly `.env` example:

```env
APP_HTTPS=false
APP_BASE_URL=http://localhost
APP_NAME=ERMS | CTU Danao
DB_HOST=localhost
DB_NAME=event_registration_db
DB_USER=root
DB_PASS=
MAIL_METHOD=none
ADMIN_LOGIN_KEY=erms-dev-2026
ADMIN_REGISTER_KEY=
TURNSTILE_ENABLED=false
PASSKEYS_ENABLED=false
MAINTENANCE_MODE=0
```

If you turn on optional features locally, make sure the related migration has been imported first.

## 4. Test accounts

All seeded accounts use the password `Test@1234`.

| Role | Email | Login URL |
| --- | --- | --- |
| Admin | `admin@erms.local` | `http://localhost/erms-deploy/admin/login.php?key=erms-dev-2026` |
| Organizer | `organizer@erms.local` | `http://localhost/erms-deploy/login.php?mode=organizer` |
| Student 1 | `student1@erms.local` | `http://localhost/erms-deploy/login.php` |
| Student 2 | `student2@erms.local` | `http://localhost/erms-deploy/login.php` |
| Student 3 | `student3@erms.local` | `http://localhost/erms-deploy/login.php` |

## 5. Common local issues

| Symptom | Likely cause | Fix |
| --- | --- | --- |
| Blank page | Database is missing or a PHP error occurred | Reimport the schema and check the PHP error log |
| Login redirects back to itself | HTTPS is enabled on localhost | Keep `APP_HTTPS = false` while using plain HTTP |
| Admin portal shows 404 | Wrong admin key | Use `?key=erms-dev-2026` or your own configured value |
| Session expires instantly | Secure cookie flag is not matching the local URL | Confirm `APP_HTTPS = false` for `http://localhost` |
| 500 on events or registrations | Optional migration is missing | Apply the related `db/00x_*.sql` file |
| Passkeys do not appear | Feature is disabled by default | Enable `PASSKEYS_ENABLED` only if you also imported `db/008_passkeys.sql` |
| 2FA pages fail | Security upgrade migration missing | Import `db/007_security_upgrade.sql` |
| Consent redirect loops | Consent migration missing or version changed | Import `db/006_consent.sql` and re-test |

## 6. What to expect on localhost

- Cloudflare Turnstile dummy keys are available in the config template, but local development can also run with Turnstile disabled.
- Email can be disabled safely with `MAIL_METHOD = 'none'`.
- Passkeys require HTTPS in real use, so they are usually left off locally unless you are intentionally testing them in a supported environment.
- The shared modal system works locally exactly the same way as in production.

## 7. Recommended local workflow

1. Reimport the schema when you start from a clean database.
2. Use the seed file only on localhost.
3. Leave experimental flags off until the related migration is installed.
4. Use the admin account to verify event creation, invites, and user management.
5. Test a student registration flow end-to-end, including modal confirmations and the waitlist if enabled.
