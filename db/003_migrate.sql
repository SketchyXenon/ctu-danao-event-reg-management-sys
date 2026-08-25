-- ============================================================
--  ERMS — Event Registration Management System
--  003_migrate.sql — Idempotent Full Migration
--
--  PURPOSE
--  ───────
--  Run this on any EXISTING ERMS database to bring it up to the
--  current schema without losing data. Every statement checks
--  whether the change is already applied before running it,
--  so it is safe to re-run multiple times.
--
--  Use this file when:
--    • Upgrading a live production database
--    • Pulling new changes from Git onto an existing local DB
--    • Recovering from a partial migration
--
--  Do NOT use this file for a brand-new install.
--  For fresh installs, use 001_schema.sql instead.
--
--  HOW TO RUN (phpMyAdmin)
--  ───────────────────────
--    1. Log in to your hosting control panel
--    2. Open phpMyAdmin → click your database name
--    3. Click the SQL tab
--    4. Paste this entire file → click Go
--    5. Confirm all rows show "0 rows affected" or a success message
--
--  HOW TO RUN (CLI)
--  ────────────────
--    mysql -u USER -p DBNAME < 003_migrate.sql
--
--  COMPATIBILITY
--  ─────────────
--  MySQL 5.6+ / MariaDB 10.3+
--  Uses PREPARE/EXECUTE workaround for ALTER TABLE IF NOT EXISTS
--  which is not supported on MySQL 5.x.
-- ============================================================

SET NAMES utf8mb4;
SET foreign_key_checks = 0;


-- ============================================================
--  MIGRATION 1 — users.role: add 'organizer' value
--
--  Old schema had ENUM('student','admin') only.
--  MySQL silently stored '' when 'organizer' was inserted,
--  causing organizer accounts to lose their role on login.
-- ============================================================
ALTER TABLE `users`
  MODIFY COLUMN `role`
    ENUM('student', 'admin', 'organizer') NOT NULL DEFAULT 'student';


-- ============================================================
--  MIGRATION 2 — Fix organizer accounts with role = ''
--
--  Accounts created via organizer/register.php while the ENUM
--  was missing 'organizer' were stored with role = ''.
--  Identify them by their ORG- prefixed student_id.
-- ============================================================
UPDATE `users`
SET    `role` = 'organizer'
WHERE  `role` = ''
AND    `student_id` LIKE 'ORG-%';


-- ============================================================
--  MIGRATION 3 — users: add security columns (v1 → v2)
--
--  is_active, failed_attempts, locked_until were added in v2.
--  Very old databases may be missing these.
-- ============================================================
SET @has_is_active = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
  AND   TABLE_NAME   = 'users'
  AND   COLUMN_NAME  = 'is_active'
);
SET @sql = IF(@has_is_active = 0,
  'ALTER TABLE `users` ADD COLUMN `is_active` TINYINT(1) NOT NULL DEFAULT 1 AFTER `role`',
  'SELECT 1'
);
PREPARE _m FROM @sql; EXECUTE _m; DEALLOCATE PREPARE _m;

SET @has_fa = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
  AND   TABLE_NAME   = 'users'
  AND   COLUMN_NAME  = 'failed_attempts'
);
SET @sql = IF(@has_fa = 0,
  'ALTER TABLE `users` ADD COLUMN `failed_attempts` INT NOT NULL DEFAULT 0 AFTER `is_active`',
  'SELECT 1'
);
PREPARE _m FROM @sql; EXECUTE _m; DEALLOCATE PREPARE _m;

SET @has_lu = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
  AND   TABLE_NAME   = 'users'
  AND   COLUMN_NAME  = 'locked_until'
);
SET @sql = IF(@has_lu = 0,
  'ALTER TABLE `users` ADD COLUMN `locked_until` DATETIME NULL DEFAULT NULL AFTER `failed_attempts`',
  'SELECT 1'
);
PREPARE _m FROM @sql; EXECUTE _m; DEALLOCATE PREPARE _m;


-- ============================================================
--  MIGRATION 4 — events.status column (v2 → v3)
-- ============================================================
SET @has_status = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
  AND   TABLE_NAME   = 'events'
  AND   COLUMN_NAME  = 'status'
);
SET @sql = IF(@has_status = 0,
  "ALTER TABLE `events` ADD COLUMN `status` ENUM('active','inactive','cancelled') NOT NULL DEFAULT 'active' AFTER `max_slots`",
  'SELECT 1'
);
PREPARE _m FROM @sql; EXECUTE _m; DEALLOCATE PREPARE _m;


