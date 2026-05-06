-- ============================================================
--  db/007_security_upgrade.sql
--  ERMS Security Upgrade — 2FA, Device History, Breach Check
--
--  WHAT THIS ADDS:
--    1. users table: totp_secret, totp_enabled, totp_required
--    2. user_backup_codes: single-use 2FA recovery codes
--    3. user_login_history: device/IP log per user
--    4. security_alerts: tokens for "secure my account" emails
--    5. totp_pending: temp storage during 2FA enrollment
--
--  HOW TO RUN:
--    phpMyAdmin: open your DB → Import tab → choose this file → Go
--    CLI:        mysql -u user -p dbname < 007_security_upgrade.sql
--
--  SAFE TO RE-RUN: all statements use IF NOT EXISTS / IF NOT
--    EXISTS checks — running twice will NOT break anything.
--
--  ROLLBACK: see commented DROP statements at the bottom.
-- ============================================================

SET NAMES utf8mb4;
SET foreign_key_checks = 0;

-- ── Step 1: Add 2FA columns to users table ───────────────────
ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `totp_secret`   VARCHAR(64)  NULL    DEFAULT NULL
    COMMENT 'base32 TOTP secret; NULL = 2FA not enrolled',
  ADD COLUMN IF NOT EXISTS `totp_enabled`  TINYINT(1)   NOT NULL DEFAULT 0
    COMMENT '1 = 2FA is active and enforced at login',
  ADD COLUMN IF NOT EXISTS `totp_required` TINYINT(1)   NOT NULL DEFAULT 0
    COMMENT '1 = this account MUST use 2FA (admins/organizers)';

-- ── Step 1b: Add sessions_invalidated_at to users ─────────────
-- Used by security-alert.php to instantly invalidate all active
-- sessions when a user triggers "Secure My Account" from a
-- suspicious-login email.
ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `sessions_invalidated_at` DATETIME NULL DEFAULT NULL
  COMMENT 'Set by Secure-My-Account flow — sessions older than this are rejected';

-- ── Step 2: user_backup_codes ────────────────────────────────
-- Single-use recovery codes for when the user loses their phone.
-- Each code is stored as a bcrypt hash (cost 10) — never plain text.
CREATE TABLE IF NOT EXISTS `user_backup_codes` (
  `backup_code_id` INT          NOT NULL AUTO_INCREMENT,
  `user_id`        INT          NOT NULL,
  `code_hash`      VARCHAR(255) NOT NULL  COMMENT 'bcrypt hash of the backup code',
  `used`           TINYINT(1)   NOT NULL DEFAULT 0,
  `used_at`        DATETIME     NULL     DEFAULT NULL,
  `created_at`     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

  PRIMARY KEY (`backup_code_id`),
  INDEX `idx_bkp_user`     (`user_id`),
  INDEX `idx_bkp_user_used` (`user_id`, `used`),

  CONSTRAINT `fk_bkp_user`
    FOREIGN KEY (`user_id`)
    REFERENCES `users` (`user_id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ── Step 3: totp_pending ─────────────────────────────────────
-- Temporary storage for in-progress 2FA enrollment.
-- The secret is stored here until the user successfully
-- verifies their first code — then moved to users.totp_secret.
-- Rows older than 30 minutes are stale and safe to delete.
CREATE TABLE IF NOT EXISTS `totp_pending` (
  `pending_id`   INT          NOT NULL AUTO_INCREMENT,
  `user_id`      INT          NOT NULL,
  `secret`       VARCHAR(64)  NOT NULL,
  `created_at`   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

  PRIMARY KEY (`pending_id`),
  UNIQUE KEY  `uq_pending_user` (`user_id`),

  CONSTRAINT `fk_pending_user`
    FOREIGN KEY (`user_id`)
    REFERENCES `users` (`user_id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ── Step 4: user_login_history ───────────────────────────────
-- Logs every successful login for the device history panel.
-- Kept to the last 20 rows per user (pruned by PHP).
CREATE TABLE IF NOT EXISTS `user_login_history` (
  `login_id`     INT          NOT NULL AUTO_INCREMENT,
  `user_id`      INT          NOT NULL,
  `ip_address`   VARCHAR(45)  NOT NULL,
  `browser`      VARCHAR(100) NOT NULL DEFAULT '',
  `os`           VARCHAR(100) NOT NULL DEFAULT '',
  `user_agent`   VARCHAR(500) NOT NULL DEFAULT '',
  `is_new_ip`    TINYINT(1)   NOT NULL DEFAULT 0
                 COMMENT '1 = first time this IP was seen for this user',
  `logged_at`    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

  PRIMARY KEY (`login_id`),
  INDEX `idx_lh_user`      (`user_id`),
  INDEX `idx_lh_user_time` (`user_id`, `logged_at`),

  CONSTRAINT `fk_lh_user`
    FOREIGN KEY (`user_id`)
    REFERENCES `users` (`user_id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ── Step 5: security_alerts ──────────────────────────────────
-- Tokens for the "Secure My Account" flow triggered by
-- suspicious login emails. Single-use, expire in 48 hours.
CREATE TABLE IF NOT EXISTS `security_alerts` (
  `alert_id`    INT          NOT NULL AUTO_INCREMENT,
  `user_id`     INT          NOT NULL,
  `token`       VARCHAR(64)  NOT NULL,
  `alert_type`  VARCHAR(50)  NOT NULL DEFAULT 'new_ip',
  `used`        TINYINT(1)   NOT NULL DEFAULT 0,
  `expires_at`  DATETIME     NOT NULL,
  `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

  PRIMARY KEY (`alert_id`),
  UNIQUE KEY  `uq_sa_token`   (`token`),
  INDEX       `idx_sa_user`   (`user_id`),
  INDEX       `idx_sa_expires`(`expires_at`),

  CONSTRAINT `fk_sa_user`
    FOREIGN KEY (`user_id`)
    REFERENCES `users` (`user_id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ── Step 6: cleanup event update ─────────────────────────────
-- Add expired security_alerts and totp_pending cleanup to the
-- existing daily cleanup event (created in 001_schema.sql).
DROP EVENT IF EXISTS `evt_cleanup_stale_records`;

CREATE EVENT `evt_cleanup_stale_records`
  ON SCHEDULE EVERY 1 DAY
  STARTS (TIMESTAMP(CURRENT_DATE) + INTERVAL 3 HOUR)
  ON COMPLETION PRESERVE
  ENABLE
  COMMENT 'Purge stale login rate-limit rows, expired 2FA pending enrollments, and used security alerts'
DO
  BEGIN
    DELETE FROM `login_attempts`
    WHERE `attempted_at` < DATE_SUB(NOW(), INTERVAL 30 DAY);

    DELETE FROM `fp_attempts`
    WHERE `attempted_at` < DATE_SUB(NOW(), INTERVAL 7 DAY);

    DELETE FROM `totp_pending`
    WHERE `created_at` < DATE_SUB(NOW(), INTERVAL 30 MINUTE);

    DELETE FROM `security_alerts`
    WHERE `expires_at` < NOW();
  END;


SET foreign_key_checks = 1;

-- ============================================================
--  ROLLBACK (if needed — run manually):
--
--  DROP TABLE IF EXISTS security_alerts;
--  DROP TABLE IF EXISTS user_login_history;
--  DROP TABLE IF EXISTS totp_pending;
--  DROP TABLE IF EXISTS user_backup_codes;
--  ALTER TABLE users
--    DROP COLUMN IF EXISTS totp_secret,
--    DROP COLUMN IF EXISTS totp_enabled,
--    DROP COLUMN IF EXISTS totp_required;
-- ============================================================
