<?php
/**
 * Katalog usluga i šifarnici (delatnosti, vrste proizvodnje). Stavke se ne
 * brišu: deaktivirana stavka ostaje na postojećim zapisima.
 */

namespace CrmPlatforma;

defined('ABSPATH') || exit;

/** @return array<int,array<string,mixed>> */
function list_services(): array
{
    return rows('SELECT s.*, (SELECT COUNT(*) FROM ' . table('collaborations') . ' k WHERE k.service_id = s.id) AS collaborations
                 FROM ' . table('services') . ' s ORDER BY s.active DESC, s.name');
}

function service_input(array $in): array
{
    $e = [];
    $name = text_field($in, 'name', 160, $e);
    if ($name === '') {
        $e['name'] = __('Unesite naziv usluge.', 'crm-platforma');
    }
    $data = ['name' => $name, 'description' => nil(text_field($in, 'description', 1000, $e)), 'category' => nil(text_field($in, 'category', 120, $e))];
    if ($e) {
        throw invalid(__('Proverite označena polja.', 'crm-platforma'), $e);
    }
    return $data;
}

function save_service(Ctx $ctx, ?int $id, array $raw): int
{
    require_admin($ctx);
    $data = service_input($raw);
    try {
        if ($id) {
            if (!exec_sql('UPDATE ' . table('services') . ' SET name = ?, description = ?, category = ?, updated_at = ? WHERE id = ?',
                [$data['name'], $data['description'], $data['category'], now(), $id]) && !val('SELECT 1 FROM ' . table('services') . ' WHERE id = ?', [$id])) {
                throw not_found(__('Usluga nije pronađena.', 'crm-platforma'));
            }
            audit($ctx->user_id, 'service.updated', 'service', $id, null, "Izmenjena usluga „{$data['name']}“");
            return $id;
        }
        $id = insert('services', $data + ['created_at' => now(), 'updated_at' => now()]);
        audit($ctx->user_id, 'service.created', 'service', $id, null, "Dodata usluga „{$data['name']}“");
        return $id;
    } catch (DbError $e) {
        if (is_duplicate_key($e)) {
            throw conflict(__('Usluga sa tim nazivom već postoji.', 'crm-platforma'));
        }
        throw $e;
    }
}

function set_service_active(Ctx $ctx, int $id, bool $active): void
{
    require_admin($ctx);
    $name = val('SELECT name FROM ' . table('services') . ' WHERE id = ?', [$id]);
    if ($name === null) {
        throw not_found(__('Usluga nije pronađena.', 'crm-platforma'));
    }
    exec_sql('UPDATE ' . table('services') . ' SET active = ?, updated_at = ? WHERE id = ?', [$active, now(), $id]);
    audit($ctx->user_id, $active ? 'service.activated' : 'service.deactivated', 'service', $id, null, ($active ? 'Aktivirana' : 'Deaktivirana') . " usluga „{$name}“");
}

const LOOKUPS = [
    'activity' => ['table' => 'activities', 'label' => 'Delatnost'],
    'production' => ['table' => 'productions', 'label' => 'Vrsta proizvodnje'],
];

/** @return array<int,array<string,mixed>> */
function list_lookup(string $kind): array
{
    $table = LOOKUPS[$kind]['table'] ?? throw invalid('Nepoznat šifarnik.');
    return rows('SELECT id, name, active FROM ' . table($table) . ' ORDER BY ' . ($kind === 'production' ? 'sort_order, name' : 'name'));
}

function save_lookup(Ctx $ctx, string $kind, ?int $id, ?string $name, ?bool $active = null): int
{
    require_admin($ctx);
    $def = LOOKUPS[$kind] ?? throw invalid('Nepoznat šifarnik.');
    if ($name !== null) {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 120) {
            throw invalid(__('Unesite naziv (najviše 120 znakova).', 'crm-platforma'));
        }
    }
    try {
        if (!$id) {
            if ($name === null) {
                throw invalid(__('Unesite naziv.', 'crm-platforma'));
            }
            $id = insert($def['table'], ['name' => $name, 'created_at' => now(), 'updated_at' => now()]);
            audit($ctx->user_id, 'lookup.created', $kind, $id, null, "{$def['label']}: dodato „{$name}“");
            return $id;
        }
        $current = row('SELECT name FROM ' . table($def['table']) . ' WHERE id = ?', [$id]) ?? throw not_found(__('Stavka nije pronađena.', 'crm-platforma'));
        exec_sql('UPDATE ' . table($def['table']) . ' SET name = COALESCE(?, name), active = COALESCE(?, active), updated_at = ? WHERE id = ?', [$name, $active, now(), $id]);
        $suffix = $active === null ? '' : ($active ? ' (aktivirano)' : ' (deaktivirano)');
        audit($ctx->user_id, 'lookup.updated', $kind, $id, null, "{$def['label']}: izmenjeno „" . ($name ?? $current['name']) . "“$suffix");
        return $id;
    } catch (DbError $e) {
        if (is_duplicate_key($e)) {
            throw conflict(sprintf(__('%s sa tim nazivom već postoji.', 'crm-platforma'), $def['label']));
        }
        throw $e;
    }
}

/** Šifarnici za formulare i filtere. */
function lookups(): array
{
    $members = rows('SELECT user_id, status FROM ' . table('members') . " WHERE status <> 'pending' AND role IN ('master', 'supervisor', 'user')");
    $people = array_map(static fn($m) => ['id' => (int) $m['user_id'], 'name' => user_name((int) $m['user_id']), 'active' => $m['status'] === 'active'], $members);
    usort($people, static fn($a, $b) => strcoll($a['name'], $b['name']));
    return [
        'activities' => list_lookup('activity'),
        'productions' => list_lookup('production'),
        'services' => rows('SELECT id, name, active FROM ' . table('services') . ' ORDER BY name'),
        'members' => $people,
        'currency' => get_settings()['currency'],
    ];
}