-- ============================================================
--  MIGRATION 5 — event_categories table (v2 → v3)
-- ============================================================
CREATE TABLE IF NOT EXISTS `event_categories` (
  `category_id`   INT          NOT NULL AUTO_INCREMENT,
  `category_name` VARCHAR(100) NOT NULL,
  `description`   TEXT         NULL,
  `created_at`    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`category_id`),
  UNIQUE KEY `uq_category_name` (`category_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add description column if missing (added in a later patch)
SET @has_desc = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
  AND   TABLE_NAME   = 'event_categories'
  AND   COLUMN_NAME  = 'description'
);
SET @sql = IF(@has_desc = 0,
  'ALTER TABLE `event_categories` ADD COLUMN `description` TEXT NULL AFTER `category_name`',
  'SELECT 1'
);
PREPARE _m FROM @sql; EXECUTE _m; DEALLOCATE PREPARE _m;


-- ============================================================
--  MIGRATION 6 — events.created_by column + FK (v3 → v4)
--
--  MySQL 5.6/5.7 does not support ALTER TABLE … IF NOT EXISTS.
--  Each ALTER runs as a separate PREPARE to stay MySQL 5.6 safe.
-- ============================================================

-- 6a: Add the column
SET @has_cb = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
  AND   TABLE_NAME   = 'events'
  AND   COLUMN_NAME  = 'created_by'
);
SET @sql = IF(@has_cb = 0,
  "ALTER TABLE `events` ADD COLUMN `created_by` INT NULL DEFAULT NULL COMMENT 'user_id of admin/organizer who created this event' AFTER `status`",
  'SELECT 1'
);
PREPARE _m FROM @sql; EXECUTE _m; DEALLOCATE PREPARE _m;

-- 6b: Add the index
SET @has_idx = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
  AND   TABLE_NAME   = 'events'
  AND   INDEX_NAME   = 'idx_event_created_by'
);
SET @sql = IF(@has_idx = 0,
  'ALTER TABLE `events` ADD INDEX `idx_event_created_by` (`created_by`)',
  'SELECT 1'
);
PREPARE _m FROM @sql; EXECUTE _m; DEALLOCATE PREPARE _m;

-- 6c: Add the foreign key
SET @has_fk = (
  SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
  WHERE TABLE_SCHEMA    = DATABASE()
  AND   TABLE_NAME      = 'events'
  AND   CONSTRAINT_NAME = 'fk_events_created_by'
  AND   CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @sql = IF(@has_fk = 0,
  'ALTER TABLE `events` ADD CONSTRAINT `fk_events_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL ON UPDATE CASCADE',
  'SELECT 1'
);
PREPARE _m FROM @sql; EXECUTE _m; DEALLOCATE PREPARE _m;

-- 6d: Add FK for events.category_id (if missing)
SET @has_cat_fk = (
  SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
  WHERE TABLE_SCHEMA    = DATABASE()
  AND   TABLE_NAME      = 'events'
  AND   CONSTRAINT_NAME = 'fk_events_category'
  AND   CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @sql = IF(@has_cat_fk = 0,
  'ALTER TABLE `events` ADD CONSTRAINT `fk_events_category` FOREIGN KEY (`category_id`) REFERENCES `event_categories` (`category_id`) ON DELETE SET NULL ON UPDATE CASCADE',
  'SELECT 1'
);
PREPARE _m FROM @sql; EXECUTE _m; DEALLOCATE PREPARE _m;


-- ============================================================
--  MIGRATION 7 — organizer_invites table (v3 → v4)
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
    FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
--  MIGRATION 8 — Missing secondary tables
--  These may be absent on very old installs.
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

CREATE TABLE IF NOT EXISTS `fp_attempts` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ip_address`   VARCHAR(45)  NOT NULL,
  `attempted_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_fp_ip_time` (`ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
    FOREIGN KEY (`event_id`) REFERENCES `events` (`event_id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_er_recipient`
    FOREIGN KEY (`recipient_user_id`) REFERENCES `users` (`user_id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
    FOREIGN KEY (`admin_id`) REFERENCES `users` (`user_id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
--  VERIFICATION QUERY
--  Run this after the migration to confirm all columns exist.
--  All values should be 1.
-- ============================================================
SELECT
  (SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE()
   AND   TABLE_NAME   = 'events'
   AND   COLUMN_NAME  = 'created_by')    AS events_has_created_by,
  (SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE()
   AND   TABLE_NAME   = 'users'
   AND   COLUMN_NAME  = 'is_active')     AS users_has_is_active,
  (SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE()
   AND   TABLE_NAME   = 'users'
   AND   COLUMN_NAME  = 'locked_until')  AS users_has_locked_until,
  (SELECT COUNT(*) FROM information_schema.TABLES
   WHERE TABLE_SCHEMA = DATABASE()
   AND   TABLE_NAME   = 'organizer_invites') AS organizer_invites_exists,
  (SELECT COUNT(*) FROM information_schema.TABLES
   WHERE TABLE_SCHEMA = DATABASE()
   AND   TABLE_NAME   = 'event_reminders')    AS event_reminders_exists,
  (SELECT COUNT(*) FROM information_schema.TABLES
   WHERE TABLE_SCHEMA = DATABASE()
   AND   TABLE_NAME   = 'event_categories') AS event_categories_exists,
  (SELECT COUNT(*) FROM information_schema.TABLES
   WHERE TABLE_SCHEMA = DATABASE()
   AND   TABLE_NAME   = 'password_resets')  AS password_resets_exists;


SET foreign_key_checks = 1;

-- ============================================================
--  DONE. Migration complete.
--  If all values in the verification query above are 1,
--  your database is up to date.
-- ============================================================
