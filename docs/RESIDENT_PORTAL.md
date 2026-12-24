# Resident portal

Read-only pages for accounts with role `resident`. Nothing on them changes billing, services or vehicles.

## Pages

| URL | Content |
|---|---|
| `/dashboard` | Own details, apartments, this period's bill per apartment, unpaid totals, registered services, vehicles. |
| `/portal/bills` | History of the account's own bills. Filters: `status` (paid, unpaid), `year`, `month`, `room`. |
| `/portal/bill/{id}` | One own bill with the items of its stored calculation. |
| `/users/profile` | Own account (existing page). |

## Data sources

All queries are in `models/PortalModels.php` and start from the signed-in account.

| Shown | Source |
|---|---|
| Name, profile link | `residents.user_id` = account |
| Login e-mail, phone | `users` |
| Apartments | `apartments.resident_id` = own profile, with `buildings` |
| Bills and amounts | `bills` owned by the account (below); items from `calculation_snapshot`, never recomputed |
| Unpaid count and total | own bills in state `issued` |
| Services | `apartment_services` of own apartments, services of the same building; the price shown is today's price list |
| Vehicles | `vehicles` of own profiles, with building and basement |

## Invoice ownership

- At issue time the server stores `bills.billed_resident_id` (the profile registered to the apartment) and
  `bills.billed_user_id` (that profile's account, if it exists and has role `resident`). Nothing comes from the request.
- A resident sees a bill only if `billed_user_id` is their account **and** `billed_resident_id` is a profile of
  their account.
- The owner never changes when somebody moves. The former occupant keeps the history; the new one does not see it.
- A bill without a recorded owner is visible to staff only: every bill made before migration 005, and a bill
  issued for a profile without an account (linking an account later does not add it).
- A bill is not stored with identity numbers, phone numbers or e-mail addresses.

## Access limits

- Guests are sent to the login page; admins and managers get 403 on `/portal/*`.
- A bill of somebody else answers 404, exactly like a bill that does not exist.
- A pending password change blocks every page (router).
- An account without a resident profile sees only the "not linked" notice.

## States and missing data

| Situation | Shown |
|---|---|
| No apartment | "not assigned to an apartment" |
| No own bill this period | "Chưa có hóa đơn dành cho bạn": it is not a debt, and it does not say whether the room has a bill that is not yours. |
| Own bill that no longer matches its stored calculation | "Cần xác minh": no amount, not counted as debt |
| No history, services or vehicles | An empty-state sentence |

## Identity of a profile that owns bills

Once a bill names a profile, `residents/edit` refuses (for admins and managers) any change of name, identity
number, birth date or gender, and also of the e-mail while the account has no login e-mail. A refused request
changes nothing. Phone and contact e-mail can still change; that never touches the login account. A new person
always gets a new profile.

Correcting a real mistake (a typo in a name or number) is a manual database task:

1. Back up the database.
2. Check the identity document. Make sure it is the same person, not a replacement.
3. `UPDATE residents SET fullname = '...', id_card = '...' WHERE id = <id>;`
4. Record who changed it, when, why and on which evidence.

Never change `residents.user_id` or `bills.billed_*` to move a history to somebody else.

## Billing history protection
Buildings, apartments, resident profiles and accounts that a bill points to cannot be deleted
(`ON DELETE RESTRICT`, plus a message in the building and resident pages). A resident with bills can still be
removed from the room.

## Payment and registration limits

No online payment, QR code or bank account. Staff record payments by hand
([BILLING_LOGIC.md](BILLING_LOGIC.md)). Residents cannot register or cancel services or vehicles; they ask the
management.

## Known limits

- Ownership follows the profile record and its account.
- A room has one bill per period. If it was issued before somebody else moved in, the newcomer has none for it.
- There is no screen to assign an owner to an old bill; that is a manual database change after verification.
- One account with several profiles sees the bills of all of them.

## Migration

`database/migrations/005_bill_ownership.sql`; upgrade and rollback in
[database/migrations/README.md](../database/migrations/README.md).

## Tests

```powershell
.\scripts\test-resident-portal.ps1    # data, ownership, isolation, deletion, migration (test database)
.\scripts\test-browser-resident.ps1   # Edge headless, desktop and phone viewport
.\scripts\smoke-test.ps1              # T42: the resident's unpaid total
```

Start the test database and web server first ([LOCAL_DEVELOPMENT.md](LOCAL_DEVELOPMENT.md)). Screenshots of the
browser run are written to `.runtime/screens/`.
