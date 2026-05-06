-- ============================================================
--  ERMS — Event Registration Management System
--  004_waitlist.sql — Waitlist Feature Migration
--
--  PURPOSE
--  ───────
--  Adds the `waitlists` table so students can queue for full
--  events. When a confirmed registration is cancelled, the
--  first person in the waitlist is automatically promoted to
--  confirmed status and notified by email.
--
--  Safe to re-run — every statement is idempotent.
--
--  HOW TO RUN (phpMyAdmin)
--  ───────────────────────
--    1. Open phpMyAdmin → click your database name
--    2. Click the SQL tab
--    3. Paste this entire file → click Go
--
--  HOW TO RUN (CLI)
--  ────────────────
--    mysql -u USER -p DBNAME < 004_waitlist.sql
-- ============================================================

SET NAMES utf8mb4;
SET foreign_key_checks = 0;


-- ============================================================
--  TABLE: waitlists
--  One row per student per event on the waitlist.
--  `position` is set at insert time and never renumbered —
--  ordering is always by `joined_at ASC` to avoid gaps or
--  race conditions during concurrent cancellations.
-- ============================================================
CREATE TABLE IF NOT EXISTS `waitlists` (
  `waitlist_id` INT       NOT NULL AUTO_INCREMENT,
  `user_id`     INT       NOT NULL,
  `event_id`    INT       NOT NULL,
  `joined_at`   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

  PRIMARY KEY (`waitlist_id`),
  UNIQUE KEY  `uq_waitlist_user_event` (`user_id`, `event_id`),
  INDEX       `idx_wl_event_joined`    (`event_id`, `joined_at`),

  CONSTRAINT `fk_wl_user`
    FOREIGN KEY (`user_id`)
    REFERENCES `users` (`user_id`)
    ON DELETE CASCADE ON UPDATE CASCADE,

  CONSTRAINT `fk_wl_event`
    FOREIGN KEY (`event_id`)
    REFERENCES `events` (`event_id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
--  VERIFICATION QUERY
--  Run after import — value should be 1.
-- ============================================================
SELECT
  (SELECT COUNT(*) FROM information_schema.TABLES
   WHERE TABLE_SCHEMA = DATABASE()
   AND   TABLE_NAME   = 'waitlists') AS waitlists_exists;


SET foreign_key_checks = 1;

-- ============================================================
--  DONE. Next step: deploy waitlist_helper.php
-- ============================================================
