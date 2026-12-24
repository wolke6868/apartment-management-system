-- 003: one account per e-mail address. "No e-mail" is stored as NULL, which UNIQUE allows repeatedly.
-- The column keeps its collation (case-insensitive); addresses must be printable ASCII without blanks,
-- so two addresses compare equal only if they differ in letter case.
-- Nothing is deleted or merged: conflicting data stops the migration before any change.
-- Run through scripts/migrate-db.ps1 (it stops at the first error).
SET NAMES utf8mb4;

DELIMITER //
BEGIN NOT ATOMIC
  IF EXISTS (SELECT 1 FROM users WHERE email <> '' GROUP BY email HAVING COUNT(*) > 1) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Duplicate e-mail addresses: resolve them manually first';
  END IF;
  IF EXISTS (SELECT 1 FROM users WHERE email <> '' AND (LENGTH(email) <> CHAR_LENGTH(email) OR email REGEXP '[[:space:][:cntrl:]]')) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'E-mail with non-ASCII or blank characters: resolve it manually first';
  END IF;
END //
DELIMITER ;

ALTER TABLE users MODIFY email varchar(100) DEFAULT NULL;
UPDATE users SET email = NULL WHERE email = '';
ALTER TABLE users ADD UNIQUE KEY IF NOT EXISTS email (email);

INSERT IGNORE INTO schema_migrations (version) VALUES ('003_unique_user_email');
