-- ============================================================
--  ERMS — Event Registration Management System
--  001_schema.sql — Core Schema (Tables + Indexes + Views)
--
--  Applies to:  LOCAL (XAMPP/MariaDB) and PRODUCTION (shared hosting)
--  Import this file FIRST, then:
--    Local dev  → run 002_seed_local.sql for test data
--    Upgrade    → run 003_migrate.sql on existing databases
--
--  Compatible with:
--    MySQL 5.6+    (InfinityFree, legacy shared hosts)
--    MySQL 5.7+    (Hostinger, Namecheap)
--    MySQL 8.0+    (DigitalOcean, Railway, PlanetScale)
--    MariaDB 10.3+ (XAMPP, WAMP, most shared hosts)
--
--  How to import
--  ─────────────
--  phpMyAdmin (shared hosting):
--    1. Click your database name in the left sidebar
--    2. Import tab → choose this file → Go
--
--  phpMyAdmin (local XAMPP — creates the DB automatically):
--    1. Click the SQL tab (NOT a database first)
--    2. Paste the CREATE DATABASE block below and uncomment it
--    3. Then import this file
--
--  MySQL CLI (local):
--    mysql -u root -p event_registration_db < 001_schema.sql
-- ============================================================

-- ── Uncomment these two lines for a FRESH local install ─────
-- CREATE DATABASE IF NOT EXISTS `event_registration_db`
--   DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
-- USE `event_registration_db`;

SET NAMES utf8mb4;
SET CHARACTER SET utf8mb4;
SET time_zone         = '+08:00';
SET foreign_key_checks = 0;
SET sql_mode          = 'NO_ENGINE_SUBSTITUTION';


