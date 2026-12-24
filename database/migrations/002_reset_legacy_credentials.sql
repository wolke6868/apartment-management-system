-- 002: no legacy (salted MD5) credential is trusted any more, admin accounts included.
-- Their owners need a new temporary password (admin: scripts/reset-password.php on the server).
-- No hash is modified. Run through scripts/migrate-db.ps1.
SET NAMES utf8mb4;

UPDATE users SET reset_required = 1, auth_version = auth_version + 1
WHERE reset_required = 0 AND password REGEXP '^[0-9a-f]{32}$';

INSERT IGNORE INTO schema_migrations (version) VALUES ('002_reset_legacy_credentials');
