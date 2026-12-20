<?php
/**
 * SlopeGuard — Secrets Configuration Template
 * Copy this file to config/secrets.php and fill in your environment values.
 * Never commit config/secrets.php to version control.
 */

define('DB_HOST', 'localhost');
define('DB_USER', 'your_db_user');
define('DB_PASS', 'your_db_password');
define('DB_NAME', 'slopeguard');

define('ADMIN_USER', 'admin');
// Generate with: php -r "echo password_hash('your-password', PASSWORD_DEFAULT);"
define('ADMIN_PASS_HASH', '$2y$10$REPLACE_WITH_REAL_PASSWORD_HASH');
