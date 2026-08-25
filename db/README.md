# ERMS - Database Files

This folder contains the core schema, seed data, and optional feature migrations for ERMS.

## Which file should I use?

| Situation | Files to import |
| --- | --- |
| Fresh local install | `001_schema.sql` then `002_seed_local.sql` |
| Fresh production install | `001_schema.sql` only |
| Existing database upgrade | `003_migrate.sql` first, then any optional migrations you need |
| Add waitlist support | `004_waitlist.sql` |
| Add avatars | `005_avatar.sql` |
| Add consent tracking | `006_consent.sql` |
| Add 2FA, device history, and security alerts | `007_security_upgrade.sql` |
| Add passkeys / WebAuthn | `008_passkeys.sql` |
| Add event reminder emails and in-app reminders | `009_event_reminders.sql` |

## File guide

### `001_schema.sql`

Core schema for a fresh install. Use this for both local and production databases.

### `002_seed_local.sql`

Local development data only. It adds sample categories, test accounts, sample events, and example registrations.

### `003_migrate.sql`

Idempotent upgrade script for existing databases. Use this when pulling newer code into a database that already has live data.

### `004_waitlist.sql`

Adds the `waitlists` table so students can queue for full events. When a confirmed registration is cancelled, the first person in the queue can be promoted.

### `005_avatar.sql`

Adds user avatar storage.

### `006_consent.sql`

Adds terms and privacy consent tracking so the app can require users to re-agree when policy versions change.

### `007_security_upgrade.sql`

Adds the security tables and columns used by:

- 2FA
- Backup codes
- Device history
- Security alerts
- TOTP enrollment staging

### `008_passkeys.sql`

Adds the `passkey_credentials` table for WebAuthn and passkey login.

### `009_event_reminders.sql`

Adds the `event_reminders` log used by the daily event reminder job.

## Local import steps

### phpMyAdmin

1. Open `http://localhost/phpmyadmin`
2. Click the `SQL` tab
3. Import `001_schema.sql`
4. Import `002_seed_local.sql`
5. Apply any optional migrations you want to test

### MySQL CLI

```bash
# Fresh install
mysql -u root event_registration_db < db/001_schema.sql
mysql -u root event_registration_db < db/002_seed_local.sql

# Existing database
mysql -u root event_registration_db < db/003_migrate.sql
mysql -u root event_registration_db < db/004_waitlist.sql
mysql -u root event_registration_db < db/005_avatar.sql
mysql -u root event_registration_db < db/006_consent.sql
mysql -u root event_registration_db < db/007_security_upgrade.sql
mysql -u root event_registration_db < db/008_passkeys.sql
mysql -u root event_registration_db < db/009_event_reminders.sql
```

## Production import steps

1. Create the database in your hosting panel.
2. Open phpMyAdmin and select the database.
3. Import `001_schema.sql`.
4. Import only the optional migrations you intend to use.

Do not use `002_seed_local.sql` on production.

## Schema summary

```
event_categories   lookup table for event types
users              students, admins, organizers
events             campus events
registrations      student-event registrations
admin_logs         audit trail for admin and organizer actions
login_attempts     login rate limiting
password_resets    password reset tokens
fp_attempts        forgot-password rate limiting
organizer_invites  one-time invite tokens
waitlists          waitlist queue entries
user_login_history device history records
user_backup_codes  2FA recovery codes
totp_pending       in-progress 2FA enrollment
security_alerts    account recovery tokens
passkey_credentials passkey credential storage
event_reminders      daily reminder log for event creator emails
```

## Maintenance jobs

`001_schema.sql` creates the cleanup event used to purge stale rate-limit rows. If your host does not allow MySQL event scheduling, set up a cron job instead.

Example cleanup logic:

```sql
DELETE FROM login_attempts WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 30 DAY);
DELETE FROM fp_attempts WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 7 DAY);
```

## Notes

- Optional features are schema-gated in the application code.
- If a migration is missing, the UI should hide the related control instead of failing on submit.
- Keep `db/README.md` and the root README in sync whenever a new migration is added.
