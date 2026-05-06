# ERMS - Event Registration & Management System

**Cebu Technological University - Danao Campus**

> A comprehensive PHP and MySQL web application for managing campus events, student registrations, organizer workflows, and admin operations.

ERMS is built with **plain PHP**, **vanilla JavaScript**, and **server-side rendering**, featuring modal-based confirmations, responsive layouts, and feature-gated security upgrades.

## What's Included

| Feature               | Description                                                                      |
| --------------------- | -------------------------------------------------------------------------------- |
| **Student Portal**    | Browse events, register, join waitlists, track registration history              |
| **Organizer Portal**  | Manage events, registrations, exports, and profile settings                      |
| **Admin Panel**       | User, event, category, and invite management with audit logging                  |
| **Security Features** | Email verification, 2FA, passkeys, Google OAuth, device history, security alerts |
| **Theme Support**     | Dark and light mode toggle                                                       |
| **Maintenance Mode**  | Scheduled downtime handling                                                      |
| **Real-time Modals**  | Shared modal system for confirmations, alerts, and session warnings              |

## Key Features

### Authentication & Security

- Public landing page with event highlights
- Unified student and organizer login
- Admin login with secret key protection
- Student registration, password recovery, email verification, and 2FA flows
- Google OAuth sign-in integration
- Cloudflare Turnstile bot protection on public forms
- Passkey and WebAuthn support

### Student Portal

- **Event Management**: Browse, search, filter, and sort events
- **Registration**: Register with slot validation and duplicate prevention
- **Waitlist**: Join or leave waitlists for full events
- **History**: Track registration status and changes
- **Profile**: Update profile, password, avatar, and consent records

### Organizer Portal

- **Event Control**: Create, edit, and manage personal events
- **Registrations**: Review and update event registrations
- **Export**: Download event and registration data
- **Profile Management**: Manage password, 2FA, and passkeys
- **Analytics**: View profile stats and recent activity

### Admin Panel

- **User Management**: Manage students, organizers, and admins
- **Event Management**: Create, edit, delete, and filter events
- **Categories**: Organize events by category
- **Invites**: Manage organizer invitations
- **Audit Logs**: Review account activity and system events
- **Security**: Handle deactivation and account recovery workflows

### Advanced Security

- Prepared statements throughout
- bcrypt password hashing
- CSRF protection on forms and AJAX
- Session timeout warnings
- Live `is_active` checks during sessions
- Optional 2FA, passkeys, email verification, breach checks
- Device history tracking
- Schema-aware feature gating

## Tech Stack

| Layer                  | Technology                      |
| ---------------------- | ------------------------------- |
| **Backend**            | PHP 7.4+                        |
| **Database**           | MySQL 5.6+ / MariaDB 10.3+      |
| **Frontend**           | HTML5, CSS3, Vanilla JavaScript |
| **Password Hashing**   | bcrypt                          |
| **Email**              | PHP Mail, SMTP, or Resend       |
| **Bot Protection**     | Cloudflare Turnstile            |
| **Package Management** | Composer                        |

## System Requirements

- **PHP**: 7.4 or higher
- **Database**: MySQL 5.6+ or MariaDB 10.3+
- **Web Server**: Apache with `mod_rewrite`
- **PHP Extensions**: PDO, PDO_MySQL, cURL, mbstring

## Quick Start

### Local Development Setup

> For detailed setup instructions, see [INSTALLATION.md](resources/INSTALLATION.md)

1. Place the project in your XAMPP `htdocs`:

   ```
   C:\xampp\htdocs\erms-deploy\
   ```

2. Create the database:
   - Open `http://localhost/phpmyadmin`
   - Import `db/001_schema.sql`
   - Import `db/002_seed_local.sql`

3. Configure the application:

   ```bash
   cp config.php.example config.php
   ```

4. Visit `http://localhost/erms-deploy/`

### Production Deployment

> For comprehensive deployment guide, see [DEPLOY.md](resources/DEPLOY.md)

1. Upload project files to web root
2. Create database in your host panel
3. Import `db/001_schema.sql`
4. Configure:
   ```bash
   cp config.php.example config.php
   # Edit with real credentials
   ```
5. Set real database, mail, and domain settings
6. Enable HTTPS and Turnstile

## Configuration

The application supports both `config.php` constants and environment variables via `.env` file.

**Key Configuration Variables:**

