# 🏗️ Architecture Guide

Technical documentation of ERMS project structure, design patterns, and code organization.

## Table of Contents

- [Directory Structure](#directory-structure)
- [Design Patterns](#design-patterns)
- [Request Flow](#request-flow)
- [Database Schema](#database-schema)
- [Security Architecture](#security-architecture)
- [Frontend Architecture](#frontend-architecture)
- [Code Conventions](#code-conventions)

---

## Directory Structure

```
erms/
├── admin/                    # Admin panel pages
│   ├── login.php            # Admin authentication
│   ├── dashboard.php        # Admin overview
│   ├── users.php            # User management
│   ├── events.php           # Event management
│   ├── categories.php       # Category management
│   ├── registrations.php    # Admin registration view
│   ├── export.php           # Data export
│   ├── invite.php           # Organizer invites
│   └── partials/
│       └── sidebar.php      # Navigation sidebar
│
├── organizer/               # Organizer portal
│   ├── login.php            # Organizer login
│   ├── dashboard.php        # Organizer dashboard
│   ├── events.php           # Event management
│   ├── registrations.php    # Registration management
│   ├── export.php           # Data export
│   ├── profile.php          # Organizer profile
│   ├── export_download.php  # Download export files
│   ├── organizer_helpers.php # Organizer utilities
│   └── partials/            # Reusable components
│
├── backend/                 # Core business logic
│   ├── db_connect.php       # Database connection
│   ├── auth_guard.php       # Authentication middleware
│   ├── session_manager.php  # Session handling
│   ├── csrf_helper.php      # CSRF token generation/validation
│   ├── email_helper.php     # Email sending
│   ├── password_helper.php  # Password hashing
│   ├── login_limiter.php    # Rate limiting
│   ├── audit_log.php        # Audit logging
│   ├── totp_helper.php      # 2FA TOTP
│   ├── passkey_helper.php   # WebAuthn passkeys
│   ├── device_history_helper.php  # Device tracking
│   ├── avatar_helper.php    # Avatar handling
│   ├── google_oauth.php     # Google OAuth
│   ├── security_headers.php # Security headers
│   ├── maintenance_guard.php # Maintenance mode
│   ├── waitlist_helper.php  # Waitlist logic
│   ├── paginate.php         # Pagination
│   └── ...                  # Other helpers
│
├── db/                      # Database migrations
│   ├── 001_schema.sql       # Core schema
│   ├── 002_seed_local.sql   # Test data
│   ├── 003_migrate.sql      # Schema updates
│   ├── 004_waitlist.sql     # Waitlist feature
│   ├── 005_avatar.sql       # Avatar support
│   ├── 006_consent.sql      # Terms/privacy
│   ├── 007_security_upgrade.sql  # 2FA, device history
│   ├── 008_passkeys.sql     # Passkey support
│   └── README.md            # Migration guide
│
├── assets/                  # Static files
│   ├── css/
│   │   ├── global.css       # Global styles
│   │   ├── style.css        # Main styles
│   │   ├── admin.css        # Admin panel
│   │   ├── organizer.css    # Organizer portal
│   │   ├── home.css         # Landing page
│   │   └── ...
│   ├── js/
│   │   ├── admin.js         # Admin functionality
│   │   ├── events.js        # Event browser
│   │   ├── admin-*.js       # Admin-specific features
│   │   └── ...
│   └── img/                 # Images, icons, webfonts
│
├── vendor/                  # Composer dependencies
│   ├── autoload.php         # PSR-4 autoloader
│   └── ...
│
├── config.php               # Configuration (generated)
├── config.php.example       # Configuration template
├── index.php                # Landing page
├── login.php                # Student/organizer login
├── register.php             # Student registration
├── dashboard.php            # Student dashboard
├── events.php               # Event browser
├── my-registrations.php     # Registration history
├── profile.php              # Student profile
├── profile_2fa.php          # 2FA management
├── forgot-password.php      # Password reset request
├── reset-password.php       # Password reset form
├── verify-email.php         # Email verification
├── verify-2fa.php           # 2FA verification
├── security-alert.php       # Security recovery
├── maintenance.php          # Maintenance page
├── terms.php                # Terms of service
├── privacy.php              # Privacy policy
├── re-agree.php             # Consent re-agreement
├── .htaccess                # Apache rewrite rules
├── composer.json            # Composer dependencies
├── README.md                # Project overview
├── INSTALLATION.md          # Setup guide
├── CONFIG.md                # Configuration reference
├── FEATURES.md              # Feature documentation
├── ARCHITECTURE.md          # This file
├── TROUBLESHOOTING.md       # Troubleshooting guide
└── DEPLOY.md                # Deployment guide
```

---

## Design Patterns

### MVC-Inspired Pattern

While not strict MVC, the architecture follows conventions:

**Model:** `backend/` helpers handle database operations

```php
// backend/auth_guard.php
function get_user_by_email($email) {
    $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
    $stmt->execute([$email]);
    return $stmt->fetch();
}
```

**View:** PHP templates render HTML

```php
// events.php
include 'backend/auth_guard.php';  // Check auth
$events = get_events();             // Get data
include 'templates/events_view.php'; // Render
```

**Controller:** Page files handle requests and business logic

```php
// events.php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $event_id = $_POST['event_id'];
    register_for_event($user_id, $event_id);
}
```

### Helper Pattern

Functionality grouped in helper files by concern:

```
backend/
├── auth_guard.php         # Authentication
├── email_helper.php       # Email sending
├── password_helper.php    # Password operations
├── csrf_helper.php        # CSRF protection
└── ...
```

Each helper includes related functions:

```php
// backend/password_helper.php
function hash_password($password)
function verify_password($password, $hash)
function check_password_breach($password)
```

### Middleware Pattern

Guards applied at page entry:

```php
// events.php (top of file)
require 'backend/auth_guard.php';      // Check login
require 'backend/csrf_helper.php';     // CSRF check
require 'backend/maintenance_guard.php'; // Maintenance check
```

---

## Request Flow

### Typical Page Request

```
Client Request
    ↓
index.php (entry point)
    ↓
Include backend/db_connect.php (connect to DB)
    ↓
Include backend/auth_guard.php (check login)
    ↓
Include middleware (csrf, maintenance, etc.)
    ↓
Process POST/GET data
    ↓
Execute business logic (database operations)
    ↓
Render template / redirect
    ↓
Response to client
```

### Authentication Flow

```
Login Request
    ↓
login.php receives form data
    ↓
Validate CSRF token
    ↓
Rate limit check (login_limiter.php)
    ↓
Fetch user from database
    ↓
Verify password (bcrypt)
    ↓
If 2FA enabled → verify TOTP code
    ↓
Create session ($_SESSION variables)
    ↓
Set secure cookie
    ↓
Redirect to dashboard
```

### Registration Flow

```
Register Request
    ↓
register.php receives form data
    ↓
Validate inputs (email, password, etc.)
    ↓
Check if email exists
    ↓
Check password breach (HIBP)
    ↓
Hash password (bcrypt)
    ↓
Insert user record
    ↓
If email verification required → send link
    ↓
Redirect to login/verify email page
```

### Event Registration Flow

```
Event Register Request
    ↓
events.php receives registration
    ↓
Check user is authenticated
    ↓
Verify CSRF token
    ↓
Check event exists and is open
    ↓
Check slot availability
    ↓
Check not already registered
    ↓
If slots available → insert registration
    ↓
If full → add to waitlist
    ↓
Send confirmation email
    ↓
Redirect with success message
```

---

## Database Schema

### Core Tables

**users**

```sql
CREATE TABLE users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    email VARCHAR(255) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    first_name VARCHAR(100),
    last_name VARCHAR(100),
    phone VARCHAR(20),
    role ENUM('student', 'organizer', 'admin') DEFAULT 'student',
    is_active BOOLEAN DEFAULT 1,
    avatar LONGBLOB,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
```

**events**

```sql
CREATE TABLE events (
    id INT PRIMARY KEY AUTO_INCREMENT,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    date_time DATETIME NOT NULL,
    location VARCHAR(255),
    capacity INT NOT NULL,
    organizer_id INT NOT NULL REFERENCES users(id),
    category_id INT REFERENCES categories(id),
    is_published BOOLEAN DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (organizer_id) REFERENCES users(id)
);
```

**registrations**

```sql
CREATE TABLE registrations (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL REFERENCES users(id),
    event_id INT NOT NULL REFERENCES events(id),
    status ENUM('registered', 'waitlisted', 'cancelled') DEFAULT 'registered',
    registered_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY (user_id, event_id)
);
```

### Security Tables

**totp_secrets** (2FA)

```sql
CREATE TABLE totp_secrets (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT UNIQUE NOT NULL REFERENCES users(id),
    secret VARCHAR(32) NOT NULL,
    enabled BOOLEAN DEFAULT 0
);
```

**passkeys** (WebAuthn)

```sql
CREATE TABLE passkeys (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL REFERENCES users(id),
    credential_id VARCHAR(255) UNIQUE NOT NULL,
    public_key TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
```

**audit_logs** (Activity tracking)

```sql
CREATE TABLE audit_logs (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT REFERENCES users(id),
    action VARCHAR(100) NOT NULL,
    resource_type VARCHAR(50),
    resource_id INT,
    ip_address VARCHAR(45),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
```

**device_history** (Device tracking)

```sql
CREATE TABLE device_history (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL REFERENCES users(id),
    device_name VARCHAR(255),
    ip_address VARCHAR(45),
    last_login TIMESTAMP,
    is_trusted BOOLEAN DEFAULT 0
);
```

---

## Security Architecture

### Authentication

1. **Password Storage:** bcrypt hashing with cost 10

   ```php
   $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]);
   ```

2. **Session Management:**
   - Secure cookies (HttpOnly, Secure, SameSite)
   - Regenerate ID after login
   - Timeout with warning modal

3. **CSRF Protection:**
   - Token generated per session
   - Validated on all state-changing requests
   - Form token + header token

### Authorization

**Role-based access control (RBAC):**

```php
// Student - can view/edit own events and registrations
// Organizer - can manage owned events and registrations
// Admin - can manage all resources

// Check in page:
if ($user['role'] !== 'admin') {
    exit('Unauthorized');
}
```

### Input Validation

**All inputs validated and sanitized:**

```php
// Filter and validate
$email = filter_var($_POST['email'], FILTER_VALIDATE_EMAIL);
$capacity = filter_var($_POST['capacity'], FILTER_VALIDATE_INT);

// Prepared statements prevent SQL injection
$stmt = $pdo->prepare('SELECT * FROM events WHERE id = ?');
$stmt->execute([$event_id]);
```

### Security Headers

```php
// backend/security_headers.php
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('X-XSS-Protection: 1; mode=block');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Content-Security-Policy: default-src \'self\'');
header('Strict-Transport-Security: max-age=31536000');
```

---

## Frontend Architecture

### CSS Organization

**Global Styles** (`assets/css/global.css`)

- Reset and base styles
- Color variables
- Typography

**Page-specific Styles** (`assets/css/style.css`, `admin.css`, etc.)

- Component styles
- Layout styles
- Responsive design

**Theme Support**

```javascript
// assets/js/theme.js
if (document.documentElement.getAttribute("data-theme") === "dark") {
  // Apply dark mode CSS variables
}
```

### JavaScript Organization

**Vanilla JavaScript** (no frameworks)

**Utility Functions** (`assets/js/utils.js`)

- AJAX helpers
- DOM utilities
- Form validation

**Page-specific Modules** (`assets/js/events.js`, etc.)

- Event handlers
- Dynamic UI updates
- API calls

**Modal System** (`assets/js/modal.js`)

- Reusable modal component
- Confirmation dialogs
- Alert messages

### Component Pattern

Reusable HTML components:

```
templates/
├── event_card.php       # Event card component
├── registration_row.php # Registration row
├── modal.php            # Modal template
└── ...
```

Include where needed:

```php
<?php foreach ($events as $event) {
    include 'templates/event_card.php';
} ?>
```

---

## Code Conventions

### File Organization

**One responsibility per file**

```
backend/
├── auth_guard.php           # Auth only
├── email_helper.php         # Email only
├── password_helper.php      # Passwords only
```

### Naming Conventions

**Functions:** snake_case

```php
function get_user_by_email($email)
function register_for_event($user_id, $event_id)
```

**Variables:** snake_case

```php
$user_email = $_POST['email'];
$event_id = $_GET['event'];
```

**Classes:** PascalCase (if used)

```php
class EmailService
class DatabaseConnection
```

**Constants:** UPPER_SNAKE_CASE

```php
define('DB_HOST', 'localhost');
define('SESSION_TIMEOUT', 1800);
```

### Code Style

**Indentation:** 4 spaces

**Braces:** Opening on same line

```php
function get_user($id) {
    if ($id) {
        return $user;
    }
}
```

**Long lines:** Break at 80 characters

```php
$users = $pdo->prepare(
    'SELECT * FROM users WHERE created_at > ?'
);
```

### Error Handling

**Try-Catch for exceptions:**

```php
try {
    $pdo->query($sql);
} catch (PDOException $e) {
    error_log('Database error: ' . $e->getMessage());
    die('Database error occurred');
}
```

**Return false on failure:**

```php
function get_user($id) {
    try {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch();
    } catch (Exception $e) {
        return false;
    }
}
```

### Comments

**Function documentation:**

```php
/**
 * Register user for event
 *
 * @param int $user_id User ID
 * @param int $event_id Event ID
 * @return bool Success status
 */
function register_for_event($user_id, $event_id) {
    // Implementation
}
```

**Inline comments for complex logic:**

```php
// Check if user already registered to avoid duplicates
$existing = $pdo->prepare(
    'SELECT id FROM registrations WHERE user_id = ? AND event_id = ?'
);
```

---

## Extending the System

### Adding a New Feature

1. **Create database migration** in `db/`
2. **Create backend helper** in `backend/`
3. **Create UI page** in root or subdirectory
4. **Add styles** to `assets/css/`
5. **Add JavaScript** to `assets/js/`
6. **Update configuration** in `config.php`
7. **Document** in `FEATURES.md`

### Adding a New Page

```php
// pages/new_page.php
<?php
// 1. Include dependencies
require 'backend/db_connect.php';
require 'backend/auth_guard.php';

// 2. Check authorization
if ($user['role'] !== 'admin') {
    exit('Unauthorized');
}

// 3. Handle requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Process form
}

// 4. Get data
$data = get_data();

// 5. Render
?>
<!DOCTYPE html>
<html>
<head>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <!-- Content -->
</body>
</html>
```

---

For more information:

- [README.md](README.md)
- [FEATURES.md](FEATURES.md)
- [CONFIG.md](CONFIG.md)
