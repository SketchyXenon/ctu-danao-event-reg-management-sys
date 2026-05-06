# ⚙️ Configuration Reference

Complete reference for all ERMS configuration options.

## Table of Contents

- [Application Settings](#application-settings)
- [Database Settings](#database-settings)
- [Email Configuration](#email-configuration)
- [Security Settings](#security-settings)
- [Optional Features](#optional-features)
- [Environment Variables](#environment-variables)
- [Advanced Settings](#advanced-settings)

---

## Application Settings

### `APP_HTTPS`

**Type:** Boolean (true/false)  
**Default:** `true`  
**Production:** Must be `true`

Controls SSL/HTTPS usage. Set to `true` for production, `false` for local development.

```php
define('APP_HTTPS', true);
```

### `APP_BASE_URL`

**Type:** String  
**Example:** `https://yourdomain.com`  
**Local Example:** `http://localhost/erms-deploy`

Base URL for the application. Used for redirects and email links.

```php
define('APP_BASE_URL', 'https://yourdomain.com');
```

### `APP_NAME`

**Type:** String  
**Default:** `'ERMS | CTU Danao'`

Application display name shown in emails, page headers, and UI.

```php
define('APP_NAME', 'ERMS | CTU Danao');
```

### `APP_TIMEZONE`

**Type:** String  
**Default:** `'UTC'`  
**Options:** [PHP Timezone List](https://www.php.net/manual/en/timezones.php)

Application timezone for timestamps and date calculations.

```php
define('APP_TIMEZONE', 'Asia/Manila');
```

---

## Database Settings

### `DB_HOST`

**Type:** String  
**Local:** `'localhost'`  
**Production:** From hosting provider

MySQL/MariaDB hostname or IP address.

```php
define('DB_HOST', 'localhost');
```

### `DB_NAME`

**Type:** String  
**Example:** `'erms_prod'`

Database name created in MySQL.

```php
define('DB_NAME', 'erms_prod');
```

### `DB_USER`

**Type:** String  
**Example:** `'erms_user'`

Database user with appropriate permissions.

```php
define('DB_USER', 'erms_user');
```

### `DB_PASS`

**Type:** String

Database user password. **Never hardcode in version control.**

```php
define('DB_PASS', 'strong-password-here');
```

### `DB_CHARSET`

**Type:** String  
**Default:** `'utf8mb4'`

Database character set. UTF-8 recommended for international characters.

```php
define('DB_CHARSET', 'utf8mb4');
```

---

## Email Configuration

### `MAIL_METHOD`

**Type:** String  
**Options:** `'php_mail'`, `'smtp'`, `'resend'`  
**Default:** `'php_mail'`

Email delivery method.

```php
define('MAIL_METHOD', 'smtp');  // Use SMTP for reliability
```

### `MAIL_FROM_ADDRESS`

**Type:** String (Email)  
**Example:** `'noreply@yourdomain.com'`

"From" email address for all system emails.

```php
define('MAIL_FROM_ADDRESS', 'noreply@yourdomain.com');
```

### `MAIL_FROM_NAME`

**Type:** String  
**Example:** `'ERMS System'`

"From" name displayed in email clients.

```php
define('MAIL_FROM_NAME', 'ERMS System');
```

### SMTP Configuration

**Required if `MAIL_METHOD = 'smtp'`**

```php
define('SMTP_HOST', 'smtp.provider.com');
define('SMTP_PORT', 587);
define('SMTP_USER', 'your-email@provider.com');
define('SMTP_PASS', 'smtp-password');
define('SMTP_SECURE', 'tls');  // or 'ssl'
```

**Common SMTP Providers:**

| Provider | Host                        | Port | Security |
| -------- | --------------------------- | ---- | -------- |
| Gmail    | smtp.gmail.com              | 587  | TLS      |
| SendGrid | smtp.sendgrid.net           | 587  | TLS      |
| Mailgun  | smtp.mailgun.org            | 587  | TLS      |
| AWS SES  | email-smtp.\*.amazonaws.com | 587  | TLS      |

### Resend Configuration

**Required if `MAIL_METHOD = 'resend'`**

```php
define('RESEND_API_KEY', 'your-resend-api-key');
```

Get your API key from [Resend Dashboard](https://resend.com/api-keys).

---

## Security Settings

### `ADMIN_LOGIN_KEY`

**Type:** String  
**Length:** 20+ characters recommended  
**Example:** `'aB3c9dE2fG4hI5jK7lM'`

Secret key to access admin login page. Used in URL: `?key=ADMIN_LOGIN_KEY`

```php
define('ADMIN_LOGIN_KEY', 'generate-random-secure-key-here');
```

**Generate secure key:**

```php
// PHP one-liner
echo bin2hex(random_bytes(16));
```

### `ADMIN_REGISTER_KEY`

**Type:** String  
**Default:** `''` (empty - disabled)

Optional key to create first admin account without existing admin. Leave empty after setup.

```php
define('ADMIN_REGISTER_KEY', 'first-admin-setup-key');
```

### `PASSWORD_MIN_LENGTH`

**Type:** Integer  
**Default:** `8`

Minimum password length for all users.

```php
define('PASSWORD_MIN_LENGTH', 10);
```

### `SESSION_TIMEOUT`

**Type:** Integer (seconds)  
**Default:** `1800` (30 minutes)

Session inactivity timeout.

```php
define('SESSION_TIMEOUT', 3600);  // 60 minutes
```

### `PASSWORD_RESET_EXPIRY`

**Type:** Integer (seconds)  
**Default:** `3600` (1 hour)

Password reset link validity period.

```php
define('PASSWORD_RESET_EXPIRY', 3600);
```

---

## Optional Features

### Two-Factor Authentication (2FA)

**Requires migration:** `db/007_security_upgrade.sql`

```php
define('TOTP_ISSUER', 'ERMS | CTU Danao');  // Shown in authenticator app
```

Enable in user profile settings.

### Passkeys / WebAuthn

**Requires migration:** `db/008_passkeys.sql`

```php
define('PASSKEYS_ENABLED', true);
define('PASSKEYS_REQUIRE_HTTPS', true);  // Must be true in production
define('PASSKEYS_RP_ID', 'yourdomain.com');  // Relying Party ID
define('PASSKEYS_RP_NAME', 'ERMS');  // Display name
```

**Important:** `PASSKEYS_RP_ID` must match your domain exactly.

### Email Verification

**Requires migration:** `db/006_consent.sql`

```php
define('EMAIL_VERIFICATION_REQUIRED', true);
define('EMAIL_VERIFICATION_EXPIRY', 604800);  // 7 days in seconds
```

### Device History

**Requires migration:** `db/007_security_upgrade.sql`

Tracks login devices and locations automatically.

### Breach Checking (HIBP)

```php
define('HIBP_CHECK_ENABLED', true);  // Check passwords against Have I Been Pwned
define('HIBP_API_KEY', '');  // Optional, improves rate limits
```

### Google OAuth

```php
define('GOOGLE_CLIENT_ID', 'your-client-id.apps.googleusercontent.com');
define('GOOGLE_CLIENT_SECRET', 'your-client-secret');
define('GOOGLE_REDIRECT_URI', 'https://yourdomain.com/google-complete.php');
```

**Setup:**

1. Go to [Google Cloud Console](https://console.cloud.google.com)
2. Create OAuth 2.0 credentials (Desktop/Web)
3. Set authorized redirect URI to `https://yourdomain.com/google-complete.php`

### Cloudflare Turnstile

```php
define('TURNSTILE_ENABLED', true);
define('TURNSTILE_SITE_KEY', 'your-site-key');
define('TURNSTILE_SECRET_KEY', 'your-secret-key');
```

**Setup:**

1. Visit [Cloudflare Turnstile Dashboard](https://dash.cloudflare.com/?to=/:account/turnstile)
2. Add site with your domain
3. Copy Site Key and Secret Key

### Waitlist Feature

**Requires migration:** `db/004_waitlist.sql`

Automatically enabled when migration is applied.

### User Avatars

**Requires migration:** `db/005_avatar.sql`

Users can upload profile pictures. Stored as base64 in database.

---

## Environment Variables

For production deployments, use `.env` file instead of hardcoding in `config.php`:

```env
# Application
APP_HTTPS=true
APP_BASE_URL=https://yourdomain.com
APP_NAME=ERMS | CTU Danao
APP_TIMEZONE=Asia/Manila

# Database
DB_HOST=localhost
DB_NAME=erms_prod
DB_USER=erms_user
DB_PASS=your_secure_password

# Email
MAIL_METHOD=smtp
MAIL_FROM_ADDRESS=noreply@yourdomain.com
MAIL_FROM_NAME=ERMS System

# SMTP
SMTP_HOST=smtp.provider.com
SMTP_PORT=587
SMTP_USER=smtp_user
SMTP_PASS=smtp_password
SMTP_SECURE=tls

# Security
ADMIN_LOGIN_KEY=your-admin-key
ADMIN_REGISTER_KEY=
PASSWORD_MIN_LENGTH=10
SESSION_TIMEOUT=1800

# Features
PASSKEYS_ENABLED=true
PASSKEYS_REQUIRE_HTTPS=true
PASSKEYS_RP_ID=yourdomain.com
TOTP_ISSUER=ERMS | CTU Danao
EMAIL_VERIFICATION_REQUIRED=true

# Google OAuth
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=

# Turnstile
TURNSTILE_ENABLED=true
TURNSTILE_SITE_KEY=
TURNSTILE_SECRET_KEY=

# Maintenance
MAINTENANCE_MODE=0
MAINTENANCE_MESSAGE=System under maintenance
MAINTENANCE_ETA=
```

Load in `config.php`:

```php
<?php
// Load from .env
$env = parse_ini_file('.env');
define('APP_HTTPS', $env['APP_HTTPS'] === 'true');
define('APP_BASE_URL', $env['APP_BASE_URL']);
// ... etc
```

---

## Advanced Settings

### Maintenance Mode

```php
define('MAINTENANCE_MODE', 0);  // 1 = enabled, 0 = disabled
define('MAINTENANCE_MESSAGE', 'System undergoing scheduled maintenance');
define('MAINTENANCE_ETA', '2:00 PM');
```

Admins can still access the system during maintenance.

### Logging

```php
define('DEBUG_MODE', false);  // Enable detailed error logging
define('LOG_DIR', __DIR__ . '/logs/');
define('LOG_LEVEL', 'info');  // debug, info, warn, error
```

### Rate Limiting

```php
define('LOGIN_ATTEMPT_LIMIT', 5);  // Max login attempts
define('LOGIN_ATTEMPT_WINDOW', 900);  // Time window in seconds (15 min)
define('API_RATE_LIMIT', 100);  // API calls per minute
```

### Security Headers

```php
define('STRICT_TRANSPORT_SECURITY', 31536000);  // HSTS max-age in seconds
define('X_FRAME_OPTIONS', 'SAMEORIGIN');
define('X_CONTENT_TYPE_OPTIONS', 'nosniff');
define('X_XSS_PROTECTION', '1; mode=block');
```

---

## Configuration Checklist

**Local Development:**

- [ ] `APP_HTTPS = false`
- [ ] `DB_HOST = 'localhost'`
- [ ] `MAIL_METHOD = 'php_mail'`
- [ ] `TURNSTILE_ENABLED = false`
- [ ] `PASSKEYS_ENABLED = false`

**Production:**

- [ ] `APP_HTTPS = true`
- [ ] `APP_BASE_URL = 'https://yourdomain.com'`
- [ ] `DB_PASS` is strong and unique
- [ ] `ADMIN_LOGIN_KEY` is secure and randomized
- [ ] `MAIL_METHOD` is configured (SMTP recommended)
- [ ] `SMTP_PASS` is not committed to version control
- [ ] `GOOGLE_CLIENT_SECRET` is not public
- [ ] `TURNSTILE_SECRET_KEY` is not public
- [ ] SSL certificate is valid
- [ ] Database backups configured
- [ ] Error logging configured
- [ ] Audit logs reviewed regularly

---

For more information, see [README.md](README.md) or [INSTALLATION.md](INSTALLATION.md)
