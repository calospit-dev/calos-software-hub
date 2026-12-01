<?php
/**
 * ======================================================================
 * Calos Software Hub — Configurazione Centrale & Connessione Database
 * Autore: Calogero Pitrone (Calos) — https://www.calospit.com/
 * ======================================================================
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

// Configurazione Sessione protetta
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
        ini_set('session.cookie_secure', 1);
    }
    session_start();
}

// Optional local overrides (gitignored): copy config/config.local.example.php -> config/config.local.php
$localConfig = __DIR__ . DIRECTORY_SEPARATOR . 'config.local.php';
if (file_exists($localConfig)) {
    require_once $localConfig;
}

// ----------------------------------------------------------------------
// 1. PARAMETRI DATABASE MYSQL
// ----------------------------------------------------------------------
if (!defined('DB_HOST'))    define('DB_HOST', getenv('CSH_DB_HOST') ?: '127.0.0.1');
if (!defined('DB_NAME'))    define('DB_NAME', getenv('CSH_DB_NAME') ?: 'calos_software_hub');
if (!defined('DB_USER'))    define('DB_USER', getenv('CSH_DB_USER') ?: 'root');
if (!defined('DB_PASS'))    define('DB_PASS', getenv('CSH_DB_PASS') ?: '');
if (!defined('DB_CHARSET')) define('DB_CHARSET', 'utf8mb4');

// ----------------------------------------------------------------------
// 2. CREDENZIALI AMMINISTRATORE FALLBACK & EMAIL PREDEFINITA
// ----------------------------------------------------------------------
if (!defined('ADMIN_DEFAULT_USER'))     define('ADMIN_DEFAULT_USER', getenv('CSH_ADMIN_USER') ?: 'admin');
if (!defined('ADMIN_DEFAULT_EMAIL'))    define('ADMIN_DEFAULT_EMAIL', getenv('CSH_ADMIN_EMAIL') ?: 'admin@example.com');
if (!defined('ADMIN_DEFAULT_PASSWORD')) define('ADMIN_DEFAULT_PASSWORD', getenv('CSH_ADMIN_PASS') ?: '');
if (!defined('MAIL_FROM_EMAIL'))        define('MAIL_FROM_EMAIL', getenv('CSH_MAIL_FROM') ?: 'no-reply@example.com');
if (!defined('VENDOR_CONTACT_NAME'))    define('VENDOR_CONTACT_NAME', getenv('CSH_VENDOR_NAME') ?: 'Software Support');

// ----------------------------------------------------------------------
// 3. MASTER SECRET KEY & PERCORSI
// ----------------------------------------------------------------------
if (!defined('MASTER_SECRET_KEY')) define('MASTER_SECRET_KEY', getenv('CSH_MASTER_SECRET') ?: '');
if (!defined('BASE_URL'))          define('BASE_URL', getenv('CSH_BASE_URL') ?: '');
define('STORAGE_PATH', dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'releases' . DIRECTORY_SEPARATOR);

// ----------------------------------------------------------------------
// 4. FUNZIONE HELPER URL BASE DINAMICO
// ----------------------------------------------------------------------
function get_base_url(): string {
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($host === 'localhost' || strpos($host, '127.0.0.1') !== false) {
        $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
        $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
        $rootPath = preg_replace('#/(api(/v\d+)?|admin)$#', '', $scriptDir);
        return $scheme . '://' . $host . rtrim($rootPath, '/');
    }

    if (defined('BASE_URL') && BASE_URL !== '') {
        return rtrim(BASE_URL, '/');
    }

    $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') 
              || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
              ? 'https' : 'http';
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    $rootPath = preg_replace('#/(api(/v\d+)?|admin)$#', '', $scriptDir);
    return $scheme . '://' . $host . rtrim($rootPath, '/');
}

// ----------------------------------------------------------------------
// 5. CONNESSIONE PDO & AUTO-MIGRAZIONE SCHEMA
// ----------------------------------------------------------------------
function get_db(): PDO {
    static $pdo = null;

    if ($pdo === null) {
        $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);

            // 1. Tabella csh_users (Admin & credenziali)
            $pdo->exec("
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
            ");

            // 2. Tabella csh_licenses (Licenze aziendali & contratti)
            $pdo->exec("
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
            ");

            // 3. Tabella csh_devices (Tracciamento Singoli PC & Kill-Switch Selettivo)
            $pdo->exec("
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
            ");

        } catch (PDOException $e) {
            if (strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') !== false) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(500);
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Errore di connessione al database.'
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
                exit;
            }

            die("<h3>Errore di connessione a Calos Software Hub</h3><p>Impossibile connettersi al database MySQL: " . htmlspecialchars($e->getMessage()) . "</p>");
        }
    }

    return $pdo;
}
