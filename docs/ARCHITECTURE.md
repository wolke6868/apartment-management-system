# Architecture

The application is a server-rendered PHP program with a small custom MVC structure. There is no framework, no Composer autoloader and no separate API server.

## Request lifecycle

```mermaid
flowchart TD
    B[Browser] --> A["Apache: app/.htaccess rewrites /Apartment/... to index.php?url=..."]
    A --> F["Front controller index.php: security headers, request size limit, session start"]
    F --> R{"Router: route in allowlist?"}
    R -- no --> E404[404]
    R -- yes --> U["Auth::user() re-reads the account"]
    U --> P{"Password change pending?"}
    P -- yes --> CP[Only change password or logout]
    P -- no --> K["Controller constructor: authentication and role"]
    K -- guest --> E401[Login page or 401 JSON]
    K -- wrong role --> E403[403]
    K --> H{"HTTP method allowed?"}
    H -- no --> E405[405]
    H -- yes --> T{"POST: CSRF token valid?"}
    T -- no --> E403b[403]
    T -- yes --> O["Action: object and building authorization"]
    O --> S["Models and BillingService"]
    S --> DB["Database class (PDO, prepared statements)"]
    DB --> M[("MariaDB")]
    O --> V["Views with escaped output"]
    V --> B
```

The role check happens in the controller constructor, so it runs **before** the method and CSRF checks. Object-level checks run inside the action, where the requested id is known. The only POST accepted without a token is logging out a session that has already expired.

## Layers

| Layer | Location (under `app/vanvo/`) | Responsibility |
|---|---|---|
| Front controller | `../index.php` | loads configuration and helpers, sends headers, enforces the request size limit |
| Router | `config/App.php` | allowlist of actions and their HTTP methods, pending-password gate, CSRF for every `POST` |
| Controllers (11) | `controllers/` | role check, input handling, object authorization, choosing the view |
| Models (12) | `models/` | SQL for one area (apartments, residents, bills, portal and so on) |
| Services | `services/` | `BillingService` and `BillingPeriod`: rules that must be identical for every caller |
| Database | `config/Database.php` | one PDO connection per request, prepared statements, transactions |
| Views | `views/` | HTML; values are escaped with `e()` |

### Helpers

| Helper | Role |
|---|---|
| `Auth` | current user, role checks, object and building guards, 401/403/404 responses |
| `Session`, `Csrf` | session lifecycle and anti-forgery tokens |
| `SecurityHeaders`, `RequestLimit` | response headers; rejects oversized requests (413/411) before the session is read |
| `PasswordHelper` | hashing, verification, password policy, temporary passwords |
| `UploadHelper`, `MediaStorage`, `CsvHelper` | image validation and re-encoding, private storage, CSV import limits |
| `Input`, `ResidentInput`, `Email`, `Escape` | input normalisation and validation, output escaping |

## BillingService

One class computes and records invoices, so the screen, the issue action and the tests use the same rules.

```mermaid
stateDiagram-v2
    [*] --> none
    none --> issued: issue (current month only)
    issued --> paid: confirm payment (manual)
    paid --> [*]
```

- `quote()` computes the amounts from the database; the client never supplies them. The total shown to the user is sent back only so the server can refuse if it has changed.
- `issue()` runs in a transaction, locks the apartment, never overwrites an existing row and stores a JSON snapshot together with the resident and account the invoice belongs to.
- `confirmPayment()` collects the stored total; nothing is recalculated.
- Rows created before issuance was recorded are shown as `unverified`. Missing data prevents issuing. There is no cancel, reissue or payment reversal.

## Sessions and authorization

**Session:** strict mode; cookie `HttpOnly`, `SameSite=Lax`, path `/Apartment`, `Secure` when served over HTTPS; 30 minutes idle and 12 hours absolute; a new session id at login and password change.

**On every request** `Auth::user()` reads the account again. The session is emptied if the account no longer exists, needs a reset, holds an expired temporary password, or its `auth_version` is newer than the session's. A role or password change therefore takes effect immediately.

**Roles and scope:**

| Role | Scope |
|---|---|
| `admin` | everything |
| `manager` | buildings listed for them in `building_managers` |
| `resident` | read-only: own profile, and invoices whose stored owner is their account and profile |

A missing object returns 404 and an object outside the manager's scope returns 403. In the resident portal another resident's invoice returns 404.

## Private media

```mermaid
flowchart LR
    U[Upload form] --> H["UploadHelper: validate and re-encode"]
    H --> S[("MediaStorage: folder outside the web root, random file names")]
    Q["GET /media/avatar/id or /media/building/id"] --> C["MediaController: login and ownership or scope check"]
    C --> N[("File name read from the database")]
    N --> S
    S --> C
```

The browser names an object, never a file.

## Local runtime

The scripts in `scripts/` generate Apache and MariaDB configuration from templates into `.runtime/` and start a separate instance bound to `127.0.0.1`. Configuration and secrets of a clone live in `.local/`, which Git ignores. This is a development setup, not a deployment design.
