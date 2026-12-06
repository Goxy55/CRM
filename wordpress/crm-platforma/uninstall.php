<?php
/**
 * Brisanje plugina. CRM podaci se brišu samo ako je administrator to izričito
 * uključio u Podešavanja → CRM platforma; inače ostaju u bazi.
 */

defined('WP_UNINSTALL_PLUGIN') || exit;

if (!get_option('crm_platforma_delete_data_on_uninstall')) {
    return;
}

global $wpdb;
foreach (['update', 'delete'] as $event) {
    $wpdb->query("DROP TRIGGER IF EXISTS `{$wpdb->prefix}crm_audit_no_{$event}`");
}
foreach (['audit', 'documents', 'document_requests', 'messages', 'tasks', 'collaborations', 'client_productions', 'client_farm', 'client_business', 'client_person', 'clients',
    'services', 'productions', 'activities', 'invitations', 'login_attempts', 'members'] as $table) {
    if ($table === 'clients') {
        $wpdb->query("ALTER TABLE `{$wpdb->prefix}crm_members` DROP FOREIGN KEY crm_members_client");
    }
    $wpdb->query("DROP TABLE IF EXISTS `{$wpdb->prefix}crm_{$table}`");
}
foreach (['crm_platforma_db_version', 'crm_platforma_settings', 'crm_platforma_signup_token', 'crm_platforma_delete_data_on_uninstall'] as $option) {
    delete_option($option);
}
delete_metadata('user', 0, 'crm_last_login', '', true);
// Dokumenti klijenata u zaštićenom folderu.
$uploads = wp_upload_dir();
$dir = $uploads['basedir'] . '/crm-private';
if (is_dir($dir)) {
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($dir);
}
remove_role('crm_member');
