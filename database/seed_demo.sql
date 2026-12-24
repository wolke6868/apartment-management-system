-- FAKE demo data for apartment_test only. Safe to reload.
-- Run through scripts/seed-db.ps1, which sets @seed_port and @seed_datadir (the
-- instance of this project) and one @hash_<account> per account (modern hashes).
SET NAMES utf8mb4;

DELIMITER //
BEGIN NOT ATOMIC
  IF DATABASE() <> 'apartment_test' OR @seed_port IS NULL OR @seed_datadir IS NULL OR @@port = 3306 OR @@port <> @seed_port
     OR TRIM(TRAILING '/' FROM REPLACE(@@datadir, CHAR(92), '/')) <> @seed_datadir THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Refusing to seed: not the test database';
  END IF;
  IF @hash_admin IS NULL OR @hash_manager_a IS NULL OR @hash_manager_b IS NULL
     OR @hash_resident1 IS NULL OR @hash_resident2 IS NULL OR @hash_resident3 IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Refusing to seed: password hashes are not set';
  END IF;
END //
DELIMITER ;

START TRANSACTION;

DELETE FROM apartment_services;
DELETE FROM vehicles;
DELETE FROM bills;
DELETE FROM utility_readings;
DELETE FROM apartments;
DELETE FROM services;
DELETE FROM service_prices;
DELETE FROM basements;
DELETE FROM utility_prices;
DELETE FROM resident_building;
DELETE FROM residents;
DELETE FROM manager_assignments;
DELETE FROM building_managers;
DELETE FROM buildings;
DELETE FROM users;
DELETE FROM login_throttle;

SET @m  = DATE_FORMAT(CURDATE(), '%Y-%m');
SET @pm = DATE_FORMAT(CURDATE() - INTERVAL 1 MONTH, '%Y-%m');
SET @ppm = DATE_FORMAT(CURDATE() - INTERVAL 2 MONTH, '%Y-%m');

INSERT INTO users (id, fullname, email, phone, password, role, avatar, password_changed_at) VALUES
(1, 'Demo Admin',        'admin@example.test',     '0000000001', @hash_admin, 'admin',    'default_user.png', NOW()),
(2, 'Demo Manager A',    'manager.a@example.test', '0000000002', @hash_manager_a, 'manager',  'default_user.png', NOW()),
(3, 'Demo Manager B',    'manager.b@example.test', '0000000003', @hash_manager_b, 'manager',  'default_user.png', NOW()),
(4, 'Demo Resident One',   'resident1@example.test', '0000000004', @hash_resident1, 'resident', 'default_user.png', NOW()),
(5, 'Demo Resident Two',   'resident2@example.test', '0000000005', @hash_resident2, 'resident', 'default_user.png', NOW()),
(6, 'Demo Resident Three', 'resident3@example.test', '0000000006', @hash_resident3, 'resident', 'default_user.png', NOW());

INSERT INTO buildings (id, name, room_prefix, address, image, total_floors, total_basements, max_motorbikes, max_cars, fee_motorbike, fee_car) VALUES
(1, 'Demo Tower A', 'A', 'Demo address A (not real)', NULL, 2, 1, 50, 10, 100000, 1000000),
(2, 'Demo Tower B', 'B', 'Demo address B (not real)', NULL, 2, 1, 50, 10, 100000, 1000000);

-- The application reads building_managers; manager_assignments is kept consistent with it.
INSERT INTO building_managers (id, building_id, manager_id) VALUES (1, 1, 2), (2, 2, 3);
INSERT INTO manager_assignments (id, user_id, building_id) VALUES (1, 2, 1), (2, 3, 2);

INSERT INTO residents (id, user_id, building_id, fullname, phone, id_card, email, dob, gender) VALUES
(1, 4, 1, 'Demo Resident One',   '0000000004', 'TEST00000001', 'resident1@example.test', '1990-01-01', 'Nam'),
(2, 5, 1, 'Demo Resident Two',   '0000000005', 'TEST00000002', 'resident2@example.test', '1991-02-02', 'Nữ'),
(3, 6, 2, 'Demo Resident Three', '0000000006', 'TEST00000003', 'resident3@example.test', '1992-03-03', 'Nam');
INSERT INTO resident_building (id, resident_id, building_id) VALUES (1, 1, 1), (2, 2, 1), (3, 3, 2);

INSERT INTO apartments (id, building_id, floor_number, room_type, room_number_suffix, full_room_name, area, rent_price, status, resident_id, management_price) VALUES
(1, 1, 1, 'Studio', '01', 'Demo Tower A-101', 35.00, 3000000, 'rented',      1,    6000),
(2, 1, 1, 'Studio', '02', 'Demo Tower A-102', 35.00, 3000000, 'rented',      2,    6000),
(3, 1, 2, '2PN',    '01', 'Demo Tower A-201', 60.00, 5000000, 'available',   NULL, 6000),
(4, 2, 1, '2PN',    '01', 'Demo Tower B-101', 60.00, 5500000, 'rented',      3,    7000),
(5, 2, 1, 'Studio', '02', 'Demo Tower B-102', 35.00, 3200000, 'available',   NULL, 7000),
(6, 2, 2, 'Studio', '01', 'Demo Tower B-201', 35.00, 3200000, 'maintenance', NULL, 7000);

