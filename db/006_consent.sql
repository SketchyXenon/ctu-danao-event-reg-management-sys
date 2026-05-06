-- ============================================================
--  ERMS — 006_consent.sql — Terms & Privacy Consent Migration
--
--  Adds two columns to the users table:
--
--  terms_agreed_at  DATETIME  — when the user agreed (UTC+8)
--  terms_version    VARCHAR   — which version they agreed to
--
--  Enforcement logic (consent_helper.php):
--    - Registration blocked unless checkbox is ticked
--    - On every protected page load, stored version is compared
--      to the current TERMS_VERSION constant
--    - If versions differ → user is redirected to re-agree page
--      before they can access any other page
--
--  Safe to re-run — fully idempotent.
-- ============================================================

SET NAMES utf8mb4;
SET foreign_key_checks = 0;

-- Add terms_agreed_at
SET @col1 = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
  AND   TABLE_NAME   = 'users'
  AND   COLUMN_NAME  = 'terms_agreed_at'
);
SET @sql = IF(@col1 = 0,
  'ALTER TABLE `users` ADD COLUMN `terms_agreed_at` DATETIME NULL DEFAULT NULL AFTER `created_at`',
  'SELECT 1'
);
PREPARE _m FROM @sql; EXECUTE _m; DEALLOCATE PREPARE _m;

-- Add terms_version
SET @col2 = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
  AND   TABLE_NAME   = 'users'
  AND   COLUMN_NAME  = 'terms_version'
);
SET @sql = IF(@col2 = 0,
  "ALTER TABLE `users` ADD COLUMN `terms_version` VARCHAR(10) NULL DEFAULT NULL AFTER `terms_agreed_at`",
  'SELECT 1'
);
PREPARE _m FROM @sql; EXECUTE _m; DEALLOCATE PREPARE _m;

-- Index for fast version-check lookups on login
SET @idx = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
  AND   TABLE_NAME   = 'users'
  AND   INDEX_NAME   = 'idx_terms_version'
);
SET @sql = IF(@idx = 0,
  'ALTER TABLE `users` ADD INDEX `idx_terms_version` (`terms_version`)',
  'SELECT 1'
);
PREPARE _m FROM @sql; EXECUTE _m; DEALLOCATE PREPARE _m;

-- Verification
SELECT
  (SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
   AND COLUMN_NAME = 'terms_agreed_at')  AS terms_agreed_at_exists,
  (SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
   AND COLUMN_NAME = 'terms_version')    AS terms_version_exists;

SET foreign_key_checks = 1;
-- ============================================================
--  DONE. Deploy consent_helper.php next.
-- ============================================================
