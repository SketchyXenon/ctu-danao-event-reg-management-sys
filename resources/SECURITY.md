# Security Policy
**ERMS - Event Registration & Management System**
**Cebu Technological University - Danao Campus**

This document summarizes the current security model for ERMS. It reflects the existing codebase and the newer optional features that are guarded by schema checks and config flags.

## 1. Authentication

### Password hashing

- Passwords use bcrypt via PHP `password_hash()`
- The cost factor is set in the password helper
- Plain text passwords are never stored or logged
- `password_needs_rehash()` is used so hash strength can be raised later without breaking accounts

### Login protection

- Login attempts are rate limited at both the account and IP level
- Lockouts increase progressively after repeated failures
- Messages do not reveal whether an email address exists

### Password reset

- Reset tokens are one-time use
- Tokens expire after a fixed time window
- Successful resets regenerate the session ID
- Rate limiting applies to reset requests too

### Email verification

- New accounts can be required to verify email before normal access
- Verification support is only enabled when the database has the needed columns
- This prevents half-migrated installs from exposing a broken flow

### Two-factor authentication

- Admin and organizer accounts can be required to enroll in 2FA
- TOTP secrets and recovery codes are stored separately
- Backup codes are treated as optional support data, not a hard dependency
- The helper now tolerates missing backup-code storage on older installs

### Passkeys

- Passkeys are supported through WebAuthn when enabled in config
- The app checks both runtime support and database schema readiness
- If the `passkey_credentials` table is missing, the feature stays hidden instead of failing later
- HTTPS is required for real passkey usage

### Google sign-in

- Google OAuth is supported when client credentials are configured
- The feature is off until `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` are present

## 2. Session security

- `session.cookie_httponly` is enabled
- `session.cookie_secure` follows `APP_HTTPS`
- `session.cookie_samesite` is set to `Lax`
- `session.use_only_cookies` is enabled
- Sessions are regenerated after sensitive state changes
- Idle timeout and absolute session lifetime are enforced
- A countdown modal warns before expiry

## 3. Access control

- Role guards are required on protected pages
- Admin pages reject non-admin users
- Organizer pages reject users without the right role
- The admin login page is hidden behind a secret key
- The admin registration page is also key-gated
- The auth guard checks `is_active` live so deactivated accounts are removed from the session flow quickly

## 4. CSRF protection

- POST forms use CSRF tokens
- AJAX actions refresh tokens after success
- Token comparison uses timing-safe checks
- Form resubmission is blocked unless the request is intentionally confirmed again through the modal flow

## 5. Input and output safety

- SQL queries use PDO prepared statements
- User input is not concatenated into SQL strings
- Output is escaped with `htmlspecialchars()`
- Inline JSON data is encoded safely before being injected into the page

## 6. Bot and abuse protection

- Cloudflare Turnstile protects public unauthenticated forms
- Login and password reset flows are rate limited
- Password reset, verification, and invite flows all require valid server-side tokens
- Optional password breach checks and security-alert flows add another layer for risky accounts

## 7. Optional security data

The `db/007_security_upgrade.sql` migration adds the data structures for:

- 2FA enrollment
- Recovery codes
- Device and login history
- Security alert tokens
- Pending TOTP setup
- Session invalidation timestamps

The code checks schema availability before relying on these tables and columns.

## 8. Directory and file protection

- `backend/` is blocked from direct browser access except for the intended endpoints
- `db/` is blocked from browser access
- `config.php` is blocked from browser access
- Server fingerprint headers are removed where possible
- Error output is kept out of the browser in production

## 9. Audit logging

- Sensitive admin and organizer actions are logged
- Event, category, user, registration, invite, and status changes can be recorded
- Audit rows are kept even when related accounts are deleted

## 10. Data integrity

- Event booking uses transactional checks
- Duplicate registrations are blocked
- Slot counts are checked atomically
- Waitlist promotion happens after cancellation when the feature is enabled

## 11. Feature gating and migrations

ERMS now avoids advertising optional features unless the supporting schema is present.

Examples:

- 2FA stays usable even if backup-code storage is missing
- Email verification only activates when the required columns exist
- Passkeys stay hidden until the credential table exists
- The UI and APIs check feature readiness before exposing actions

This is intentional. It prevents partially upgraded databases from showing controls that would fail on submit.

## 12. Known limitations

| Limitation | Impact | Mitigation |
| --- | --- | --- |
| File-based sessions | Less ideal for very large scale | Acceptable for campus use |
| Optional email delivery methods | Some hosts may block mail | Use SMTP or Resend where possible |
| Passkeys need HTTPS | Not usable over plain HTTP | Enable SSL before deploying passkeys |
| Turnstile requires outbound access | Verification depends on Cloudflare | The app can be configured for local testing separately |

## 13. Security checklist before going live

- `APP_HTTPS = true`
- Real DB credentials are set
- `ADMIN_LOGIN_KEY` is strong and private
- `ADMIN_REGISTER_KEY` is cleared after first admin creation
- Turnstile keys are real production keys
- Email delivery has been tested
- `db/003_migrate.sql` has been applied to existing databases
- Optional migrations are installed before enabling the related features
- 2FA and passkeys are tested in the target browser and host environment
- The site has been tested from login through dashboard access for each role

