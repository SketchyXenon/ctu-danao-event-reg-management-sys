# 🚀 Installation Guide

Complete setup instructions for ERMS development and production environments.

## Table of Contents

- [Local Development](#local-development)
- [Production Deployment](#production-deployment)
- [Docker Setup](#docker-setup)
- [Post-Installation](#post-installation)
- [Troubleshooting](#troubleshooting)

---

## Local Development

### Prerequisites

- **XAMPP** (or similar: WAMP, MAMP)
- **PHP 7.4+** with extensions: PDO, PDO_MySQL, cURL, mbstring
- **MySQL 5.6+** or **MariaDB 10.3+**
- **Git** (optional, for cloning)

### Step 1: Download and Place Project

```bash
# If using XAMPP
cd C:\xampp\htdocs

# Clone or extract the project
git clone <repository-url> erms-deploy
cd erms-deploy
```

### Step 2: Create Database

1. Open **phpMyAdmin**: `http://localhost/phpmyadmin`
2. Create a new database: `erms_local`
3. Import migrations in order:
   ```
   db/001_schema.sql        (Core tables)
   db/002_seed_local.sql    (Test data)
   ```

### Step 3: Configure Application

```bash
# Copy configuration template
cp config.php.example config.php
```

**Edit `config.php`:**

```php
<?php
// Database
define('DB_HOST', 'localhost');
define('DB_NAME', 'erms_local');
define('DB_USER', 'root');
define('DB_PASS', '');

// Application
define('APP_HTTPS', false);  // localhost doesn't need HTTPS
define('APP_BASE_URL', 'http://localhost/erms-deploy');
define('APP_NAME', 'ERMS | CTU Danao');

// Admin Access
define('ADMIN_LOGIN_KEY', 'dev-admin-key-change-in-prod');

// Mail
define('MAIL_METHOD', 'php_mail');
define('MAIL_FROM_ADDRESS', 'dev@localhost');

// Disable bot protection for local testing
define('TURNSTILE_ENABLED', false);

// Disable OAuth initially
define('GOOGLE_CLIENT_ID', '');
define('GOOGLE_CLIENT_SECRET', '');
```

### Step 4: Start and Verify

1. Start XAMPP services (Apache + MySQL)
2. Visit: `http://localhost/erms-deploy`
3. Default test users (from `db/002_seed_local.sql`):
   - **Student**: `student@test.com` / `password`
   - **Organizer**: `organizer@test.com` / `password`
   - **Admin**: Access via `http://localhost/erms-deploy/admin/login.php?key=dev-admin-key-change-in-prod`

---

## Production Deployment

### Prerequisites

- Web hosting with **PHP 7.4+** and **MySQL 5.6+**
- **SSH/Terminal access** (recommended)
- **HTTPS certificate** (Let's Encrypt or provider)
- **Domain name** configured

### Step 1: Upload Files

```bash
# Via SFTP or file manager, upload all files to web root
# Example web root: /public_html/ or /www/

scp -r erms/* user@host:/public_html/
```

Or use your hosting control panel's file manager.

### Step 2: Create Database

1. Log in to hosting control panel (cPanel, Plesk, etc.)
2. Create new MySQL database
3. Create database user with full privileges
4. **Remember credentials** for next step

### Step 3: Import Database Schema

Using **phpMyAdmin** or **SSH**:

```bash
# Via SSH
mysql -u db_user -p db_name < db/001_schema.sql
mysql -u db_user -p db_name < db/003_migrate.sql
```

Or upload `db/001_schema.sql` via phpMyAdmin and import.

### Step 4: Configure Application

```bash
# Upload and edit config.php
cp config.php.example config.php
# Edit with production values
```

**Production `config.php`:**

```php
<?php
// Database (from hosting control panel)
define('DB_HOST', 'db123.hosting.com');
define('DB_NAME', 'yourdb_erms');
define('DB_USER', 'yourdb_user');
define('DB_PASS', 'strong-password-here');

// Application
define('APP_HTTPS', true);  // HTTPS must be enabled
define('APP_BASE_URL', 'https://yourdomain.com');
define('APP_NAME', 'ERMS | CTU Danao');

// Admin Access - CHANGE THIS!
define('ADMIN_LOGIN_KEY', 'generate-random-secure-key-here');

// Mail Configuration
define('MAIL_METHOD', 'smtp');  // or 'php_mail', 'resend'
define('MAIL_FROM_ADDRESS', 'noreply@yourdomain.com');
define('MAIL_FROM_NAME', 'ERMS System');

// If using SMTP
define('SMTP_HOST', 'smtp.provider.com');
define('SMTP_PORT', 587);
define('SMTP_USER', 'your-email@provider.com');
define('SMTP_PASS', 'smtp-password');
define('SMTP_SECURE', 'tls');

// If using Resend API
define('RESEND_API_KEY', 'your-resend-key');

// Bot Protection (Cloudflare Turnstile)
define('TURNSTILE_ENABLED', true);
define('TURNSTILE_SITE_KEY', 'from-cloudflare-dashboard');
define('TURNSTILE_SECRET_KEY', 'from-cloudflare-dashboard');

// Google OAuth (Optional)
define('GOOGLE_CLIENT_ID', 'from-google-console');
define('GOOGLE_CLIENT_SECRET', 'from-google-console');

// Passkeys (Optional)
define('PASSKEYS_ENABLED', true);
define('PASSKEYS_REQUIRE_HTTPS', true);
define('PASSKEYS_RP_ID', 'yourdomain.com');
```

### Step 5: Set Permissions

```bash
# Set directory permissions (via SSH)
chmod 755 .
chmod 755 backend/
chmod 755 assets/

# Ensure config.php is not world-readable
chmod 600 config.php
```

### Step 6: Enable HTTPS

Configure HTTPS via your hosting control panel or Let's Encrypt:

```bash
# Example with Let's Encrypt via SSH
certbot certonly --webroot -w /public_html -d yourdomain.com
```

### Step 7: Verify Installation

1. Visit `https://yourdomain.com`
2. Test student login
3. Test admin panel: `https://yourdomain.com/admin/login.php?key=YOUR_ADMIN_KEY`
4. Review logs for errors

---

## Docker Setup

For containerized deployment:

```bash
# Build image
docker build -t erms:latest .

# Run container
docker run -d \
  -p 8080:80 \
  -e DB_HOST=mysql \
  -e DB_NAME=erms \
  -e DB_USER=erms_user \
  -e DB_PASS=secure_password \
  -e APP_HTTPS=false \
  --link mysql:mysql \
  --name erms \
  erms:latest
```

Or use `docker-compose.yml`:

```yaml
version: "3.8"
services:
  mysql:
    image: mysql:5.7
    environment:
      MYSQL_DATABASE: erms
      MYSQL_USER: erms_user
      MYSQL_PASSWORD: secure_password
      MYSQL_ROOT_PASSWORD: root_password
    volumes:
      - mysql_data:/var/lib/mysql

  app:
    build: .
    ports:
      - "8080:80"
    environment:
      DB_HOST: mysql
      DB_NAME: erms
      DB_USER: erms_user
      DB_PASS: secure_password
    depends_on:
      - mysql
    volumes:
      - .:/var/www/html

volumes:
  mysql_data:
```

---

## Post-Installation

### Enable Optional Features

#### Email Verification

1. Import: `db/006_consent.sql`
2. Set `MAIL_METHOD` in `config.php`
3. Enable in application settings

#### Two-Factor Authentication (2FA)

1. Import: `db/007_security_upgrade.sql`
2. Set `PASSKEYS_ENABLED = true` if desired
3. Users can enable in profile settings

#### Passkeys / WebAuthn

1. Import: `db/008_passkeys.sql`
2. Set `PASSKEYS_ENABLED = true`
3. Ensure `PASSKEYS_RP_ID` matches domain
4. HTTPS required for passkeys

#### Google OAuth

1. Create OAuth 2.0 credentials in [Google Cloud Console](https://console.cloud.google.com)
2. Set redirect URI: `https://yourdomain.com/google-complete.php`
3. Add `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` to config

#### Cloudflare Turnstile

1. Create site in [Cloudflare Turnstile dashboard](https://dash.cloudflare.com/login)
2. Add `TURNSTILE_SITE_KEY` and `TURNSTILE_SECRET_KEY` to config
3. Set `TURNSTILE_ENABLED = true`

### Create Admin Account

```sql
-- Via phpMyAdmin or MySQL CLI
INSERT INTO users (email, password, role, is_active) VALUES (
  'admin@yourdomain.com',
  '$2y$10$...', -- bcrypt hash of password
  'admin',
  1
);
```

Or use the admin registration with the correct key:

- Visit: `https://yourdomain.com/admin/login.php?key=YOUR_ADMIN_REGISTER_KEY`

### Review Configuration

- Check all email settings
- Verify API keys and secrets
- Test password resets
- Test email notifications
- Monitor audit logs

---

## Troubleshooting

### Installation Failed to Complete

**Error:** "database connection failed"

- Verify database credentials in `config.php`
- Ensure MySQL is running
- Check database exists
- Verify user has permissions

**Error:** "Class 'PDO' not found"

- PHP PDO extension not enabled
- Enable in `php.ini`: `extension=pdo_mysql`
- Restart web server

### Migration Issues

**Error:** "table already exists"

- Database not empty; use fresh database
- Or backup data and run `003_migrate.sql`

**Error:** "unknown column"

- Run migrations in correct order
- Don't skip any migration files

### Configuration Issues

**Error:** "undefined constant"

- Check `config.php` syntax
- Verify all `define()` statements end with `;`
- Restart web server

---

For more help, see [TROUBLESHOOTING.md](TROUBLESHOOTING.md) or check logs in `backend/logs/` (if configured).
