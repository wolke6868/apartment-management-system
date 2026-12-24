# Migrations

`schema.sql` is the current schema (it already includes every migration and records them in
`schema_migrations`). A new installation imports only `schema.sql`; an existing database is upgraded with:

```powershell
.\scripts\migrate-db.ps1
```

| Version | Content |
|---|---|
| `001_authentication` | `users.password` to `varchar(255)`, account state columns, `login_throttle`, `schema_migrations`; marks untrustworthy credentials `reset_required`. |

## Before migrating

Back up the database (`mysqldump`) and check that the backup restores. DDL statements are not transactional.

## Rollback of 001

- **Never shrink `users.password` back to `varchar(32)`** once a modern hash has been stored: it destroys the hashes.
- Right after migrating, before anyone has logged in or been created: restore the backup.
- Later: keep the new columns (old code ignores them) or restore the backup and accept losing every change made
  since. Restoring or shrinking columns after that point destroys data and needs explicit approval.
- To lift a wrongly set reset flag, issue a new temporary password (`scripts/reset-password.php`); do not edit
  hashes by hand.
