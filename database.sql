-- ======================================================================
-- Calos Software Hub — Schema Database Ufficiale
-- Autore: Calogero Pitrone (Calos)
-- ======================================================================

CREATE TABLE IF NOT EXISTS `csh_users` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `email` VARCHAR(150) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `reset_token` VARCHAR(64) NULL,
  `reset_expires` DATETIME NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `csh_apps` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `app_key` VARCHAR(50) NOT NULL UNIQUE,
  `name` VARCHAR(100) NOT NULL,
  `description` TEXT NULL,
  `icon` VARCHAR(255) NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `csh_releases` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `app_id` INT NOT NULL,
  `version` VARCHAR(20) NOT NULL,
  `release_date` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `changelog` TEXT NOT NULL,
  `file_path` VARCHAR(255) NOT NULL,
  `sha256` VARCHAR(64) NULL,
  `is_mandatory` TINYINT(1) DEFAULT 0,
  `download_count` INT DEFAULT 0,
  CONSTRAINT `fk_app_release` FOREIGN KEY (`app_id`) REFERENCES `csh_apps` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `csh_logs` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `app_key` VARCHAR(50) NOT NULL,
  `client_version` VARCHAR(20) NULL,
  `ip_address` VARCHAR(45) NULL,
  `user_agent` VARCHAR(255) NULL,
  `action` ENUM('check', 'download') DEFAULT 'check',
  `timestamp` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `csh_licenses` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `app_key` VARCHAR(50) NOT NULL,
  `client_name` VARCHAR(100) NOT NULL,
  `license_key` VARCHAR(64) NOT NULL UNIQUE,
  `machine_fingerprint` VARCHAR(128) NULL,
  `status` ENUM('active', 'blocked') DEFAULT 'active',
  `allow_update` TINYINT(1) DEFAULT 0,
  `block_message` VARCHAR(255) DEFAULT 'Software sospeso o licenza disattivata. Contattare Calogero Pitrone per rinnovare la licenza.',
  `current_version` VARCHAR(20) DEFAULT '1.0.0',
  `last_ip` VARCHAR(45) NULL,
  `last_seen` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_app_license` (`app_key`, `license_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `csh_devices` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `license_id` INT NOT NULL,
  `app_key` VARCHAR(50) NOT NULL,
  `machine_id` VARCHAR(64) NOT NULL,
  `pc_name` VARCHAR(100) NOT NULL,
  `os_user` VARCHAR(50) NULL,
  `os_version` VARCHAR(100) NULL,
  `ip_address` VARCHAR(45) NULL,
  `current_version` VARCHAR(20) DEFAULT '1.0.0',
  `status` ENUM('active', 'blocked') DEFAULT 'active',
  `block_message` VARCHAR(255) DEFAULT 'Questa postazione specifica è stata disattivata. Contattare Calogero Pitrone per riabilitarla.',
  `first_seen` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `last_seen` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_device_lic_machine` (`license_id`, `machine_id`),
  INDEX `idx_device_app` (`app_key`),
  INDEX `idx_device_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Optional sample application entry
INSERT INTO `csh_apps` (`app_key`, `name`, `description`)
VALUES ('sample-app', 'Sample Desktop App', 'Example desktop application managed via Calos Software Hub')
ON DUPLICATE KEY UPDATE `name`=VALUES(`name`);
