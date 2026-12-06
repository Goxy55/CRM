<?php
// Samo za razvoj i testove (mu-plugin): poruke se upisuju u fajlove umesto slanja.
add_filter('pre_wp_mail', static function ($null, $atts) {
    $dir = getenv('CRM_MAIL_DIR') ?: sys_get_temp_dir() . '/crm-mail';
    if (!is_dir($dir)) {
        mkdir($dir, 0700, true);
    }
    file_put_contents($dir . '/' . microtime(true) . '-' . wp_generate_password(6, false) . '.json', wp_json_encode($atts));
    return true;
}, 10, 2);
