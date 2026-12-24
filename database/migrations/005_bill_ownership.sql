-- 005: invoice ownership and billing history protection.
-- billed_resident_id / billed_user_id are set by the server when a bill is issued. Existing rows keep NULL:
-- nobody is assigned to an old bill, so no resident sees it until it is verified by hand.
-- The RESTRICT keys stop a delete (also a cascade from a building) that would orphan a bill or free an owner
-- id for reuse. They fail if a bill already points to a missing apartment: nothing is repaired or deleted.
-- No existing value is modified. Run through scripts/migrate-db.ps1. Rollback: see README.md.
SET NAMES utf8mb4;

ALTER TABLE bills
  ADD COLUMN IF NOT EXISTS billed_resident_id int(11) DEFAULT NULL AFTER calculation_snapshot,
  ADD COLUMN IF NOT EXISTS billed_user_id int(11) DEFAULT NULL AFTER billed_resident_id,
  ADD KEY IF NOT EXISTS billed_resident_id (billed_resident_id),
  ADD KEY IF NOT EXISTS billed_user_id (billed_user_id);

ALTER TABLE bills
  ADD CONSTRAINT fk_bill_apartment FOREIGN KEY IF NOT EXISTS (room_id) REFERENCES apartments (id),
  ADD CONSTRAINT fk_bill_resident FOREIGN KEY IF NOT EXISTS (billed_resident_id) REFERENCES residents (id),
  ADD CONSTRAINT fk_bill_user FOREIGN KEY IF NOT EXISTS (billed_user_id) REFERENCES users (id);

INSERT IGNORE INTO schema_migrations (version) VALUES ('005_bill_ownership');
