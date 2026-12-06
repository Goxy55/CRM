<?php
/**
 * Podešavanja firme: naziv, podrazumevana valuta i logo.
 */

namespace CrmPlatforma;

defined('ABSPATH') || exit;

const SETTINGS_OPTION = 'crm_platforma_settings';

/** @return array{name: string, currency: string, logo_url: string, logo_attachment: int} */
function get_settings(): array
{
    $s = (array) get_option(SETTINGS_OPTION, []);
    return [
        'name' => (string) ($s['name'] ?? get_bloginfo('name')),
        'currency' => (string) ($s['currency'] ?? 'RSD'),
        'logo_url' => (string) ($s['logo_url'] ?? ''),
        'logo_attachment' => (int) ($s['logo_attachment'] ?? 0),
    ];
}

function save_settings(array $settings): void
{
    update_option(SETTINGS_OPTION, $settings, true);
}

function update_organization(Ctx $ctx, array $in): void
{
    require_admin($ctx);
    $e = [];
    $name = text_field($in, 'name', 120, $e);
    if (mb_strlen($name) < 2) {
        $e['name'] = __('Unesite naziv firme.', 'crm-platforma');
    }
    $currency = strtoupper(text_field($in, 'currency', 3, $e));
    if (!preg_match('/^[A-Z]{3}$/', $currency)) {
        $e['currency'] = __('Valuta je troslovna oznaka.', 'crm-platforma');
    }
    if ($e) {
        throw invalid(__('Proverite označena polja.', 'crm-platforma'), $e);
    }
    $settings = get_settings();
    save_settings(['name' => $name, 'currency' => $currency] + $settings);
    audit($ctx->user_id, 'settings.updated', 'settings', null, null, 'Izmenjena podešavanja firme');
}

const LOGO_MAX_BYTES = 262144;

/** Tip slike se utvrđuje iz sadržaja; dozvoljeni su PNG, JPEG i WebP (SVG nije). */
function image_mime(string $path): ?string
{
    $head = (string) file_get_contents($path, false, null, 0, 12);
    if (str_starts_with($head, "\x89PNG\r\n\x1a\n")) {
        return 'image/png';
    }
    if (str_starts_with($head, "\xff\xd8\xff")) {
        return 'image/jpeg';
    }
    if (substr($head, 0, 4) === 'RIFF' && substr($head, 8, 4) === 'WEBP') {
        return 'image/webp';
    }
    return null;
}

/** @param array<string,mixed>|null $file Unos iz $_FILES, ili null za uklanjanje. */
function set_logo(Ctx $ctx, ?array $file): void
{
    require_admin($ctx);
    $settings = get_settings();
    if ($file === null) {
        if ($settings['logo_attachment']) {
            wp_delete_attachment($settings['logo_attachment'], true);
        }
        save_settings(['logo_url' => '', 'logo_attachment' => 0] + $settings);
        audit($ctx->user_id, 'settings.logo_removed', 'settings', null, null, 'Uklonjen logo firme');
        return;
    }
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
        throw invalid(__('Izaberite sliku.', 'crm-platforma'));
    }
    if ((int) $file['size'] > LOGO_MAX_BYTES) {
        throw invalid(__('Logo može imati najviše 256 KB.', 'crm-platforma'));
    }
    $mime = image_mime($file['tmp_name']);
    if (!$mime) {
        throw invalid(__('Logo mora biti PNG, JPEG ili WebP slika.', 'crm-platforma'));
    }
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $extension = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$mime];
    $file['name'] = 'crm-logo.' . $extension;
    $file['type'] = $mime;
    $_FILES['crm_logo'] = $file;
    $attachment = media_handle_upload('crm_logo', 0, [], ['test_form' => false, 'mimes' => [$extension => $mime]]);
    if (is_wp_error($attachment)) {
        throw invalid($attachment->get_error_message());
    }
    if ($settings['logo_attachment']) {
        wp_delete_attachment($settings['logo_attachment'], true);
    }
    save_settings(['logo_url' => (string) wp_get_attachment_url($attachment), 'logo_attachment' => (int) $attachment] + $settings);
    audit($ctx->user_id, 'settings.logo_changed', 'settings', null, null, 'Postavljen logo firme');
}
