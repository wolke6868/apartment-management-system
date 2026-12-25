# Apartment Management System

A web application for running apartment buildings: units, residents, parking, building services, water meters and monthly invoices, with separate workspaces for an administrator, building managers and residents.

It is written in **PHP without a framework** (a small custom MVC with PDO) on **MariaDB** and **Apache**.

> **Status:** a portfolio and learning project that runs locally with fictitious demo data. It is **not** a production deployment. The user interface is in Vietnamese.

## Contents

- [Key features](#key-features)
- [Screenshots](#screenshots)
- [Tech stack](#tech-stack)
- [Architecture](#architecture)
- [Database](#database)
- [Quick start](#quick-start)
- [Demo accounts](#demo-accounts)
- [Automated testing](#automated-testing)
- [Security highlights](#security-highlights)
- [Known limitations](#known-limitations)
- [Documentation](#documentation)
- [License and credits](#license-and-credits)

## Key features

### Administrator

- Buildings: create, edit, delete, with an optional building image and address selector.
- Apartments: bulk generation by floor, editing, status; basements and parking fees.
- Manager accounts: create, edit, delete, assign to buildings, CSV import, password reset.
- Residents: add, edit, assign to apartments, CSV import; activate or reset resident accounts.
- Building services and water tariffs.
- Dashboard with a chart of apartments per building.

### Building manager

Works only inside the buildings assigned to them.

- View and edit apartments; per-apartment dashboard.
- Add, edit and assign residents; register and remove vehicles.
- Manage building services, record water meter readings.
- Issue the current month's invoice and confirm payments collected by hand.

### Resident

Read-only access to their own data.

- Dashboard: apartments, unpaid invoices, vehicles, services.
- Invoice history with filters by status, year, month and apartment; invoice detail.
- Own profile, avatar and password.

### Billing rules

`total = rent + tiered water + parking + monthly services + management fee (area × unit price)`, in whole Vietnamese dong. An issued invoice stores a snapshot of its calculation and is not recalculated; payment is confirmed manually. There is no online payment. Details: [docs/BILLING_LOGIC.md](docs/BILLING_LOGIC.md) (Vietnamese).

## Screenshots

All data shown is fictitious demo data.

| Sign in | Administrator dashboard |
|---|---|
| ![Sign-in page](docs/screenshots/login.png) | ![Administrator dashboard](docs/screenshots/admin-dashboard.png) |
| **Buildings** | **Apartments** |
| ![Building list](docs/screenshots/building-management.png) | ![Apartment list](docs/screenshots/apartment-management.png) |
| **Manager home** | **Apartment billing (manager)** |
| ![Manager dashboard](docs/screenshots/manager-dashboard.png) | ![Apartment detail with issued invoice](docs/screenshots/billing-detail.png) |
| **Resident dashboard** | **Resident invoice history** |
| ![Resident dashboard](docs/screenshots/resident-dashboard.png) | ![Resident invoice history](docs/screenshots/resident-invoice-history.png) |

Resident dashboard on a phone-sized screen:

<img src="docs/screenshots/resident-mobile.png" alt="Resident dashboard at mobile width" width="260">

## Tech stack

| Layer | Technology |
|---|---|
| Language | PHP (8.1 or newer; verified with 8.2.12), no framework, no Composer packages |
| Pattern | Custom MVC: front controller, route allowlist, controllers, models, services, views |
| Database | MariaDB (verified with 10.4.32) through PDO prepared statements |
| Web server | Apache with `mod_rewrite` (verified with 2.4.58) |
| Frontend | HTML, CSS, JavaScript |
| Libraries (served locally) | jQuery 3.6.0, DataTables 1.13.4, SweetAlert2 11.26.25, Chart.js 4.6.3, Selectize 0.15.2, Font Awesome Free 6.4.0, Quicksand font |
| Tooling | Windows PowerShell 5.1 scripts for setup and tests; Microsoft Edge (headless) for browser tests |

## Architecture

```mermaid
flowchart LR
    B[Browser] --> A[Apache<br/>mod_rewrite]
    A --> F[Front controller<br/>app/index.php]
    F --> R[Router<br/>route allowlist]
    R --> C[Controller<br/>role check]
    C --> G[HTTP method, CSRF,<br/>object authorization]
    G --> M[Models /<br/>BillingService]
    M --> P[PDO]
    P --> D[(MariaDB)]
    C --> V[Views<br/>escaped output]
```

Size of the application: 11 controllers, 12 models, a billing service with its period helper, 3 roles, 17 database tables and 5 migrations. The request lifecycle, the responsibility of each layer and the session model are described in [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).

```text
app/            web root (the only folder Apache serves)
  index.php     front controller
  vanvo/        MVC code: config, controllers, models, services, helpers, views
  public/       CSS, placeholders, third-party libraries
database/       schema, demo seed, migrations
scripts/        setup, start/stop, tests
config/         configuration examples
docs/           documentation
```

## Database

17 tables with 19 foreign keys. A few relations are enforced by application code only; they are marked in the diagrams: [docs/DATABASE_ERD.md](docs/DATABASE_ERD.md).

## Quick start

**Requirements:** Windows 10/11 with Windows PowerShell 5.1, Git, and [XAMPP](https://www.apachefriends.org/) with PHP 8.1+ (`pdo_mysql`, `mbstring`, `fileinfo`, `gd`, `openssl`, Argon2id). Microsoft Edge is needed only for the browser tests.

> Verified only on Windows 11 with an existing XAMPP installation, on the development machine (including a clone in a folder whose path contains spaces). It has not been tried on another computer, Linux or macOS.

```powershell
git clone https://github.com/wolke6868/apartment-management-system.git
cd apartment-management-system
Set-ExecutionPolicy -Scope Process RemoteSigned   # only if PowerShell blocks scripts; this window only
.\scripts\setup-local.ps1
```

The scripts do not install software or change the XAMPP configuration. They borrow the XAMPP binaries to run a **separate** Apache and MariaDB for this project, listening on `127.0.0.1` only; an existing MySQL/MariaDB on port 3306 is left alone. Nothing has to be started from the XAMPP control panel.

| Setting | Default | Change with |
|---|---|---|
| XAMPP folder | first `\xampp` found on a drive | `-XamppRoot D:\xampp` |
| Web port | 8088 | `-WebPort 8089` |
| Database port | 3307 (3306 is refused) | `-DbPort 3308` |
| Database files | `.data\mariadb` inside the project | `-DataDir D:\data\apartment` |

If a port is busy, setup stops and says so; pass another port. Once `.local\env.ini` exists it is not overwritten: edit it, and if you change `db_port`, change the `port=` line of `.local\test-root.cnf` too.

Then open <http://127.0.0.1:8088/Apartment/users/login> (use your web port).

```powershell
.\scripts\stop-local.ps1     # stops only this project's Apache and MariaDB
.\scripts\start-local.ps1    # starts them again
```

Full instructions and troubleshooting: [docs/LOCAL_DEVELOPMENT.md](docs/LOCAL_DEVELOPMENT.md) (Vietnamese).

## Demo accounts

Setup creates the accounts and generates **random passwords on your machine**. They are written to `.local\demo-accounts.ini`, which is ignored by Git. No password is stored in this repository.

| Role | E-mail | Key in `demo-accounts.ini` |
|---|---|---|
| Administrator | `admin@example.test` | `admin` |
| Manager (Tower A, Tower B) | `manager.a@example.test`, `manager.b@example.test` | `manager_a`, `manager_b` |
| Residents | `resident1@example.test` to `resident3@example.test` | `resident1` to `resident3` |

`resident2` and `resident3` have invoices; `resident1` has none by design. Demo invoices and meter readings are dated from the day of seeding; `.\scripts\seed-db.ps1` reloads the demo data.

## Automated testing

```powershell
.\scripts\test-all.ps1 -Quick   # PHP lint and smoke test
.\scripts\test-all.ps1          # full regression; replaces all demo data
```

The full run covers lint, smoke, authentication, authorization, internal file access, uploads, CSRF, XSS, SQL input, billing, business rules, the resident portal and headless-browser tests. It works only on the project's own database and refuses to run if it finds accounts outside `@example.test`.

Last measured full regression, with the code of commit `aee8010` (run from a clone in a folder with spaces in its path): **2359 Pass, 0 Fail, 2 Blocked** (the total includes 100 linted PHP files). The two blocked cases are a symbolic-link upload case and the call to the external address API. There is no CI service; the figures come from a local run. See [docs/TESTING.md](docs/TESTING.md).

## Security highlights

Measures implemented in the code. They have been checked by the project's own tests, not by an independent security audit.

- Passwords hashed with Argon2id (bcrypt fallback); 15-character minimum for user-chosen passwords; expiring temporary passwords; database-backed login throttling.
- Sessions: strict mode, `HttpOnly`, `SameSite=Lax`, idle and absolute timeouts, ID regeneration, revocation on password change.
- Role checks plus per-object and per-building authorization; a resident sees only invoices issued to their own account.
- Route and HTTP-method allowlist; CSRF token required on every `POST`.
- PDO prepared statements; output escaping in views; security headers including a Content Security Policy.
- Uploaded images are validated and re-encoded, stored outside the web root and served through an authorized endpoint.
- The application database user has only `SELECT`, `INSERT`, `UPDATE`, `DELETE`.
- Frontend libraries are pinned and served locally.

## Known limitations

- Local demo over HTTP; HTTPS and a real deployment have not been verified.
- No multi-factor authentication.
- The Content Security Policy still allows inline scripts and styles.
- No antivirus scan of uploads and no upload rate limit.
- No online payment; electricity is not billed; an issued invoice cannot be cancelled, reissued or refunded.
- The water allowance is calculated for one person per apartment.
- National ID numbers are only checked for length and characters.
- No e-mail or SMS notifications.
- The optional province/district/ward selector calls `provinces.open-api.vn`; manual entry works without it.
- Fixed URL path `/Apartment` and database name `apartment_test`.
- Setup and test scripts are Windows only.
- The schema comes from an older dump and has not been compared with a live production database.

## Documentation

| Document | Content | Language |
|---|---|---|
| [ARCHITECTURE.md](docs/ARCHITECTURE.md) | layers and request lifecycle | English |
| [DATABASE_ERD.md](docs/DATABASE_ERD.md) | entity-relationship diagrams | English |
| [PROJECT_SUMMARY.md](docs/PROJECT_SUMMARY.md) | summary, design decisions, discussion questions | English |
| [LOCAL_DEVELOPMENT.md](docs/LOCAL_DEVELOPMENT.md) | installation and troubleshooting | Vietnamese |
| [TESTING.md](docs/TESTING.md) | test suites | Vietnamese |
| [AUTHENTICATION.md](docs/AUTHENTICATION.md), [AUTHORIZATION.md](docs/AUTHORIZATION.md) | accounts, sessions, permissions | Vietnamese |
| [HTTP_SECURITY.md](docs/HTTP_SECURITY.md), [UPLOAD_SECURITY.md](docs/UPLOAD_SECURITY.md), [SECURITY_REVIEW.md](docs/SECURITY_REVIEW.md) | security measures and review | Vietnamese |
| [BILLING_LOGIC.md](docs/BILLING_LOGIC.md), [RESIDENT_PORTAL.md](docs/RESIDENT_PORTAL.md) | invoice lifecycle and ownership | Vietnamese |
| [THIRD_PARTY_DEPENDENCIES.md](docs/THIRD_PARTY_DEPENDENCIES.md) | libraries, licences, checksums | Vietnamese |

## License and credits

This project was developed as an individual academic project and is published for portfolio and educational review purposes.

No open-source license is granted for the original project source code. Third-party libraries remain subject to their respective licenses.

Third-party libraries and fonts keep their own licences (MIT, Apache-2.0, CC BY 4.0, SIL OFL 1.1); the licence texts are next to the files in [app/public/vendor/](app/public/vendor/), and the list is in [docs/THIRD_PARTY_DEPENDENCIES.md](docs/THIRD_PARTY_DEPENDENCIES.md).
