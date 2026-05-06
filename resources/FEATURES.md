# ✨ Features Guide

Detailed documentation of all ERMS features and functionality.

## Table of Contents

- [Authentication](#authentication)
- [Student Portal](#student-portal)
- [Organizer Portal](#organizer-portal)
- [Admin Panel](#admin-panel)
- [Security Features](#security-features)
- [Event Management](#event-management)
- [Registrations](#registrations)
- [User Management](#user-management)

---

## Authentication

### Login & Registration

**Student Registration:**

- New students can self-register on `/register.php`
- Email verification required (optional, configurable)
- Password strength validation
- Captcha protection (Cloudflare Turnstile)

**Login:**

- Unified login page for students and organizers (`/login.php`)
- Separate admin login behind secret key (`/admin/login.php?key=ADMIN_KEY`)
- "Remember me" functionality (7-day cookie)
- Session timeout with warning modal

**Password Recovery:**

- Forgot password request on `/forgot-password.php`
- Email with time-limited reset link (1 hour default)
- Password reset form at `/reset-password.php`
- Email validation on reset

### Multi-Factor Authentication (2FA)

**TOTP (Time-based One-Time Password):**

- Users can enable 2FA in profile settings
- QR code generation for authenticator apps
- Backup codes generated for account recovery
- Optional enforcement for admins

**Setup:**

1. Import: `db/007_security_upgrade.sql`
2. Users access: `Profile → Security → Two-Factor Authentication`
3. Scan QR code with authenticator app (Google Authenticator, Authy, etc.)
4. Enter verification code to confirm

### Passkeys / WebAuthn

**Passwordless Authentication:**

- Register security keys, biometric devices, or platform authenticators
- No password needed for login when passkeys enabled
- Backup codes for account recovery
- HTTPS required in production

**Setup:**

1. Import: `db/008_passkeys.sql`
2. Enable: `PASSKEYS_ENABLED = true` in config
3. Users access: `Profile → Security → Passkeys`
4. Register device: Hardware key, Windows Hello, Face ID, etc.

### Google OAuth

**Social Login Integration:**

- Login with Google account
- Email imported from Google
- Account linking for existing users
- Profile picture import (optional)

**Setup:**

1. Create OAuth credentials in Google Cloud Console
2. Configure: `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET`
3. Set redirect URI: `https://yourdomain.com/google-complete.php`

---

## Student Portal

### Event Discovery

**Browsing & Search:**

- `/events.php` - Main event listing
- Full-text search by event title/description
- Filter by:
  - Category
  - Date range
  - Capacity (available/full)
  - Status (upcoming/past)
- Sort by:
  - Date (nearest/farthest)
  - Capacity (most/least available)
  - Title (A-Z)
  - Recently added

**Event Details:**

- Event title, description, date/time
- Location and capacity
- Organizer information
- Registration deadline
- Current availability and waitlist status

### Registration Management

**Registering for Events:**

- One-click registration for available slots
- Duplicate prevention (can't register twice)
- Slot capacity checks
- Registration confirmation email
- Calendar integration (iCal download)

**Waitlist Management:**

- Join waitlist when event is full
- Automatic promotion when slot opens
- Waitlist status tracking
- Email notification on promotion

**Cancellation:**

- Cancel future registrations
- Immediate or scheduled cancellation
- Confirmation required
- Refund/cancellation email sent

**Registration History:**

- `/my-registrations.php` - View all registrations
- Status tracking:
  - **Registered** - Confirmed attendance
  - **Waitlisted** - Awaiting slot availability
  - **Cancelled** - Removed by student
  - **Completed** - Event finished
  - **No-show** - Didn't attend
- Export registration data

### User Profile

**Profile Management (`/profile.php`):**

- View/edit full name
- Change email address
- Upload/change avatar
- Update contact information

**Password Management:**

- Change current password
- Secure password requirements
- Session logout on change

**Security Settings:**

- Enable/disable 2FA
- Manage passkeys
- View active sessions
- Device history (if enabled)
- Security alerts (if enabled)

**Preferences:**

- Theme selection (light/dark mode)
- Email notification settings
- Language preference

### Terms & Consent

**Consent Pages:**

- `/terms.php` - Terms of service
- `/privacy.php` - Privacy policy
- Consent tracking and history
- Re-agreement prompts on updates (`/re-agree.php`)

---

## Organizer Portal

Located at `/organizer/` - requires organizer role.

### Event Management

**Create Events (`/organizer/events.php`):**

- Event title and description
- Date, time, and location
- Capacity (maximum attendees)
- Category selection
- Registration deadline
- Event image/banner
- Publish immediately or draft mode

**Edit Events:**

- Update all event details
- Manage capacity (can reduce for full events)
- Reschedule if needed
- Unpublish or delete

**Event Dashboard:**

- Overview of all owned events
- Quick stats: registrations, waitlist count
- Upcoming events highlighted
- Filter by status, category, date

### Registration Management

**Registrations List (`/organizer/registrations.php`):**

- View all registrations for owned events
- Search by student name/email
- Filter by:
  - Event
  - Status (registered/waitlisted/cancelled)
  - Date range
- Bulk actions:
  - Approve/reject registrations
  - Send messages
  - Export to CSV/Excel

**Attendee Details:**

- Student name, email, phone
- Registration date/time
- Attendance status
- Custom fields (if any)

**Attendance Tracking:**

- Mark students as present/absent
- Generate attendance reports
- QR code check-in (if enabled)

### Data Export (`/organizer/export.php`)

**Export Formats:**

- CSV (Excel compatible)
- PDF reports
- JSON (for integrations)

**Export Data:**

- Event information
- All registrations with details
- Attendance records
- Waitlist entries

**Custom Fields:**

- Select which fields to include
- Map to spreadsheet columns
- Template for future exports

### Profile & Settings

**Organizer Profile:**

- Organization/company name
- Bio and description
- Contact information
- Website/social links

**Security:**

- Password management
- 2FA setup
- Passkey registration
- Active sessions management

---

## Admin Panel

Located at `/admin/` - requires admin role and login key.

### User Management (`/admin/users.php`)

**User Directory:**

- Search by name, email, role
- Filter by:
  - Role (student/organizer/admin)
  - Status (active/inactive)
  - Registration date
  - Last login

**User Actions:**

- View user details and history
- Promote/demote roles
- Activate/deactivate accounts
- Reset passwords (admin override)
- View user audit log
- Delete accounts (with confirmation)

**User Details:**

- Registration date and IP
- Last login info
- 2FA and passkey status
- Account history

### Event Management (`/admin/events.php`)

**Admin Event Control:**

- Create system events
- View all events (not just owned)
- Edit any event
- Delete events
- Moderate event content
- Emergency reschedule

**Event Analytics:**

- Total registrations
- Capacity utilization
- Waitlist size
- No-show rate

### Category Management (`/admin/categories.php`)

**Manage Categories:**

- Create new event categories
- Edit category names/descriptions
- Delete unused categories
- Reorder categories
- Category usage statistics

### Organizer Invites (`/admin/invite.php`)

**Invite System:**

- Generate invitation links
- Set invite expiry dates
- Track invite usage
- Bulk invite generation
- Revoke invites

**Invite Process:**

1. Admin generates invite link
2. User registers with link
3. Account created as organizer
4. User can create events immediately

### Audit Logging (`/admin/dashboard.php`)

**Audit Log Features:**

- Complete action history
- User: who performed action
- Action: what was done
- Resource: what was affected
- Timestamp: when it occurred
- IP address: from where
- Status: success/failure

**Logged Events:**

- Login/logout
- Account creation/deletion
- Password changes
- Permission changes
- Event creation/modification
- Registration actions
- Failed login attempts
- Admin actions

**Audit Log Filtering:**

- Search by user
- Filter by action type
- Date range filter
- Export audit log

### Admin Dashboard (`/admin/dashboard.php`)

**Statistics:**

- Total users (by role)
- Active sessions
- Recent registrations
- Upcoming events
- System health checks

**Recent Activity:**

- Latest user registrations
- Recent login attempts
- Failed logins (security alerts)
- System errors
- Admin actions

**Quick Actions:**

- Create events
- Manage users
- Review audit logs
- Send system messages

---

## Security Features

### Email Verification

**Setup Required:** `db/006_consent.sql`

**Flow:**

1. Student registers
2. Verification email sent
3. Click link to verify
4. Can login after verification
5. Unverified account has limited access

### Device History

**Setup Required:** `db/007_security_upgrade.sql`

**Tracking:**

- Device type (browser, OS)
- IP address and location
- Login time
- Last activity
- Mark as recognized/suspicious

**User Actions:**

- View all active devices
- Sign out device remotely
- Mark device as compromised
- Receive alerts on new devices

### Security Alerts

**Alert Triggers:**

- Login from new location
- Login from suspicious IP
- Multiple failed login attempts
- Password changed
- 2FA disabled
- Account deactivated

**Recovery (`/security-alert.php`):**

- Verify identity via email
- Review suspicious activity
- Secure account options
- Force password reset

### Breach Checking (HIBP)

**Have I Been Pwned Integration:**

- Checks passwords against known breaches
- On registration and password change
- Non-blocking (warning shown)
- Optional API key for higher rate limits

### Cloudflare Turnstile

**Bot Protection:**

- Public forms (registration, password reset)
- Prevents automated attacks
- Invisible challenge by default
- Manual fallback option

---

## Event Management

### Event Lifecycle

1. **Creation** - Organizer creates event
2. **Draft** - Not visible to students
3. **Published** - Available for registration
4. **Registration Active** - Students can register
5. **Registration Closed** - Past deadline
6. **Event Date** - Event occurs
7. **Completed** - Event finished, ratings/feedback
8. **Archived** - Historical record

### Capacity Management

**Slot Availability:**

- Set maximum capacity
- Track current registrations
- Display available slots
- Automatic waitlist when full

**Overflow Handling:**

- Automatic waitlist creation
- Manual promotion from waitlist
- Oversell prevention (strict limits)

### Registration Deadline

**Types:**

- Fixed deadline (e.g., 1 day before)
- Custom end date/time
- No deadline (always open)

**Enforcement:**

- Can't register after deadline
- Waitlist may still be open
- Admin override available

---

## Registrations

### Registration States

| State          | Meaning           | Actions                      |
| -------------- | ----------------- | ---------------------------- |
| **Registered** | Confirmed slot    | Cancel, attended             |
| **Waitlisted** | No slot available | Cancel, notified if promoted |
| **Cancelled**  | Student removed   | Restore/relist               |
| **Completed**  | Event finished    | Rate, feedback               |
| **No-show**    | Didn't attend     | Mark status                  |

### Registration Actions

**Student Actions:**

- Register for event
- Join waitlist
- Cancel registration
- View confirmation
- Export to calendar

**Organizer Actions:**

- Approve registration
- Reject registration
- Mark attendance
- Add notes
- Send message

**Admin Actions:**

- Override registration
- Force removal
- Modify status
- Bulk operations

### Confirmation & Notifications

**Registration Confirmation:**

- Sent to student email
- Event details included
- Reminder emails before event
- Cancellation notice if removed

**Waitlist Notifications:**

- Confirmation of waitlist status
- Email if promoted
- Reminder to register if slot opens

---

## User Management

### Role-Based Access

**Student:**

- Browse and register for events
- Manage profile and registrations
- View security settings

**Organizer:**

- Create and manage events
- Manage registrations
- Export data
- Full profile control

**Admin:**

- All system management
- User administration
- Audit logging
- System configuration

### Account Status

**Active:**

- Full system access
- Can login normally

**Inactive/Deactivated:**

- Cannot login
- Data preserved
- Can be reactivated

**Suspended:**

- Account flagged for security
- Limited access
- Requires verification to restore

---

For configuration of features, see [CONFIG.md](CONFIG.md)  
For setup instructions, see [INSTALLATION.md](INSTALLATION.md)
