<?php
/**
 * Integracioni testovi plugina nad pravim WordPress-om i MariaDB/MySQL bazom.
 * Pre testova se baza WP_TEST_DB_NAME (podrazumevano wp_test) briše i instalira iznova,
 * pa je nikada ne usmeravajte na bazu sa stvarnim podacima.
 *
 *   WP_DIR=/putanja/do/wordpressa vendor/bin/phpunit
 */

$dir = getenv('WP_DIR') ?: exit("Postavite WP_DIR (folder pripremljen sa dev/setup.sh).\n");
putenv('WP_DB_NAME=' . (getenv('WP_TEST_DB_NAME') ?: 'wp_test'));
putenv('WP_HOME=http://localhost:3999');
putenv('CRM_JMBG_KEYS=1');
$mail = sys_get_temp_dir() . '/crm-test-mail-' . getmypid();
putenv("CRM_MAIL_DIR=$mail");
define('CRM_TEST_MAIL_DIR', $mail);

passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../dev/install.php'), $code);
if ($code !== 0) {
    exit("Instalacija WordPress-a za testove nije uspela.\n");
}
$_SERVER['HTTP_HOST'] = 'localhost:3999';
$_SERVER['SERVER_NAME'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REQUEST_METHOD'] = 'GET';
require $dir . '/wp-load.php';
require __DIR__ . '/helpers.php';
