# Migrations

`schema.sql` is the current schema (it already includes every migration and records them in
`schema_migrations`). A new installation imports only `schema.sql`; an existing database is upgraded with:

```powershell
.\scripts\migrate-db.ps1
```

| Version | Content |
|---|---|
| `001_authentication` | `users.password` to `varchar(255)`, account state columns, `login_throttle`, `schema_migrations`; marks untrustworthy credentials `reset_required`. |
| `002_reset_legacy_credentials` | Every remaining salted-MD5 credential, admin included, needs a reset; its sessions end. No hash changes. |
| `003_unique_user_email` | `users.email` nullable and UNIQUE; empty becomes NULL. Stops, changing nothing, on duplicate or non-ASCII/blank addresses. |

## Before migrating

Back up the database (`mysqldump`) and check that the backup restores. DDL statements are not transactional.

Feed SQL files to the client through stdin (`mysql db < file`, or `Invoke-TestSqlFile`). With the client's
`source` command an error does not stop the file and the exit code stays 0.

After 002 no legacy admin can log in: run `scripts/reset-password.php` on the server.

If 003 stops on a conflict, decide per account (ids are reported) which address is right, correct it by hand,
and run the migration again. Accounts are never deleted or merged automatically.

## Rollback of 002 and 003

- 002: flags only. Issue new passwords rather than clearing flags; clearing them trusts the old passwords again.
- 003: `ALTER TABLE users DROP INDEX email;` is non-destructive. Leave the column nullable.

## Rollback of 001

- **Never shrink `users.password` back to `varchar(32)`** once a modern hash has been stored: it destroys the hashes.
- Right after migrating, before anyone has logged in or been created: restore the backup.
- Later: keep the new columns (old code ignores them) or restore the backup and accept losing every change made
  since. Restoring or shrinking columns after that point destroys data and needs explicit approval.
- To lift a wrongly set reset flag, issue a new temporary password (`scripts/reset-password.php`); do not edit
  hashes by hand.