INSERT INTO basements (id, building_id, name, max_motorbikes, max_cars, fee_motorbike, fee_car) VALUES
(1, 1, 'Hầm B1', 50, 10, 100000, 1000000),
(2, 2, 'Hầm B1', 50, 10, 120000, 1200000);

INSERT INTO vehicles (id, resident_id, building_id, basement_id, vehicle_type, license_plate, brand) VALUES
(1, 1, 1, 1, 'motorbike', 'TEST-001', 'DemoBrand'),
(2, 2, 1, 1, 'car',       'TEST-002', 'DemoBrand'),
(3, 3, 2, 2, 'motorbike', 'TEST-003', 'DemoBrand');

INSERT INTO services (id, building_id, name, description, price, unit) VALUES
(1, 1, 'Demo Gym',      'Fake service', 200000, 'Tháng'),
(2, 1, 'Demo Cleaning', 'Fake service', 100000, 'Tháng'),
(3, 2, 'Demo Pool',     'Fake service', 150000, 'Tháng'),
(4, 2, 'Demo Hall',     'Fake service', 300000, 'Lần');
INSERT INTO apartment_services (id, apartment_id, service_id) VALUES (1, 1, 1), (2, 2, 2), (3, 4, 3);

INSERT INTO service_prices (id, building_id, service_name, unit_price, unit_name, is_mandatory) VALUES
(1, 1, 'Demo management fee', 6000, 'm2', 1),
(2, 2, 'Demo management fee', 7000, 'm2', 1);

-- Water price tiers
INSERT INTO utility_prices (id, building_id, price_lv1, price_lv2, price_lv3) VALUES
(1, NULL, 9000, 17000, 19000),
(2, 1,    9100, 17100, 19100),
(3, 2,    9200, 17200, 19200);

INSERT INTO utility_readings (id, apartment_id, month, elec_old, elec_new, water_old, water_new) VALUES
(1, 1, @pm, 0, 0, 0, 10), (2, 2, @pm, 0, 0, 0, 8),  (3, 4, @pm, 0, 0, 0, 12),
(4, 1, @m,  0, 0, 10, 22), (5, 2, @m, 0, 0, 8, 17), (6, 4, @m,  0, 0, 12, 27);

-- Legacy bills (made before invoices were issued): no issued_at, no snapshot.
INSERT INTO bills (id, room_id, month, total_money, status, paid_at) VALUES
(1, 1, @pm, 3300000, 1, NOW()),
(4, 1, @m,  3320000, 1, NOW()),
(5, 2, @m,  3350000, 0, NULL),
(7, 1, @ppm, 3290000, 0, NULL);

-- Issued bills: unpaid of an earlier period, paid, unpaid of the current period. Owners are set below.
INSERT INTO bills (id, room_id, month, total_money, issued_at, calculation_snapshot, status, paid_at) VALUES
(2, 2, @pm, 4418800, NOW(), JSON_OBJECT('v', 1, 'period', @pm, 'items', JSON_OBJECT('rent', 3000000, 'water', 108800, 'vehicle', 1000000, 'service', 100000, 'management', 210000), 'total', 4418800, 'water', JSON_OBJECT('opening', 0, 'closing', 8, 'lines', JSON_ARRAY())), 0, NULL),
(3, 4, @pm, 6376400, NOW(), JSON_OBJECT('v', 1, 'period', @pm, 'items', JSON_OBJECT('rent', 5500000, 'water', 186400, 'vehicle', 120000, 'service', 150000, 'management', 420000), 'total', 6376400, 'water', JSON_OBJECT('opening', 0, 'closing', 12, 'lines', JSON_ARRAY())), 1, NOW()),
(6, 4, @m,  6434000, NOW(), JSON_OBJECT('v', 1, 'period', @m, 'items', JSON_OBJECT('rent', 5500000, 'water', 244000, 'vehicle', 120000, 'service', 150000, 'management', 420000), 'total', 6434000, 'water', JSON_OBJECT('opening', 12, 'closing', 27, 'lines', JSON_ARRAY())), 0, NULL);

-- Ownership is recorded at issue time: only the issued bills have an owner, legacy bills stay without one.
UPDATE bills SET billed_resident_id = 2, billed_user_id = 5 WHERE id = 2;
UPDATE bills SET billed_resident_id = 3, billed_user_id = 6 WHERE id IN (3, 6);

COMMIT;
