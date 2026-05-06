# 🤝 Contributing Guide

Guidelines for contributing to ERMS development.

## Table of Contents

- [Getting Started](#getting-started)
- [Development Setup](#development-setup)
- [Code Guidelines](#code-guidelines)
- [Git Workflow](#git-workflow)
- [Commit Messages](#commit-messages)
- [Pull Requests](#pull-requests)
- [Testing](#testing)
- [Documentation](#documentation)
- [Reporting Issues](#reporting-issues)

---

## Getting Started

### Prerequisites

- PHP 7.4 or higher
- MySQL 5.6+ or MariaDB 10.3+
- Git
- Text editor or IDE (VS Code recommended)
- Basic understanding of PHP and MySQL

### First Steps

1. Fork the repository
2. Clone your fork: `git clone https://github.com/yourname/erms.git`
3. Add upstream remote: `git remote add upstream https://github.com/original/erms.git`
4. Create a feature branch: `git checkout -b feature/your-feature`

---

## Development Setup

### 1. Local Environment

```bash
# Clone repository
git clone <your-fork-url>
cd erms

# Set up configuration
cp config.php.example config.php
```

### 2. Database Setup

```bash
# Create database
mysql -u root -p -e "CREATE DATABASE erms_dev;"

# Import schema
mysql -u root -p erms_dev < db/001_schema.sql

# Import test data
mysql -u root -p erms_dev < db/002_seed_local.sql
```

### 3. Configuration

Edit `config.php`:

```php
<?php
// Database
define('DB_HOST', 'localhost');
define('DB_NAME', 'erms_dev');
define('DB_USER', 'root');
define('DB_PASS', '');

// Application
define('APP_HTTPS', false);
define('APP_BASE_URL', 'http://localhost/erms-dev');
define('APP_NAME', 'ERMS Dev');

// Development settings
define('DEBUG_MODE', true);
define('ADMIN_LOGIN_KEY', 'dev-key');
```

### 4. Start Development

```bash
# Start XAMPP/web server
# Visit http://localhost/erms-dev

# Test accounts (from seed data):
# Student: student@test.com / password
# Organizer: organizer@test.com / password
# Admin: http://localhost/erms-dev/admin/login.php?key=dev-key
```

---

## Code Guidelines

### PHP Coding Standards

**Follow PSR-12 conventions:**

```php
<?php
// Opening tag on first line
// Namespace declaration (if using)

// Imports
use Some\Namespace;

// Class definition
class MyClass {
    // Properties
    private $property;

    // Constructor
    public function __construct() {
        // Implementation
    }

    // Methods - use camelCase
    public function myMethod() {
        // Code
    }
}
```

### Naming Conventions

**Functions:** snake_case

```php
function get_user_by_email($email) {}
function validate_email_address($email) {}
```

**Variables:** snake_case

```php
$user_id = 123;
$event_title = 'Conference';
```

**Constants:** UPPER_SNAKE_CASE

```php
define('MAX_UPLOAD_SIZE', 5242880);
define('SESSION_TIMEOUT', 1800);
```

**Database tables:** snake_case, plural

```
users, events, registrations, audit_logs
```

**Database columns:** snake_case

```
first_name, last_name, created_at, updated_at
```

### Indentation & Formatting

- **Indentation:** 4 spaces (not tabs)
- **Line length:** Max 120 characters
- **Brace style:** Opening brace on same line

```php
function example($param) {
    if ($param) {
        return true;
    }
    return false;
}
```

### Error Handling

**Always use try-catch for database operations:**

```php
try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetch();
} catch (PDOException $e) {
    error_log('Database error: ' . $e->getMessage());
    return false;
}
```

**Validate all inputs:**

```php
// Validate before using
$email = filter_var($_POST['email'], FILTER_VALIDATE_EMAIL);
if (!$email) {
    $_SESSION['error'] = 'Invalid email address';
    return;
}

// Use prepared statements
$stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
$stmt->execute([$email]);
```

### Security Best Practices

**Password hashing:**

```php
// Hashing (registration)
$hash = password_hash($_POST['password'], PASSWORD_BCRYPT);

// Verification (login)
if (password_verify($_POST['password'], $stored_hash)) {
    // Success
}
```

**CSRF protection:**

```php
// In forms
<input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">

// In PHP
if ($_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    die('CSRF token mismatch');
}
```

**Prepared statements (always):**

```php
// Good
$stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
$stmt->execute([$email]);

// BAD - never do this
$sql = "SELECT * FROM users WHERE email = '$email'";
```

### Documentation

**Document functions:**

```php
/**
 * Get user by email address
 *
 * @param string $email User email
 * @return array|false User data or false if not found
 */
function get_user_by_email($email) {
    // Implementation
}
```

**Comment complex logic:**

```php
// Check if user already registered (prevent duplicates)
$existing = $pdo->prepare(
    'SELECT id FROM registrations WHERE user_id = ? AND event_id = ?'
);
$existing->execute([$user_id, $event_id]);

if ($existing->rowCount() > 0) {
    throw new Exception('Already registered');
}
```

---

## Git Workflow

### Branches

**Branch naming convention:**

```
feature/description-of-feature
bugfix/description-of-bug
docs/description-of-docs
refactor/description-of-refactor
```

**Examples:**

```bash
git checkout -b feature/add-email-verification
git checkout -b bugfix/fix-passkey-registration
git checkout -b docs/update-readme
```

### Creating a Branch

```bash
# Update main branch
git checkout main
git pull upstream main

# Create feature branch
git checkout -b feature/your-feature
```

### Making Changes

```bash
# Make changes to files
# Edit/create/delete as needed

# Check status
git status

# Stage changes
git add .
# Or specific files
git add file1.php file2.php

# Commit changes (see commit message guidelines below)
git commit -m "feat: add email verification system"
```

### Keeping Up to Date

```bash
# Fetch latest changes
git fetch upstream

# Rebase on latest main
git rebase upstream/main

# If conflicts occur, resolve and continue
git rebase --continue
```

### Pushing Changes

```bash
# Push to your fork
git push origin feature/your-feature
```

---

## Commit Messages

**Format:** `type(scope): subject`

**Types:**

- `feat:` - New feature
- `fix:` - Bug fix
- `docs:` - Documentation
- `style:` - Code style (formatting, missing semicolons)
- `refactor:` - Code refactoring
- `perf:` - Performance improvement
- `test:` - Test changes
- `chore:` - Build, dependencies, config

**Examples:**

```bash
# Feature
git commit -m "feat(auth): add email verification"

# Bug fix
git commit -m "fix(events): prevent duplicate registrations"

# Documentation
git commit -m "docs(readme): update installation steps"

# Code style
git commit -m "style(profile): fix indentation in form"

# Refactoring
git commit -m "refactor(helpers): simplify password validation"
```

**Message guidelines:**

- Use imperative mood ("add" not "added" or "adds")
- Don't capitalize first letter
- No period at end
- Limit to 50 characters
- Add body explanation if needed (after blank line)

```bash
git commit -m "feat(auth): add email verification

Add SMTP configuration for sending verification emails.
Implement verification link generation and validation.
Add resend verification email functionality."
```

---

## Pull Requests

### Before Submitting

1. **Update your branch:**

   ```bash
   git fetch upstream
   git rebase upstream/main
   ```

2. **Test your changes:**
   - Verify functionality
   - Check for errors in console
   - Test edge cases

3. **Run code checks:**

   ```bash
   # Check PHP syntax
   php -l file.php
   ```

4. **Review your own code:**
   - Did I follow guidelines?
   - Are there any security issues?
   - Is error handling complete?

### Creating PR

1. **Push your branch:**

   ```bash
   git push origin feature/your-feature
   ```

2. **Open PR on GitHub:**
   - Use clear title
   - Reference related issues
   - Describe changes in detail

**PR Title Format:**

```
[Type] Brief description

feat: Add email verification system
fix: Fix passkey registration on mobile
docs: Update installation guide
```

**PR Description Template:**

```markdown
## Description

Brief explanation of changes.

## Related Issue

Closes #123

## Changes Made

- Change 1
- Change 2
- Change 3

## Testing

- [ ] Tested on localhost
- [ ] Tested in different browsers
- [ ] No console errors
- [ ] Existing features still work

## Screenshots (if applicable)

[Add screenshots for UI changes]

## Security Considerations

Any security implications or precautions taken?
```

### Review Process

- Maintainers will review your PR
- Respond to feedback and requests
- Make requested changes
- Rebase if needed
- Wait for approval

---

## Testing

### Manual Testing

**Before submitting PR:**

```
[ ] Feature works as expected
[ ] No JavaScript errors (F12 console)
[ ] No PHP errors in logs
[ ] Mobile responsive (if UI change)
[ ] Different browsers tested
[ ] Existing tests still pass
```

### Test Accounts

**Local testing credentials:**

```
Student:    student@test.com / password
Organizer:  organizer@test.com / password
Admin:      Login with key: dev-key
```

### Database Testing

```bash
# Verify data
mysql -u root -p erms_dev
> SELECT * FROM users;
> SELECT COUNT(*) FROM registrations;

# Reset test data
mysql -u root -p erms_dev < db/002_seed_local.sql
```

### Security Testing

**Always test:**

- [ ] SQL injection prevention (prepared statements)
- [ ] CSRF token validation
- [ ] Authentication checks
- [ ] Authorization checks
- [ ] Input validation
- [ ] Error messages don't leak info

---

## Documentation

### Update Documentation

If your change affects user-facing features:

1. Update [FEATURES.md](FEATURES.md)
2. Update [CONFIG.md](CONFIG.md) if config changes
3. Update [README.md](README.md) if needed
4. Add to [TROUBLESHOOTING.md](TROUBLESHOOTING.md) if applicable

### Document Your Code

```php
/**
 * Generate email verification token
 *
 * @param int $user_id User ID
 * @param int $expires_in Expiry time in seconds (default: 1 hour)
 * @return string Generated token
 * @throws Exception If user not found
 */
function generate_verification_token($user_id, $expires_in = 3600) {
    // Implementation
}
```

---

## Reporting Issues

### Before Reporting

- [ ] Search existing issues
- [ ] Try latest code
- [ ] Check troubleshooting guide
- [ ] Verify not user error

### Issue Template

**Title:** Clear, concise description

**Description:**

```markdown
## Describe the issue

Clear description of problem.

## Steps to Reproduce

1. Go to...
2. Click on...
3. Error occurs

## Expected Behavior

What should happen.

## Actual Behavior

What actually happens.

## Environment

- PHP version:
- MySQL version:
- OS:
- Browser:

## Error Messages
```

[Paste any error messages]

```

## Additional Context
Any other information.
```

### Bug Report Checklist

- [ ] Able to reproduce
- [ ] Not already reported
- [ ] Using latest code
- [ ] Provided error message
- [ ] Provided steps to reproduce
- [ ] Provided environment details

---

## Code Review Checklist

**Reviewers:** Check these items

- [ ] Code follows conventions
- [ ] Security best practices followed
- [ ] Error handling implemented
- [ ] No hardcoded values
- [ ] Functions documented
- [ ] Tests pass
- [ ] Documentation updated
- [ ] No unnecessary dependencies added

---

## Resources

- [PHP PSR-12 Coding Standard](https://www.php-fig.org/psr/psr-12/)
- [OWASP Security Guidelines](https://owasp.org/)
- [Git Documentation](https://git-scm.com/doc)
- [MySQL Documentation](https://dev.mysql.com/doc/)

---

## Questions?

- Check [README.md](README.md)
- Review [ARCHITECTURE.md](ARCHITECTURE.md)
- Check existing issues on GitHub
- Start a discussion

---

**Thank you for contributing!** 🙏

Your contributions make ERMS better for everyone.
