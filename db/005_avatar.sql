-- ============================================================
--  ERMS — Event Registration Management System
--  005_avatar.sql — Custom Avatar Migration
--
--  Adds avatar_data column to users table.
--
--  Storage values:
--    NULL              → use DiceBear default (seed = user_id)
--    'data:image/...'  → base64 photo uploaded by user
--    'https://api.dicebear.com/...' → DiceBear picker selection
--
--  Safe to re-run — idempotent.
-- ============================================================

SET NAMES utf8mb4;
SET foreign_key_checks = 0;

-- Add avatar_data column if it doesn't exist
SET @has_avatar = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
  AND   TABLE_NAME   = 'users'
  AND   COLUMN_NAME  = 'avatar_data'
);
SET @sql = IF(@has_avatar = 0,
  'ALTER TABLE `users` ADD COLUMN `avatar_data` MEDIUMTEXT NULL DEFAULT NULL AFTER `created_at`',
  'SELECT 1'
);
PREPARE _m FROM @sql; EXECUTE _m; DEALLOCATE PREPARE _m;

-- Verification
SELECT
  (SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE()
   AND   TABLE_NAME   = 'users'
   AND   COLUMN_NAME  = 'avatar_data') AS avatar_data_exists;

SET foreign_key_checks = 1;

-- ============================================================
--  DONE. Deploy avatar_helper.php and avatar_save.php next.
-- ============================================================