-- ============================================================
--  TABLE 1: event_categories
--  Classification groups for events (Academic, Sports, etc.)
-- ============================================================
CREATE TABLE IF NOT EXISTS `event_categories` (
  `category_id`   INT          NOT NULL AUTO_INCREMENT,
  `category_name` VARCHAR(100) NOT NULL,
  `description`   TEXT         NULL,
  `created_at`    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

  PRIMARY KEY (`category_id`),
  UNIQUE KEY `uq_category_name` (`category_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
--  TABLE 2: users
--  Stores all accounts: students, admins, and organizers.
--
--  role:
--    student   → self-registered; can browse and join events
--    admin     → full system access via the admin portal
--    organizer → manages own events via the organizer portal
--
--  is_active       : 1 = enabled, 0 = disabled by admin
--  failed_attempts : consecutive login failure counter
--  locked_until    : lockout expiry datetime (NULL = not locked)
--  password        : bcrypt hash at cost 12 — never plaintext
-- ============================================================
CREATE TABLE IF NOT EXISTS `users` (
  `user_id`         INT          NOT NULL AUTO_INCREMENT,
  `full_name`       VARCHAR(150) NOT NULL,
  `student_id`      VARCHAR(50)  NOT NULL,
  `email`           VARCHAR(150) NOT NULL,
  `password`        VARCHAR(255) NOT NULL,
  `role`            ENUM('student','admin','organizer') NOT NULL DEFAULT 'student',
  `is_active`       TINYINT(1)   NOT NULL DEFAULT 1,
  `failed_attempts` INT          NOT NULL DEFAULT 0,
  `locked_until`    DATETIME     NULL DEFAULT NULL,
  `created_at`      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uq_email`      (`email`),
  UNIQUE KEY `uq_student_id` (`student_id`),
  INDEX `idx_role`           (`role`),
  INDEX `idx_is_active`      (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
--  TABLE 3: events
--
--  status:
--    active    → visible to students, open for registration
--    inactive  → hidden from students (draft / paused)
--    cancelled → cancelled; registrations frozen
--
--  created_by → user_id of the admin or organizer who created
--               the event. SET NULL if that account is deleted
--               so the event record is preserved.
-- ============================================================
CREATE TABLE IF NOT EXISTS `events` (
  `event_id`    INT          NOT NULL AUTO_INCREMENT,
  `category_id` INT          NULL DEFAULT NULL,
  `title`       VARCHAR(200) NOT NULL,
  `description` TEXT         NULL,
  `date_time`   DATETIME     NOT NULL,
  `venue`       VARCHAR(200) NOT NULL,
  `max_slots`   INT          NOT NULL DEFAULT 50,
  `status`      ENUM('active','inactive','cancelled') NOT NULL DEFAULT 'active',
  `created_by`  INT          NULL DEFAULT NULL
                COMMENT 'user_id of admin/organizer who created this event',
  `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

  PRIMARY KEY (`event_id`),
  INDEX `idx_event_status`     (`status`),
  INDEX `idx_event_datetime`   (`date_time`),
  INDEX `idx_event_status_dt`  (`status`, `date_time`),
  INDEX `idx_event_created_by` (`created_by`),

  CONSTRAINT `fk_events_category`
    FOREIGN KEY (`category_id`)
    REFERENCES `event_categories` (`category_id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE,

  CONSTRAINT `fk_events_created_by`
    FOREIGN KEY (`created_by`)
    REFERENCES `users` (`user_id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
--  TABLE 4: registrations
--  Bridge table linking students ↔ events (M:N relationship).
--
--  status:
--    confirmed → approved / active slot
--    pending   → awaiting organizer confirmation
--    cancelled → cancelled by student or admin/organizer
--
--  UNIQUE KEY (user_id, event_id) prevents double-booking
--  at the database level, regardless of application logic.
-- ============================================================
CREATE TABLE IF NOT EXISTS `registrations` (
  `registration_id` INT       NOT NULL AUTO_INCREMENT,
  `user_id`         INT       NOT NULL,
  `event_id`        INT       NOT NULL,
  `status`          ENUM('confirmed','pending','cancelled') NOT NULL DEFAULT 'confirmed',
  `registered_at`   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

  PRIMARY KEY (`registration_id`),
  UNIQUE KEY `uq_user_event`        (`user_id`, `event_id`),
  INDEX `idx_reg_status`            (`status`),
  INDEX `idx_reg_event`             (`event_id`),
  INDEX `idx_reg_event_status`      (`event_id`, `status`),
  INDEX `idx_reg_registered_at`     (`registered_at`),

  CONSTRAINT `fk_reg_user`
    FOREIGN KEY (`user_id`)
    REFERENCES `users` (`user_id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE,

  CONSTRAINT `fk_reg_event`
    FOREIGN KEY (`event_id`)
    REFERENCES `events` (`event_id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
--  TABLE 5: admin_logs
--  Permanent audit trail for all admin and organizer actions.
--  Rows survive account deletion (admin_id SET NULL on delete).
-- ============================================================
CREATE TABLE IF NOT EXISTS `admin_logs` (
  `log_id`       INT          NOT NULL AUTO_INCREMENT,
  `admin_id`     INT          NULL DEFAULT NULL,
  `action`       VARCHAR(100) NOT NULL,
  `target_table` VARCHAR(100) NULL DEFAULT NULL,
  `target_id`    INT          NULL DEFAULT NULL,
  `details`      TEXT         NULL,
  `logged_at`    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

  PRIMARY KEY (`log_id`),
  INDEX `idx_log_admin`  (`admin_id`),
  INDEX `idx_log_action` (`action`),
  INDEX `idx_log_logged` (`logged_at`),

  CONSTRAINT `fk_log_admin`
    FOREIGN KEY (`admin_id`)
    REFERENCES `users` (`user_id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
--  TABLE 6: login_attempts
--  Records every login attempt for rate-limiting and lockout.
--
--  Account lockout schedule (consecutive failures per email):
--    3 → 1 min  |  4 → 5 min  |  5 → 15 min
--    6 → 30 min |  7+ → 1 hour
--
--  IP block: ≥ 20 failures within any 15-minute window
-- ============================================================
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `attempt_id`    INT          NOT NULL AUTO_INCREMENT,
  `email`         VARCHAR(150) NOT NULL,
  `ip_address`    VARCHAR(45)  NOT NULL,
  `is_successful` TINYINT(1)   NOT NULL DEFAULT 0,
  `attempted_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

  PRIMARY KEY (`attempt_id`),
  INDEX `idx_la_email`     (`email`),
  INDEX `idx_la_ip`        (`ip_address`),
  INDEX `idx_la_attempted` (`attempted_at`),
  INDEX `idx_la_ip_time`   (`ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
--  TABLE 7: password_resets
--  One-time secure tokens for the Forgot Password flow.
--
--  Lifecycle:
--    1. forgot-password.php  → INSERT (used = 0)
--    2. reset-password.php   → validate token + expiry check
--    3. On success           → UPDATE used = 1
--    4. New request by same email → old unused tokens invalidated
--
--  Rate limits: max 3 requests per email per hour
--               max 10 requests per IP per hour (via fp_attempts)
-- ============================================================
CREATE TABLE IF NOT EXISTS `password_resets` (
  `reset_id`   INT          NOT NULL AUTO_INCREMENT,
  `email`      VARCHAR(150) NOT NULL,
  `token`      VARCHAR(64)  NOT NULL,
  `expires_at` DATETIME     NOT NULL,
  `used`       TINYINT(1)   NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

  PRIMARY KEY (`reset_id`),
  UNIQUE KEY `uq_token`        (`token`),
  INDEX `idx_pr_email`         (`email`),
  INDEX `idx_pr_email_created` (`email`, `created_at`),
  INDEX `idx_pr_expires`       (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
--  TABLE 8: fp_attempts
--  Tracks forgot-password submissions by IP address.
--  Separate from login_attempts so the rate limits are
--  independent (a password-reset flood doesn't trigger
--  a login lockout and vice versa).
--
--  Rate limit: max 10 requests per IP per hour
-- ============================================================
CREATE TABLE IF NOT EXISTS `fp_attempts` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ip_address`   VARCHAR(45)  NOT NULL,
  `attempted_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,

  PRIMARY KEY (`id`),
  INDEX `idx_fp_ip_time` (`ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
--  TABLE 9: event_reminders
--  Stores daily reminder jobs for upcoming events.
--
--  Each row represents one reminder date for one recipient.
--  The current implementation uses creator reminders only, but
--  the schema leaves room to expand to registrants later.
-- ============================================================
CREATE TABLE IF NOT EXISTS `event_reminders` (
  `reminder_id`        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `event_id`           INT          NOT NULL,
  `recipient_user_id`   INT          NOT NULL,
  `recipient_kind`     ENUM('creator','registrant') NOT NULL DEFAULT 'creator',
  `reminder_date`      DATE         NOT NULL,
  `email_status`       ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
  `email_sent_at`      DATETIME     NULL DEFAULT NULL,
  `email_error`        TEXT         NULL DEFAULT NULL,
  `created_at`         TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`         TIMESTAMP    NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  PRIMARY KEY (`reminder_id`),
  UNIQUE KEY `uq_event_reminder` (`event_id`, `recipient_user_id`, `recipient_kind`, `reminder_date`),
  INDEX `idx_er_recipient`      (`recipient_user_id`, `reminder_date`),
  INDEX `idx_er_status`         (`email_status`),
  INDEX `idx_er_event`          (`event_id`),

  CONSTRAINT `fk_er_event`
    FOREIGN KEY (`event_id`)
    REFERENCES `events` (`event_id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE,

  CONSTRAINT `fk_er_recipient`
    FOREIGN KEY (`recipient_user_id`)
    REFERENCES `users` (`user_id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
--  TABLE 10: organizer_invites
--  Single-use invite tokens for organizer self-registration.
--  Generated by an admin via Admin Panel → Invite Organizer.
--  The token is shared privately; the link expires in 48 hours.
--
--  Lifecycle:
--    1. Admin generates link → INSERT (used = 0)
--    2. Organizer opens link → token + expiry validated
--    3. On successful signup → UPDATE used = 1, used_by = new user_id
--    4. Admin can revoke    → UPDATE used = 1 manually
--
--  ON DELETE CASCADE on created_by: if the admin account that
--  generated the invite is deleted, unused invites are also
--  removed (they can no longer be managed).
-- ============================================================
CREATE TABLE IF NOT EXISTS `organizer_invites` (
  `invite_id`  INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `token`      VARCHAR(64)   NOT NULL,
  `email`      VARCHAR(150)  NULL DEFAULT NULL
               COMMENT 'Optional pre-filled email set by admin',
  `created_by` INT           NOT NULL
               COMMENT 'user_id of admin who generated this invite',
  `used`       TINYINT(1)    NOT NULL DEFAULT 0,
  `used_by`    INT           NULL DEFAULT NULL
               COMMENT 'user_id of the organizer who claimed this invite',
  `expires_at` DATETIME      NOT NULL,
  `created_at` TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,

  PRIMARY KEY (`invite_id`),
  UNIQUE KEY `uq_invite_token` (`token`),
  INDEX `idx_invite_used`      (`used`),
  INDEX `idx_invite_expires`   (`expires_at`),

  CONSTRAINT `fk_invite_creator`
    FOREIGN KEY (`created_by`)
    REFERENCES `users` (`user_id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
--  VIEWS
--  Convenience views for phpMyAdmin browsing and reporting.
--
--  NOTE: InfinityFree free tier may block CREATE VIEW with a
--  privilege error. This is safe to skip — the application
--  does not depend on any view. They are optional helpers.
-- ============================================================

-- View 1: Full registration detail (student + event + category)
CREATE OR REPLACE VIEW `view_registrations_detail` AS
  SELECT
    r.registration_id,
    u.user_id,
    u.full_name        AS student_name,
    u.student_id,
    u.email,
    u.is_active        AS student_active,
    e.event_id,
    e.title            AS event_title,
    e.status           AS event_status,
    e.date_time        AS event_date,
    e.venue,
    e.created_by       AS event_owner,
    ec.category_name,
    r.status           AS reg_status,
    r.registered_at
  FROM registrations r
  JOIN  users             u  ON r.user_id    = u.user_id
  JOIN  events            e  ON r.event_id   = e.event_id
  LEFT JOIN event_categories ec ON e.category_id = ec.category_id;


-- View 2: Live slot capacity per event
CREATE OR REPLACE VIEW `view_event_slots` AS
  SELECT
    e.event_id,
    e.title,
    e.status,
    e.date_time,
    e.venue,
    e.max_slots,
    e.created_by,
    COUNT(r.registration_id)                 AS registered_count,
    (e.max_slots - COUNT(r.registration_id)) AS remaining_slots
  FROM events e
  LEFT JOIN registrations r
    ON  e.event_id = r.event_id
    AND r.status  != 'cancelled'
  GROUP BY
    e.event_id, e.title, e.status, e.date_time,
    e.venue, e.max_slots, e.created_by;


-- View 3: Per-user registration summary
CREATE OR REPLACE VIEW `view_user_summary` AS
  SELECT
    u.user_id,
    u.full_name,
    u.student_id,
    u.email,
    u.role,
    u.is_active,
    u.created_at,
    COUNT(r.registration_id)                              AS total_regs,
    SUM(r.status = 'confirmed')                           AS confirmed_regs,
    SUM(r.status = 'pending')                             AS pending_regs,
    SUM(r.status != 'cancelled' AND e.date_time >= NOW()) AS upcoming_regs
  FROM users u
  LEFT JOIN registrations r ON r.user_id  = u.user_id
  LEFT JOIN events        e ON e.event_id = r.event_id
  GROUP BY
    u.user_id, u.full_name, u.student_id,
    u.email, u.role, u.is_active, u.created_at;


-- ============================================================
--  CLEANUP EVENT (production)
--  Purges stale rate-limit rows daily at 03:00 server time.
--  Prevents table bloat over months of operation.
--
--  Requires MySQL event scheduler:
--    SET GLOBAL event_scheduler = ON;
--
--  If your host doesn't support the event scheduler, use
--  a cron job instead (see db/README.md for the cron command).
-- ============================================================
DROP EVENT IF EXISTS `evt_cleanup_stale_records`;

CREATE EVENT `evt_cleanup_stale_records`
  ON SCHEDULE EVERY 1 DAY
  STARTS (TIMESTAMP(CURRENT_DATE) + INTERVAL 3 HOUR)
  ON COMPLETION PRESERVE
  ENABLE
  COMMENT 'Purge login_attempts > 30 days and fp_attempts > 7 days'
DO
  BEGIN
    DELETE FROM `login_attempts`
    WHERE `attempted_at` < DATE_SUB(NOW(), INTERVAL 30 DAY);

    DELETE FROM `fp_attempts`
    WHERE `attempted_at` < DATE_SUB(NOW(), INTERVAL 7 DAY);
  END;


SET foreign_key_checks = 1;

-- ============================================================
--  DONE.  Next steps:
--    Local dev  → import db/002_seed_local.sql
--    Production → configure config.php and create first admin
--    Upgrade    → run db/003_migrate.sql instead of this file
-- ============================================================
