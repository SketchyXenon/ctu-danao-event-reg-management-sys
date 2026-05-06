# 🐛 Troubleshooting Guide

Common issues and solutions for ERMS.

## Table of Contents

- [Installation Issues](#installation-issues)
- [Database Issues](#database-issues)
- [Authentication Issues](#authentication-issues)
- [Email Issues](#email-issues)
- [Feature Issues](#feature-issues)
- [Performance Issues](#performance-issues)
- [Security Issues](#security-issues)
- [Getting Help](#getting-help)

---

## Installation Issues

### Blank White Page

**Symptoms:** Site shows nothing, no errors visible

**Possible Causes:**

- PHP errors suppressed in production
- Syntax error in `config.php`
- Missing database connection
- Missing PHP extensions

**Solutions:**

1. **Check PHP error logs:**

   ```bash
   # XAMPP Windows
   C:\xampp\php\php.ini
   # Look for display_errors=Off, set to On temporarily

   # Linux/Mac
   tail -f /var/log/php-errors.log
   ```

2. **Enable error display temporarily:**

   ```php
   // Add to top of index.php temporarily
   ini_set('display_errors', 1);
   error_reporting(E_ALL);
   ```

3. **Verify `config.php`:**

   ```bash
   # Check PHP syntax
   php -l config.php
   ```

4. **Check required extensions:**
   ```bash
   php -m | grep -i pdo
   php -m | grep -i curl
   ```

### "Fatal error: Uncaught PDOException"

**Symptoms:** PHP error about database connection

**Possible Causes:**

- Wrong database credentials
- MySQL not running
- Database doesn't exist
- User lacks permissions

**Solutions:**

1. **Verify MySQL is running:**

   ```bash
   # Windows XAMPP
   Check Apache/MySQL in XAMPP Control Panel

   # Linux
   sudo systemctl status mysql

   # Mac
   brew services list
   ```

2. **Test database credentials:**

   ```php
   // Create test_connection.php
   try {
       $pdo = new PDO(
           'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
           DB_USER,
           DB_PASS
       );
       echo "✓ Connection successful!";
   } catch (PDOException $e) {
       echo "✗ Connection failed: " . $e->getMessage();
   }
   ```

3. **Verify database exists:**

   ```sql
   -- In phpMyAdmin or MySQL CLI
   SHOW DATABASES LIKE 'erms%';
   ```

4. **Verify user permissions:**
   ```sql
   -- Grant full permissions
   GRANT ALL PRIVILEGES ON erms_prod.* TO 'erms_user'@'localhost';
   FLUSH PRIVILEGES;
   ```

### "Class 'PDO' not found"

**Symptoms:** PDO is not loaded

**Causes:**

- PHP PDO extension disabled
- Wrong PHP version

**Solutions:**

1. **Enable PDO in `php.ini`:**

   ```ini
   ; Uncomment these lines
   extension=pdo
   extension=pdo_mysql
   ```

2. **Restart web server:**

   ```bash
   # XAMPP Control Panel: Stop and Start Apache
   # Or Linux: sudo systemctl restart apache2
   ```

3. **Verify PHP version:**
   ```bash
   php -v
   # Should be 7.4 or higher
   ```

### Database Import Failed

**Symptoms:** Error when importing SQL files

**Possible Causes:**

- Wrong import order
- SQL syntax errors
- Character encoding issues

**Solutions:**

1. **Import in correct order:**

   ```bash
   db/001_schema.sql        # First
   db/002_seed_local.sql    # Second (local only)
   # OR
   db/003_migrate.sql       # For existing databases
   ```

2. **Try importing via command line:**

   ```bash
   mysql -u root -p database_name < db/001_schema.sql
   ```

3. **Check file encoding:**

   ```bash
   file db/001_schema.sql
   # Should be UTF-8 without BOM
   ```

4. **Split large files:**
   - Import one table at a time
   - Or increase MySQL `max_allowed_packet`

---

## Database Issues

### "Table doesn't exist" Error

**Symptoms:** `SQLSTATE[42S02]: Table 'database.table' doesn't exist`

**Causes:**

- Schema not imported
- Wrong database name
- Table name typo

**Solutions:**

1. **Verify tables exist:**

   ```sql
   SHOW TABLES;
   ```

2. **Re-import schema:**

   ```bash
   mysql -u root -p db_name < db/001_schema.sql
   ```

3. **Check migrations status:**
   - Compare imported files with missing tables
   - Check `_prisma_migrations` table if using Prisma

### "Unknown column" Error

**Symptoms:** `SQLSTATE[42S22]: Column not found`

**Causes:**

- Migration not applied
- Schema outdated
- Wrong column name

**Solutions:**

1. **Check which migrations applied:**

   ```sql
   -- If using Prisma
   SELECT * FROM _prisma_migrations;

   -- Otherwise, check manually for columns
   DESCRIBE table_name;
   ```

2. **Apply missing migrations:**

   ```bash
   # For 2FA support
   mysql -u root -p db_name < db/007_security_upgrade.sql

   # For passkeys
   mysql -u root -p db_name < db/008_passkeys.sql
   ```

### Database Corruption

**Symptoms:**

- Frequent connection errors
- Random query failures
- Slow performance

**Solutions:**

1. **Check table integrity:**

   ```sql
   CHECK TABLE table_name;
   REPAIR TABLE table_name;
   ```

2. **Backup and restore:**

   ```bash
   # Backup
   mysqldump -u root -p db_name > backup.sql

   # Restore
   mysql -u root -p db_name < backup.sql
   ```

3. **Fresh install (development only):**

   ```bash
   # Drop database
   mysql -u root -p -e "DROP DATABASE db_name;"

   # Recreate
   mysql -u root -p -e "CREATE DATABASE db_name;"
   mysql -u root -p db_name < db/001_schema.sql
   ```

---

## Authentication Issues

### "Admin login shows 404"

**Symptoms:** Admin page returns 404 error

**Causes:**

- Missing `?key=` parameter
- Wrong admin key
- URL rewrite issues

**Solutions:**

1. **Use correct URL:**

   ```
   http://localhost/erms-deploy/admin/login.php?key=YOUR_ADMIN_KEY
   ```

2. **Verify admin key in config:**

   ```php
   // In config.php
   define('ADMIN_LOGIN_KEY', 'your-key-here');
   ```

3. **Check URL rewriting:**

   ```bash
   # Verify mod_rewrite enabled
   a2enmod rewrite  # Linux

   # Check .htaccess
   cat .htaccess
   ```

### "Login page blank/broken"

**Symptoms:** Login page won't load or shows errors

**Causes:**

- Missing CSS/JS
- Database connection issue
- Session error

**Solutions:**

1. **Check browser console:**
   - Press F12
   - Look for JavaScript errors
   - Check Network tab for failed requests

2. **Verify assets load:**

   ```bash
   # Should return CSS
   curl http://localhost/erms-deploy/assets/css/style.css
   ```

3. **Clear browser cache:**
   - Ctrl+Shift+Del (Windows)
   - Cmd+Shift+Del (Mac)
   - Hard refresh: Ctrl+F5

### "Incorrect password" on Correct Password

**Symptoms:** Valid password rejected

**Causes:**

- Password hashing issue
- Database corruption
- Session issues

**Solutions:**

1. **Reset password via forgot-password flow:**
   - Visit `/forgot-password.php`
   - Check email for reset link
   - Create new password

2. **Admin password reset:**

   ```sql
   -- Generate bcrypt hash
   -- Use this command to get hash:
   php -r "echo password_hash('newpassword', PASSWORD_BCRYPT);"

   -- Update user
   UPDATE users SET password = 'HASH_HERE' WHERE email = 'user@example.com';
   ```

### "Session expires immediately"

**Symptoms:** Logged out after very short time

**Causes:**

- Session timeout too short
- Cookie settings wrong
- Server time skewed

**Solutions:**

1. **Increase session timeout:**

   ```php
   // In config.php
   define('SESSION_TIMEOUT', 3600);  // 1 hour
   ```

2. **Check server time:**

   ```bash
   # Should match client time
   date
   # Or in PHP
   echo date('Y-m-d H:i:s');
   ```

3. **Clear cookies:**
   - Browser settings
   - Clear all cookies for domain
   - Hard refresh page

---

## Email Issues

### "Emails not sending"

**Symptoms:** No email received, no errors shown

**Possible Causes:**

- Wrong MAIL_METHOD
- SMTP credentials incorrect
- Email blocked by firewall
- Spam folder

**Solutions:**

1. **Verify MAIL_METHOD in config:**

   ```php
   // Options: 'php_mail', 'smtp', 'resend'
   define('MAIL_METHOD', 'smtp');
   ```

2. **Test PHP mail (local):**

   ```php
   // Create test_email.php
   mail('test@example.com', 'Test', 'Email body');

   // Check /var/mail/ (Linux) or C:\xampp\mailoutput (Windows)
   ```

3. **Verify SMTP credentials:**

   ```php
   define('SMTP_HOST', 'smtp.gmail.com');
   define('SMTP_PORT', 587);
   define('SMTP_USER', 'your-email@gmail.com');
   define('SMTP_PASS', 'your-app-password');  // Not regular password!
   define('SMTP_SECURE', 'tls');
   ```

4. **Check firewall/port:**

   ```bash
   # Test SMTP connection
   telnet smtp.gmail.com 587
   ```

5. **Check spam/junk folder:**
   - Email might be marked as spam
   - Whitelist sender address

### "SMTP Authentication Failed"

**Symptoms:** `SMTP auth failed` error

**Causes:**

- Wrong password
- App-specific password needed
- Rate limited

**Solutions:**

1. **For Gmail:**
   - Use App Password (not main password)
   - Generate at https://myaccount.google.com/apppasswords
   - Enable less secure apps if needed

2. **For other providers:**
   - Verify credentials with provider
   - Check if SMTP is enabled
   - Verify correct port (587 or 465)

3. **Test connection:**
   ```bash
   # Using telnet or nc
   nc -zv smtp.gmail.com 587
   ```

### "From address incorrect"

**Symptoms:** Email shows wrong sender

**Causes:**

- MAIL_FROM_ADDRESS wrong
- Server overrides address

**Solutions:**

1. **Verify config:**

   ```php
   define('MAIL_FROM_ADDRESS', 'noreply@yourdomain.com');
   define('MAIL_FROM_NAME', 'ERMS System');
   ```

2. **Check email helper:**
   - File: `backend/email_helper.php`
   - Verify `from` field set correctly

---

## Feature Issues

### "Passkeys not appearing"

**Symptoms:** 2FA page missing passkey option

**Causes:**

- Migration not imported
- Feature flag disabled
- HTTPS not enabled

**Solutions:**

1. **Import migration:**

   ```bash
   mysql -u root -p db_name < db/008_passkeys.sql
   ```

2. **Enable in config:**

   ```php
   define('PASSKEYS_ENABLED', true);
   define('PASSKEYS_REQUIRE_HTTPS', true);
   define('PASSKEYS_RP_ID', 'yourdomain.com');
   ```

3. **Verify HTTPS:**
   - Passkeys require HTTPS
   - `APP_HTTPS` must be `true`
   - Valid SSL certificate

4. **Test feature:**
   - Profile → Security → Passkeys
   - Should show registration option

### "2FA won't load"

**Symptoms:** `/profile_2fa.php` shows errors

**Causes:**

- Migration not imported
- Session issue
- Database error

**Solutions:**

1. **Import security migration:**

   ```bash
   mysql -u root -p db_name < db/007_security_upgrade.sql
   ```

2. **Verify tables created:**

   ```sql
   SHOW TABLES LIKE 'totp%';
   SHOW TABLES LIKE 'passkey%';
   ```

3. **Check session:**
   - Logout and login again
   - Clear browser cookies
   - Try different browser

### "Waitlist not working"

**Symptoms:** Waitlist button missing or non-functional

**Causes:**

- Migration not imported
- Event not full
- Registration closed

**Solutions:**

1. **Import waitlist migration:**

   ```bash
   mysql -u root -p db_name < db/004_waitlist.sql
   ```

2. **Verify event is full:**
   - Current registrations = Capacity
   - No more slots available

3. **Check deadline:**
   - Registration must still be open
   - Can't waitlist after deadline

### "Theme toggle not working"

**Symptoms:** Dark mode toggle does nothing

**Causes:**

- CSS not loading
- JavaScript error
- Browser cache

**Solutions:**

1. **Clear cache:**
   - Ctrl+Shift+Del
   - Delete cached CSS/JS
   - Hard refresh (Ctrl+F5)

2. **Check console for errors:**
   - F12 → Console tab
   - Look for red errors

3. **Verify CSS files load:**
   ```bash
   # Should return CSS
   curl http://localhost/erms-deploy/assets/css/style.css
   ```

---

## Performance Issues

### "Site loading very slowly"

**Symptoms:** Pages take 10+ seconds to load

**Causes:**

- Slow database queries
- Missing indexes
- Large uploads
- Server resources

**Solutions:**

1. **Check database query time:**

   ```sql
   SET SESSION query_time_out = 5000;  -- MySQL 8.0+
   SHOW FULL PROCESSLIST;
   ```

2. **Add indexes:**

   ```sql
   -- Common indexes
   ALTER TABLE events ADD INDEX (category_id);
   ALTER TABLE registrations ADD INDEX (event_id);
   ALTER TABLE registrations ADD INDEX (user_id);
   ```

3. **Enable query caching:**

   ```ini
   # In my.cnf or php.ini
   query_cache_type = 1
   query_cache_size = 268435456
   ```

4. **Check server resources:**
   ```bash
   # Linux
   free -h
   df -h
   top
   ```

### "Memory Exhausted" Error

**Symptoms:** `Fatal error: Allowed memory size exceeded`

**Causes:**

- Large file upload
- Memory limit too low
- Infinite loop in code

**Solutions:**

1. **Increase PHP memory:**

   ```php
   define('WP_MEMORY_LIMIT', '256M');

   // Or in php.ini
   memory_limit = 256M
   ```

2. **Check file uploads:**

   ```php
   // Limit upload size
   define('MAX_UPLOAD_SIZE', 5242880);  // 5MB
   ```

3. **Profile code:**
   ```bash
   # Enable XDebug profiling
   # Check output for memory usage
   ```

---

## Security Issues

### "Too many login attempts"

**Symptoms:** Account temporarily locked

**Causes:**

- Exceeded login retry limit
- Brute force detection

**Solutions:**

1. **Wait for timeout:**
   - Default: 15 minutes
   - Prevent further attempts
   - Then try again

2. **Use password reset:**
   - Go to `/forgot-password.php`
   - Reset password via email
   - Login with new password

3. **Disable rate limiting (dev only):**
   ```php
   define('LOGIN_ATTEMPT_LIMIT', PHP_INT_MAX);
   ```

### "Security Alert: Suspicious Activity"

**Symptoms:** Account flagged for verification

**Causes:**

- Login from new location
- Multiple failed attempts
- Security policy triggered

**Solutions:**

1. **Verify identity:**
   - Go to `/security-alert.php`
   - Complete verification
   - Check recovery email

2. **Review device history:**
   - Profile → Security → Devices
   - Mark devices as trusted
   - Sign out suspicious sessions

3. **Reset password:**
   - If account compromised
   - Use forgot-password flow
   - Create strong new password

### "CSRF Token Missing"

**Symptoms:** `CSRF validation failed` error

**Causes:**

- Session expired
- Token mismatch
- Cookie issue

**Solutions:**

1. **Refresh page and try again:**
   - Session refreshes token
   - Reload form

2. **Clear cookies:**
   - Browser → Settings → Clear Cookies
   - For this domain
   - Refresh page

3. **Check session timeout:**
   - Might be expired
   - Login again
   - Try action again

---

## Getting Help

### Debug Checklist

Before reporting issue:

- [ ] Check PHP error logs
- [ ] Check browser console (F12)
- [ ] Verify database connection
- [ ] Confirm PHP version (7.4+)
- [ ] Try different browser
- [ ] Clear cache (Ctrl+Shift+Del)
- [ ] Search docs for similar issue
- [ ] Check GitHub issues

### Enable Debug Mode

```php
// In config.php
define('DEBUG_MODE', true);
define('LOG_DIR', __DIR__ . '/logs/');
```

### Collect Diagnostic Info

```bash
# System info
php -v
mysql --version
curl --version

# PHP modules
php -m

# Web server config
apache2ctl -v

# File permissions
ls -la config.php
ls -la backend/
```

### Report Issue

Include:

1. **Error message** (exact text)
2. **Steps to reproduce** (numbered list)
3. **System info** (OS, PHP version, MySQL version)
4. **Configuration** (sanitized, no passwords)
5. **Recent changes** (what changed before issue)
6. **Logs** (PHP error log, browser console)

---

For more information:

- [README.md](README.md)
- [INSTALLATION.md](INSTALLATION.md)
- [CONFIG.md](CONFIG.md)
- [FEATURES.md](FEATURES.md)
