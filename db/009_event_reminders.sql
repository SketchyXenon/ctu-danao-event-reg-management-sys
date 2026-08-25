-- ============================================================
--  ERMS - Event Registration Management System
--  009_event_reminders.sql - Reminder log table
--
--  Adds the event_reminders table used by the daily reminder
--  dispatcher. Safe to re-run.
-- ============================================================

SET NAMES utf8mb4;
SET foreign_key_checks = 0;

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

SELECT
  (SELECT COUNT(*) FROM information_schema.TABLES
   WHERE TABLE_SCHEMA = DATABASE()
   AND   TABLE_NAME   = 'event_reminders') AS event_reminders_exists;

SET foreign_key_checks = 1;

-- ============================================================
--  DONE. Import this file to enable reminder logging.
-- ============================================================
