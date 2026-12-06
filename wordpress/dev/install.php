<?php
// Instalira WordPress u bazu WP_DB_NAME (posle brisanja svih tabela) i aktivira plugin.
// Upotreba: WP_DIR=... WP_DB_NAME=... WP_HOME=... WP_ADMIN_PASSWORD=... php install.php
$dir = getenv('WP_DIR') ?: exit("Postavite WP_DIR.\n");
[$host, $port] = array_pad(explode(':', getenv('WP_DB_HOST') ?: '127.0.0.1:3307'), 2, '3306');
$db = new mysqli($host, getenv('WP_DB_USER') ?: 'wp', getenv('WP_DB_PASSWORD') ?: 'wp-local', getenv('WP_DB_NAME') ?: 'wp_dev', (int) $port);
$db->query('SET FOREIGN_KEY_CHECKS = 0');
$tables = $db->query('SHOW TABLES');
while ($row = $tables->fetch_row()) {
    $db->query("DROP TABLE `{$row[0]}`");
}
$triggers = $db->query('SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE()');
while ($row = $triggers->fetch_row()) {
    $db->query("DROP TRIGGER `{$row[0]}`");
}
$db->close();

define('WP_INSTALLING', true);
require $dir . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
wp_install('Test Agro Konsalting', 'wpadmin', 'wpadmin@example.test', false, '', getenv('WP_ADMIN_PASSWORD') ?: 'Admin-lozinka-12345');
update_option('siteurl', getenv('WP_HOME'));
update_option('home', getenv('WP_HOME'));
update_option('permalink_structure', getenv('WP_PLAIN_PERMALINKS') ? '' : '/%postname%/');
update_option('timezone_string', 'Europe/Belgrade');
wp_set_current_user(get_user_by('login', 'wpadmin')->ID);
$result = activate_plugin('crm-platforma/crm-platforma.php');
if (is_wp_error($result)) {
    fwrite(STDERR, $result->get_error_message() . "\n");
    exit(1);
}
flush_rewrite_rules(true);
echo 'WordPress ' . get_bloginfo('version') . ' (' . DB_NAME . ') na ' . home_url() . "; CRM plugin aktivan\n";
