<?php
/**
 * Plugin Name:       CRM platforma
 * Description:       Evidencija klijenata, saradnji, korisnika i izveštaja za jednu firmu. Aplikacija radi na adresi /crm sajta.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      8.1
 * Author:            CRM platforma
 * License:           GPL-2.0-or-later
 * Text Domain:       crm-platforma
 * Domain Path:       /languages
 */

defined('ABSPATH') || exit;

define('CRM_PLATFORMA_VERSION', '1.0.0');
define('CRM_PLATFORMA_FILE', __FILE__);
define('CRM_PLATFORMA_DIR', plugin_dir_path(__FILE__));

foreach ([
    'core', 'domain', 'schema', 'context', 'audit', 'crypto', 'validation', 'settings', 'clients',
    'collaborations', 'catalog', 'users', 'tasks', 'team', 'portal', 'dashboard', 'reports', 'exports', 'import', 'ui', 'router', 'admin',
] as $crm_file) {
    require_once CRM_PLATFORMA_DIR . "includes/{$crm_file}.php";
}

register_activation_hook(__FILE__, 'CrmPlatforma\\activate');
register_deactivation_hook(__FILE__, 'CrmPlatforma\\deactivate');
add_action('plugins_loaded', 'CrmPlatforma\\boot');
