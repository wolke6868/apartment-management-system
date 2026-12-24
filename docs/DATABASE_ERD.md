# Database ERD

Source: [`database/schema.sql`](../database/schema.sql) and [`database/migrations/`](../database/migrations/). The database has 17 tables, InnoDB, and 19 foreign keys.

**How to read the diagrams**

- Solid line: a foreign key exists in the database.
- Dashed line: the relation is used by the application code only; the database does not enforce it.
- Only the main columns are shown.

## 1. Users and authorization

```mermaid
erDiagram
    users ||--o{ building_managers : "manager_id"
    buildings ||--o{ building_managers : "building_id"
    users ||--o{ manager_assignments : "user_id"
    buildings ||--o{ manager_assignments : "building_id"

    users {
        int id PK
        string email UK
        string phone UK
        string password "hash"
        enum role "admin, manager, resident"
        int auth_version "session revocation"
        bool must_change_password
        bool reset_required
    }
    building_managers {
        int id PK
        int building_id FK
        int manager_id FK
    }
    manager_assignments {
        int id PK
        int user_id FK "unique with building_id"
        int building_id FK
    }
    buildings {
        int id PK
    }
    login_throttle {
        string throttle_key PK
        int failures
        datetime blocked_until
    }
    schema_migrations {
        string version PK
        datetime applied_at
    }
```

- `building_managers` is the many-to-many table between managers and buildings and is what grants a manager access. It has no unique constraint on the pair.
- `manager_assignments` exists in the schema but is **not** used for authorization.
- `login_throttle` and `schema_migrations` stand alone.

## 2. Buildings and apartments

```mermaid
erDiagram
    buildings ||--o{ apartments : "building_id"
    buildings ||--o{ basements : "building_id"
    residents |o--o{ apartments : "resident_id"
    apartments ||--o{ utility_readings : "apartment_id"

    buildings {
        int id PK
        string name
        string room_prefix
        string address
        string image
        int total_floors
        int total_basements
    }
    apartments {
        int id PK
        int building_id FK
        string full_room_name "unique with building_id"
        int floor_number
        decimal area
        decimal rent_price
        enum status "available, rented, maintenance, debt"
        int resident_id FK "nullable"
        int management_price "per square metre"
    }
    basements {
        int id PK
        int building_id FK
        string name
        int max_motorbikes
        int max_cars
        decimal fee_motorbike
        decimal fee_car
    }
    utility_readings {
        int id PK
        int apartment_id FK "unique with month"
        string month "YYYY-MM"
        int water_old
        int water_new
    }
    residents {
        int id PK
    }
```

Deleting a building cascades to its apartments and basements, except that an apartment with invoices blocks the delete (see section 4).

## 3. Residents and vehicles

```mermaid
erDiagram
    users |o..o{ residents : "user_id (no FK)"
    buildings |o..o{ residents : "building_id (no FK)"
    residents ||--o{ resident_building : "resident_id"
    buildings ||--o{ resident_building : "building_id"
    residents ||--o{ vehicles : "resident_id"
    buildings ||--o{ vehicles : "building_id"
    basements |o--o{ vehicles : "basement_id"

    residents {
        int id PK
        int user_id "nullable, login account"
        int building_id "nullable"
        string fullname
        string phone
        string id_card UK
        string email
        date dob
    }
    resident_building {
        int id PK
        int resident_id FK
        int building_id FK
    }
    vehicles {
        int id PK
        int resident_id FK
        int building_id FK
        int basement_id FK "nullable"
        enum vehicle_type "motorbike, car"
        string license_plate "uniqueness checked in code"
    }
    users {
        int id PK
    }
    buildings {
        int id PK
    }
    basements {
        int id PK
    }
```

`resident_building` is the many-to-many table that grants access to a resident record. `residents.building_id` and `apartments.resident_id` can only narrow what a manager may change.

## 4. Services and billing

```mermaid
erDiagram
    apartments ||--o{ apartment_services : "apartment_id"
    services ||--o{ apartment_services : "service_id"
    buildings ||..o{ services : "building_id (no FK)"
    buildings |o..o{ utility_prices : "building_id (no FK)"
    buildings ||--o{ service_prices : "building_id"
    apartments ||--o{ bills : "room_id"
    residents |o--o{ bills : "billed_resident_id"
    users |o--o{ bills : "billed_user_id"

    services {
        int id PK
        int building_id
        string name
        decimal price
        string unit "only monthly units are billed"
    }
    apartment_services {
        int id PK
        int apartment_id FK
        int service_id FK
    }
    utility_prices {
        int id PK
        int building_id "NULL means general tariff"
        int price_lv1
        int price_lv2
        int price_lv3
    }
    service_prices {
        int id PK
        int building_id FK
        string service_name
        decimal unit_price
    }
    bills {
        int id PK
        int room_id FK "unique with month"
        string month "YYYY-MM"
        int total_money
        datetime issued_at
        json calculation_snapshot
        int billed_resident_id FK "nullable"
        int billed_user_id FK "nullable"
        bool status "paid or unpaid"
        datetime paid_at
    }
    apartments {
        int id PK
    }
    buildings {
        int id PK
    }
    residents {
        int id PK
    }
    users {
        int id PK
    }
```

### Invoice ownership

`billed_resident_id` and `billed_user_id` are written by the server when the invoice is issued and are not changed when a resident later moves. A resident sees an invoice only when both point to them. Older rows keep `NULL` and are visible to no resident. The three foreign keys on `bills` have no cascade, so a referenced apartment, resident or account cannot be deleted.

`service_prices` is present in the schema but not used by the billing calculation.

## Foreign keys and delete behaviour

| Behaviour | Foreign keys |
|---|---|
| `CASCADE` | apartments→buildings; apartment_services→apartments, services; basements→buildings; building_managers→buildings, users; manager_assignments→users, buildings; resident_building→residents, buildings; service_prices→buildings; utility_readings→apartments; vehicles→residents, buildings, basements |
| `SET NULL` | apartments→residents |
| `RESTRICT` | bills→apartments, residents, users |