```env
# Application
APP_HTTPS=true
APP_BASE_URL=https://yourdomain.com
APP_NAME=ERMS | CTU Danao

# Database
DB_HOST=localhost
DB_NAME=your_db_name
DB_USER=your_db_user
DB_PASS=your_db_password

# Email
MAIL_METHOD=php_mail
MAIL_FROM_ADDRESS=no-reply@yourdomain.com

# Admin Access
ADMIN_LOGIN_KEY=your-admin-login-key
ADMIN_REGISTER_KEY=optional

# Bot Protection
TURNSTILE_ENABLED=true
TURNSTILE_SITE_KEY=your-site-key
TURNSTILE_SECRET_KEY=your-secret-key

# Google OAuth (Optional)
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=

# Passkeys (Optional)
PASSKEYS_ENABLED=false
PASSKEYS_REQUIRE_HTTPS=true
PASSKEYS_RP_ID=yourdomain.com

# Maintenance
MAINTENANCE_MODE=0
```

> **Security Note:** Never commit `config.php` or `.env`. Add them to `.gitignore`.

For detailed configuration options, see [CONFIG.md](resources/CONFIG.md)

## Database Migrations

| File                          | Purpose                              |
| ----------------------------- | ------------------------------------ |
| `db/001_schema.sql`           | Core fresh-install schema            |
| `db/002_seed_local.sql`       | Local test data only                 |
| `db/003_migrate.sql`          | Upgrade existing database            |
| `db/004_waitlist.sql`         | Waitlist support                     |
| `db/005_avatar.sql`           | User avatar storage                  |
| `db/006_consent.sql`          | Terms and privacy consent            |
| `db/007_security_upgrade.sql` | 2FA, device history, security alerts |
| `db/008_passkeys.sql`         | Passkey and WebAuthn support         |

> See [Database Guide](resources/DEPLOY.md#database-migrations) for migration order and upgrade notes.

## Documentation

All documentation is located in the `resources/` folder:

- [INSTALLATION.md](resources/INSTALLATION.md) - Detailed setup guide
- [DEPLOY.md](resources/DEPLOY.md) - Production deployment guide
- [CONFIG.md](resources/CONFIG.md) - Configuration reference
- [ARCHITECTURE.md](resources/ARCHITECTURE.md) - Project structure and code organization
- [FEATURES.md](resources/FEATURES.md) - Detailed feature documentation
- [SECURITY.md](resources/SECURITY.md) - Security policies and best practices
- [TROUBLESHOOTING.md](resources/TROUBLESHOOTING.md) - Common issues and solutions
- [CONTRIBUTING.md](resources/CONTRIBUTING.md) - Development guidelines

## Common Pages

| Page          | Path                   | Purpose                         |
| ------------- | ---------------------- | ------------------------------- |
| Landing       | `index.php`            | Public event showcase           |
| Login         | `login.php`            | Student/organizer login         |
| Register      | `register.php`         | Student registration            |
| Dashboard     | `dashboard.php`        | Student dashboard               |
| Events        | `events.php`           | Event browsing and registration |
| Registrations | `my-registrations.php` | Registration history            |
| Profile       | `profile.php`          | User profile management         |
| 2FA           | `profile_2fa.php`      | Two-factor authentication       |
| Admin         | `admin/`               | Admin control panel             |
| Organizer     | `organizer/`           | Event organizer portal          |

## Troubleshooting

For common issues and solutions, see [TROUBLESHOOTING.md](resources/TROUBLESHOOTING.md)

Common quick fixes:

| Issue                          | Solution                                          |
| ------------------------------ | ------------------------------------------------- |
| **Blank page**                 | Check PHP error logs and `config.php`             |
| **Database connection failed** | Verify `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` |
| **Admin login shows 404**      | Use correct `?key=ADMIN_LOGIN_KEY` parameter      |
| **Passkeys not appearing**     | Enable `PASSKEYS_ENABLED` and import migration    |
| **Email not sending**          | Verify `MAIL_METHOD` and email credentials        |
| **Waitlist not working**       | Import `db/004_waitlist.sql` migration            |

## Project Structure

```
erms/
├── admin/                 # Admin panel pages
├── organizer/             # Organizer portal
├── backend/               # Core PHP helpers and logic
├── db/                    # Database migrations
├── assets/                # CSS, JavaScript, images
│   ├── css/              # Stylesheets
│   └── js/               # Client-side scripts
├── vendor/               # Composer dependencies
├── index.php             # Landing page
├── login.php             # Authentication
├── register.php          # Student registration
├── config.php            # Application configuration
└── README.md             # This file
```

## Security Best Practices

- Never commit `config.php` or `.env` files
- Always use HTTPS in production
- Keep PHP and MySQL updated
- Use strong admin keys
- Regularly review audit logs
- Enable 2FA for admin accounts
- Keep dependencies updated via Composer

## Notes

- Optional features are **schema-gated** — the UI only shows what the database supports
- Partially migrated databases won't expose broken UI
- The shared modal system is used for confirmations, alerts, and timeout warnings
- All forms include CSRF protection
- Password recovery links expire after 1 hour
- Session timeout warnings appear 5 minutes before expiration
