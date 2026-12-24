-- 004: invoice issuance. A bill is "issued" when the server computed it and stored the result:
-- issued_at and calculation_snapshot (JSON with the amounts, no personal data).
-- Existing rows keep NULL in both columns: they are legacy bills and nothing is invented for them.
-- No existing value is modified. Run through scripts/migrate-db.ps1. Rollback: see README.md.
SET NAMES utf8mb4;

ALTER TABLE bills
  ADD COLUMN IF NOT EXISTS issued_at datetime DEFAULT NULL AFTER total_money,
  ADD COLUMN IF NOT EXISTS calculation_snapshot longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL
    CHECK (json_valid(calculation_snapshot)) AFTER issued_at;

INSERT IGNORE INTO schema_migrations (version) VALUES ('004_bill_issuance');
