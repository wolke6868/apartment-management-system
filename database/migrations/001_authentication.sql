-- 001_authentication: modern password storage, account state, login throttling.
-- Run through scripts/migrate-db.ps1 (verifies the target is the TEST database and takes no action
-- if the version is already recorded). Rollback: see README.md in this folder.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS schema_migrations (
  version varchar(64) NOT NULL PRIMARY KEY,
  applied_at timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE users
  MODIFY password varchar(255) NOT NULL,
  MODIFY salt varchar(50) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS must_change_password tinyint(1) NOT NULL DEFAULT 0 AFTER salt,
  ADD COLUMN IF NOT EXISTS reset_required tinyint(1) NOT NULL DEFAULT 0 AFTER must_change_password,
  ADD COLUMN IF NOT EXISTS temp_password_expires_at datetime DEFAULT NULL AFTER reset_required,
  ADD COLUMN IF NOT EXISTS password_changed_at datetime DEFAULT NULL AFTER temp_password_expires_at,
  ADD COLUMN IF NOT EXISTS auth_version int unsigned NOT NULL DEFAULT 1 AFTER password_changed_at;

CREATE TABLE IF NOT EXISTS login_throttle (
  throttle_key char(64) NOT NULL PRIMARY KEY COMMENT 'sha256 of scope and value',
  failures int unsigned NOT NULL DEFAULT 0,
  last_attempt_at datetime NOT NULL,
  blocked_until datetime DEFAULT NULL,
  KEY last_attempt_at (last_attempt_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Accounts whose stored credential cannot be trusted must be reset. No hash is modified.
--  * anything that is not a complete bcrypt/argon2 hash or a salted MD5 (includes truncated bcrypt);
--  * salted MD5 of manager/resident accounts: the application only ever created those with a shared
--    default password, and a changed password was stored as (truncated) bcrypt.
UPDATE users SET reset_required = 1
WHERE NOT (
        password REGEXP '^\\$2[aby]\\$[0-9]{2}\\$[./A-Za-z0-9]{53}$'
     OR password REGEXP '^\\$argon2(i|id)\\$v=[0-9]+\\$m=[0-9]+,t=[0-9]+,p=[0-9]+\\$[A-Za-z0-9+/]+\\$[A-Za-z0-9+/]{43}$'
     OR (role = 'admin' AND salt <> '' AND password REGEXP '^[0-9a-f]{32}$')
);

INSERT IGNORE INTO schema_migrations (version) VALUES ('001_authentication');
