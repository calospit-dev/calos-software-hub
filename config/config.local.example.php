<?php
/**
 * Local configuration template for Calos Software Hub.
 * Copy this file to config.local.php (which is gitignored) and fill in your values.
 */

define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'calos_software_hub');
define('DB_USER', 'your_db_user');
define('DB_PASS', 'your_db_password');

define('ADMIN_DEFAULT_USER', 'admin');
define('ADMIN_DEFAULT_EMAIL', 'admin@example.com');
define('ADMIN_DEFAULT_PASSWORD', 'change-this-strong-password');
define('MAIL_FROM_EMAIL', 'no-reply@example.com');
define('VENDOR_CONTACT_NAME', 'Your Name / Support');

// Generate a random 32+ char hex secret (e.g. openssl rand -hex 24)
define('MASTER_SECRET_KEY', 'replace-with-a-random-secret-key');
define('BASE_URL', 'https://your-domain.example.com/hub');
