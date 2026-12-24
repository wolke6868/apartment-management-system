# Project summary

## Description

Apartment Management System is a server-rendered web application for managing apartment buildings: units, residents, parking, services, water meters and monthly invoices. It has three roles (administrator, building manager, resident) and is written in PHP without a framework, using a custom MVC structure, PDO and MariaDB. It runs locally with demo data and is not a production system.

## About contribution

The repository starts from an existing application, which was then hardened, corrected and documented. The commits in this history carry an AI co-author trailer (`Co-Authored-By: Claude`). Before using any bullet below on a CV, keep only the work you did or directed yourself and can explain, and describe the AI assistance honestly if asked.

## CV bullet candidates

- Built a role-based apartment management application (admin, manager, resident) in framework-less PHP with a custom MVC router, PDO and MariaDB (17 tables).
- Implemented authorization at route, role, object and building level, with CSRF protection on every state-changing request.
- Reworked authentication: Argon2id hashing, forced password change, login throttling and session revocation.
- Designed a server-side invoicing flow with transactions, row locking and stored calculation snapshots, so issued amounts do not change.
- Wrote PowerShell and PHP regression suites covering security and billing behaviour, including headless-browser tests, run locally.

## Backend techniques in the code

- Front controller and an explicit allowlist of routes and HTTP methods.
- PDO prepared statements and a transaction wrapper.
- Pessimistic locking (`SELECT ... FOR UPDATE`) for invoice and meter changes.
- Integer money arithmetic and tiered pricing.
- Versioned SQL migrations.
- Password hashing and rehash on login; database-backed rate limiting.
- File upload validation, image re-encoding, authorized file delivery.
- CSV import with size and row limits.

## Design decisions

| Decision | Reason | Cost |
|---|---|---|
| No framework | shows the request lifecycle directly; keeps the original code base | routing, CSRF and escaping must be maintained by hand |
| Allowlist router | a public method is not reachable unless listed | every new action needs an entry |
| Re-read the user on each request | revocation and role changes apply immediately | one extra query per request |
| Store an invoice snapshot and owner | later price or resident changes do not rewrite history | some duplicated data |
| Foreign keys without cascade on `bills` | billing history cannot be deleted by accident | deletes of referenced records are refused |
| Media outside the web root | files cannot be fetched by guessing a URL | every image goes through PHP |
| Separate local Apache and MariaDB | tests cannot touch an existing database | Windows and XAMPP specific scripts |

## Business limitations

One-person water allowance; no electricity billing, online payment, invoice cancellation or refunds; no notifications; no maintenance-request or contract management; Vietnamese interface only.

## Questions to prepare for

1. What happens between an HTTP request and the HTML response?
2. Why does the role check live in the controller constructor, and object checks in the action?
3. How is one manager prevented from reading another building's data?
4. How does CSRF protection work here, and why is `SameSite=Lax` not enough by itself?
5. How are SQL injection and XSS prevented? What does the current Content Security Policy not stop?
6. Why Argon2id, and what happens to old MD5 hashes?
7. What prevents two users from issuing the same month's invoice twice?
8. Why are money values integers, and why keep a calculation snapshot?
9. Which relations are not enforced by foreign keys, and what would you change?
10. What would have to be done before deploying this for real users?
