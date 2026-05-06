-- ============================================================
--  ERMS — 008_passkeys.sql
--  Passkey / WebAuthn credential storage migration
--
--  Run this after 007_security_upgrade.sql (or the current
--  latest migration) when you are ready to enable passkeys.
--
--  Safe to re-run: the table is created only if it does not
--  already exist.
-- ============================================================

SET NAMES utf8mb4;
SET foreign_key_checks = 0;

CREATE TABLE IF NOT EXISTS `passkey_credentials` (
  `passkey_id`            INT           NOT NULL AUTO_INCREMENT,
  `user_id`               INT           NOT NULL,
  `user_handle`           VARBINARY(64) NOT NULL,
  `credential_id`         VARBINARY(255) NOT NULL,
  `label`                 VARCHAR(150)  NULL DEFAULT NULL,
  `credential_public_key` MEDIUMTEXT    NOT NULL,
  `attestation_format`    VARCHAR(32)   NULL DEFAULT NULL,
  `aaguid`                VARCHAR(64)   NULL DEFAULT NULL,
  `sign_count`            INT           NOT NULL DEFAULT 0,
  `is_discoverable`       TINYINT(1)    NOT NULL DEFAULT 1,
  `is_active`             TINYINT(1)    NOT NULL DEFAULT 1,
  `last_used_at`          DATETIME      NULL DEFAULT NULL,
  `created_at`            TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`            TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  PRIMARY KEY (`passkey_id`),
  UNIQUE KEY `uq_passkey_credential_id` (`credential_id`),
  INDEX `idx_passkey_user` (`user_id`),
  INDEX `idx_passkey_user_handle` (`user_handle`),
  INDEX `idx_passkey_active` (`is_active`),

  CONSTRAINT `fk_passkey_user`
    FOREIGN KEY (`user_id`)
    REFERENCES `users` (`user_id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET foreign_key_checks = 1;

-- ============================================================
--  Verification
-- ============================================================
SELECT COUNT(*) AS passkey_credentials_exists
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'passkey_credentials';
