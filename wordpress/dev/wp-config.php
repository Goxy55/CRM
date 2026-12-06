<?php
// Razvojno i testno okruženje za CRM plugin (ne koristi se na produkcionom sajtu).
// Baza se zadaje promenljivama okruženja; WP_DB_NAME bira bazu (wp_dev, wp_test, wp_e2e).
define('DB_NAME', getenv('WP_DB_NAME') ?: 'wp_dev');
define('DB_USER', getenv('WP_DB_USER') ?: 'wp');
define('DB_PASSWORD', getenv('WP_DB_PASSWORD') ?: 'wp-local');
define('DB_HOST', getenv('WP_DB_HOST') ?: '127.0.0.1:3307');
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');
foreach (['AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT'] as $key) {
    define($key, hash('sha256', $key . (getenv('WP_SALT') ?: 'crm-dev-salt')));
}
$table_prefix = 'wp_';
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', getenv('WP_DEBUG_LOG') ?: true);
define('WP_DEBUG_DISPLAY', false);
define('DISABLE_WP_CRON', true);
define('AUTOMATIC_UPDATER_DISABLED', true);
if (getenv('WP_HOME')) {
    define('WP_HOME', getenv('WP_HOME'));
    define('WP_SITEURL', getenv('WP_HOME'));
}
// Sintetički ključevi za JMBG, samo za testove.
if (getenv('CRM_JMBG_KEYS') === '1') {
    define('CRM_JMBG_ENCRYPTION_KEY', str_repeat('ab', 32));
    define('CRM_JMBG_INDEX_KEY', str_repeat('cd', 32));
}
if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/');
}
require_once ABSPATH . 'wp-settings.php';
