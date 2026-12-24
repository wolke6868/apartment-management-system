-- Current schema of the Apartment system (structure only; includes migrations 001-005).
-- Source: old phpMyAdmin dump. NOT yet compared with the live database on port 3306.
-- Import only into apartment_test (scripts/setup-db.ps1).

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

-- --------------------------------------------------------

-- Table structure for table `apartments`

CREATE TABLE `apartments` (
  `id` int(11) NOT NULL,
  `building_id` int(11) NOT NULL,
  `floor_number` int(11) NOT NULL,
  `room_type` varchar(100) DEFAULT NULL,
  `room_number_suffix` varchar(10) NOT NULL,
  `full_room_name` varchar(50) NOT NULL,
  `area` decimal(10,2) NOT NULL,
  `rent_price` decimal(15,0) DEFAULT 0,
  `status` enum('available','rented','maintenance','debt') DEFAULT 'available',
  `description` text DEFAULT NULL,
  `resident_id` int(11) DEFAULT NULL,
  `management_price` int(11) DEFAULT 6000 COMMENT 'Đơn giá quản lý'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

-- Table structure for table `apartment_services`

CREATE TABLE `apartment_services` (
  `id` int(11) NOT NULL,
  `apartment_id` int(11) NOT NULL,
  `service_id` int(11) NOT NULL,
  `registered_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

-- Table structure for table `basements`

CREATE TABLE `basements` (
  `id` int(11) NOT NULL,
  `building_id` int(11) NOT NULL,
  `name` varchar(50) NOT NULL,
  `max_motorbikes` int(11) DEFAULT 100,
  `max_cars` int(11) DEFAULT 50,
  `fee_motorbike` decimal(10,0) DEFAULT 0,
  `fee_car` decimal(10,0) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

-- Table structure for table `bills`

CREATE TABLE `bills` (
  `id` int(11) NOT NULL,
  `room_id` int(11) NOT NULL,
  `month` varchar(7) NOT NULL COMMENT 'Format YYYY-MM',
  `total_money` int(11) NOT NULL DEFAULT 0,
  `issued_at` datetime DEFAULT NULL,
  `calculation_snapshot` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`calculation_snapshot`)),
  `billed_resident_id` int(11) DEFAULT NULL,
  `billed_user_id` int(11) DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '0: Chưa thanh toán, 1: Đã thanh toán',
  `paid_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

-- Table structure for table `buildings`

CREATE TABLE `buildings` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `room_prefix` varchar(20) DEFAULT '',
  `address` varchar(255) NOT NULL,
  `image` varchar(255) DEFAULT NULL,
  `total_floors` int(11) NOT NULL,
  `total_basements` int(11) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `max_motorbikes` int(11) DEFAULT 0,
  `max_cars` int(11) DEFAULT 0,
  `fee_motorbike` decimal(10,0) DEFAULT 0,
  `fee_car` decimal(10,0) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

-- Table structure for table `building_managers`

CREATE TABLE `building_managers` (
  `id` int(11) NOT NULL,
  `building_id` int(11) NOT NULL,
  `manager_id` int(11) NOT NULL COMMENT 'Lưu user_id của Manager',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

-- Table structure for table `manager_assignments`

CREATE TABLE `manager_assignments` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `building_id` int(11) NOT NULL,
  `assigned_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

-- Table structure for table `residents`

CREATE TABLE `residents` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `building_id` int(11) DEFAULT NULL,
  `fullname` varchar(100) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `id_card` varchar(20) NOT NULL COMMENT 'CCCD/CMND',
  `email` varchar(100) DEFAULT NULL,
  `dob` date DEFAULT NULL,
  `gender` enum('Nam','Nữ') DEFAULT 'Nam',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

-- Table structure for table `resident_building`

CREATE TABLE `resident_building` (
  `id` int(11) NOT NULL,
  `resident_id` int(11) NOT NULL,
  `building_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

-- Table structure for table `services`

CREATE TABLE `services` (
  `id` int(11) NOT NULL,
  `building_id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `price` decimal(10,0) NOT NULL,
  `unit` varchar(20) DEFAULT 'tháng'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

-- Table structure for table `service_prices`

CREATE TABLE `service_prices` (
  `id` int(11) NOT NULL,
  `building_id` int(11) NOT NULL,
  `service_name` varchar(100) NOT NULL,
  `unit_price` decimal(10,2) NOT NULL,
  `unit_name` varchar(20) NOT NULL,
  `is_mandatory` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

-- Table structure for table `users`

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `fullname` varchar(100) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone` varchar(20) NOT NULL,
  `password` varchar(255) NOT NULL,
  `salt` varchar(50) NOT NULL DEFAULT '',
  `must_change_password` tinyint(1) NOT NULL DEFAULT 0,
  `reset_required` tinyint(1) NOT NULL DEFAULT 0,
  `temp_password_expires_at` datetime DEFAULT NULL,
  `password_changed_at` datetime DEFAULT NULL,
  `auth_version` int(10) unsigned NOT NULL DEFAULT 1,
  `role` enum('admin','manager','resident') DEFAULT 'resident',
  `avatar` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

-- Table structure for table `utility_prices`

CREATE TABLE `utility_prices` (
  `id` int(11) NOT NULL,
  `building_id` int(11) DEFAULT NULL COMMENT 'NULL là áp dụng chung, hoặc ID tòa nhà',
  `price_lv1` int(11) NOT NULL DEFAULT 9206,
  `price_lv2` int(11) NOT NULL DEFAULT 17725,
  `price_lv3` int(11) NOT NULL DEFAULT 19786,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

-- Table structure for table `utility_readings`

CREATE TABLE `utility_readings` (
  `id` int(11) NOT NULL,
  `apartment_id` int(11) NOT NULL,
  `month` varchar(7) NOT NULL COMMENT 'Lưu dạng YYYY-MM',
  `elec_old` int(11) DEFAULT 0,
  `elec_new` int(11) DEFAULT 0,
  `water_old` int(11) DEFAULT 0,
  `water_new` int(11) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

-- Table structure for table `vehicles`

CREATE TABLE `vehicles` (
  `id` int(11) NOT NULL,
  `resident_id` int(11) NOT NULL,
  `building_id` int(11) NOT NULL,
  `basement_id` int(11) DEFAULT NULL,
  `vehicle_type` enum('motorbike','car') NOT NULL DEFAULT 'motorbike',
  `license_plate` varchar(20) NOT NULL,
  `brand` varchar(50) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Table structure for table `login_throttle`

CREATE TABLE `login_throttle` (
  `throttle_key` char(64) NOT NULL COMMENT 'sha256 of scope and value',
  `failures` int(10) unsigned NOT NULL DEFAULT 0,
  `last_attempt_at` datetime NOT NULL,
  `blocked_until` datetime DEFAULT NULL,
  PRIMARY KEY (`throttle_key`),
  KEY `last_attempt_at` (`last_attempt_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

-- Table structure for table `schema_migrations`

CREATE TABLE `schema_migrations` (
  `version` varchar(64) NOT NULL,
  `applied_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `schema_migrations` (`version`) VALUES ('001_authentication'), ('002_reset_legacy_credentials'), ('003_unique_user_email'), ('004_bill_issuance'), ('005_bill_ownership');

-- --------------------------------------------------------

-- Indexes for dumped tables

-- Indexes for table `apartments`

ALTER TABLE `apartments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_room` (`building_id`,`full_room_name`),
  ADD KEY `fk_apartment_resident` (`resident_id`);

-- Indexes for table `apartment_services`

ALTER TABLE `apartment_services`
  ADD PRIMARY KEY (`id`),
  ADD KEY `apartment_id` (`apartment_id`),
  ADD KEY `service_id` (`service_id`);

-- Indexes for table `basements`

ALTER TABLE `basements`
  ADD PRIMARY KEY (`id`),
  ADD KEY `building_id` (`building_id`);

-- Indexes for table `bills`

ALTER TABLE `bills`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_bill` (`room_id`,`month`),
  ADD KEY `billed_resident_id` (`billed_resident_id`),
  ADD KEY `billed_user_id` (`billed_user_id`);

-- Indexes for table `buildings`

ALTER TABLE `buildings`
  ADD PRIMARY KEY (`id`);

-- Indexes for table `building_managers`

ALTER TABLE `building_managers`
  ADD PRIMARY KEY (`id`),
  ADD KEY `building_id` (`building_id`),
  ADD KEY `manager_id` (`manager_id`);

-- Indexes for table `manager_assignments`

ALTER TABLE `manager_assignments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_assignment` (`user_id`,`building_id`),
  ADD KEY `building_id` (`building_id`);

-- Indexes for table `residents`

ALTER TABLE `residents`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `id_card` (`id_card`);

-- Indexes for table `resident_building`

ALTER TABLE `resident_building`
  ADD PRIMARY KEY (`id`),
  ADD KEY `resident_id` (`resident_id`),
  ADD KEY `building_id` (`building_id`);

-- Indexes for table `services`

ALTER TABLE `services`
  ADD PRIMARY KEY (`id`);

-- Indexes for table `service_prices`

ALTER TABLE `service_prices`
  ADD PRIMARY KEY (`id`),
  ADD KEY `building_id` (`building_id`);

-- Indexes for table `users`

ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `phone` (`phone`),
  ADD UNIQUE KEY `email` (`email`);

-- Indexes for table `utility_prices`

ALTER TABLE `utility_prices`
  ADD PRIMARY KEY (`id`);

-- Indexes for table `utility_readings`

ALTER TABLE `utility_readings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_reading` (`apartment_id`,`month`);

-- Indexes for table `vehicles`

ALTER TABLE `vehicles`
  ADD PRIMARY KEY (`id`),
  ADD KEY `resident_id` (`resident_id`),
  ADD KEY `building_id` (`building_id`),
  ADD KEY `fk_vehicle_basement` (`basement_id`);

ALTER TABLE `apartments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `apartment_services`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `basements`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `bills`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `buildings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `building_managers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `manager_assignments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `residents`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `resident_building`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `services`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `service_prices`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `utility_prices`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `utility_readings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `vehicles`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

-- Constraints for dumped tables

-- Constraints for table `apartments`

ALTER TABLE `apartments`
  ADD CONSTRAINT `apartments_ibfk_1` FOREIGN KEY (`building_id`) REFERENCES `buildings` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_apartment_resident` FOREIGN KEY (`resident_id`) REFERENCES `residents` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

-- Constraints for table `apartment_services`

ALTER TABLE `apartment_services`
  ADD CONSTRAINT `apartment_services_ibfk_1` FOREIGN KEY (`apartment_id`) REFERENCES `apartments` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `apartment_services_ibfk_2` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON DELETE CASCADE;

-- Constraints for table `basements`

ALTER TABLE `basements`
  ADD CONSTRAINT `basements_ibfk_1` FOREIGN KEY (`building_id`) REFERENCES `buildings` (`id`) ON DELETE CASCADE;

-- Constraints for table `bills`

ALTER TABLE `bills`
  ADD CONSTRAINT `fk_bill_apartment` FOREIGN KEY (`room_id`) REFERENCES `apartments` (`id`),
  ADD CONSTRAINT `fk_bill_resident` FOREIGN KEY (`billed_resident_id`) REFERENCES `residents` (`id`),
  ADD CONSTRAINT `fk_bill_user` FOREIGN KEY (`billed_user_id`) REFERENCES `users` (`id`);

-- Constraints for table `building_managers`

ALTER TABLE `building_managers`
  ADD CONSTRAINT `building_managers_ibfk_1` FOREIGN KEY (`building_id`) REFERENCES `buildings` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `building_managers_ibfk_2` FOREIGN KEY (`manager_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

-- Constraints for table `manager_assignments`

ALTER TABLE `manager_assignments`
  ADD CONSTRAINT `manager_assignments_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `manager_assignments_ibfk_2` FOREIGN KEY (`building_id`) REFERENCES `buildings` (`id`) ON DELETE CASCADE;

-- Constraints for table `resident_building`

ALTER TABLE `resident_building`
  ADD CONSTRAINT `fk_rb_building` FOREIGN KEY (`building_id`) REFERENCES `buildings` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_rb_resident` FOREIGN KEY (`resident_id`) REFERENCES `residents` (`id`) ON DELETE CASCADE;

-- Constraints for table `service_prices`

ALTER TABLE `service_prices`
  ADD CONSTRAINT `service_prices_ibfk_1` FOREIGN KEY (`building_id`) REFERENCES `buildings` (`id`) ON DELETE CASCADE;

-- Constraints for table `utility_readings`

ALTER TABLE `utility_readings`
  ADD CONSTRAINT `utility_readings_ibfk_1` FOREIGN KEY (`apartment_id`) REFERENCES `apartments` (`id`) ON DELETE CASCADE;

-- Constraints for table `vehicles`

ALTER TABLE `vehicles`
  ADD CONSTRAINT `fk_vehicle_basement` FOREIGN KEY (`basement_id`) REFERENCES `basements` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `vehicles_ibfk_1` FOREIGN KEY (`resident_id`) REFERENCES `residents` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `vehicles_ibfk_2` FOREIGN KEY (`building_id`) REFERENCES `buildings` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
