<?php
/**
 * Klijenti: osnovni identitet u crm_clients, podaci po ulozi u zasebnim
 * tabelama (lice, poslovni subjekt, gazdinstvo) i vrste proizvodnje.
 */

namespace CrmPlatforma;

defined('ABSPATH') || exit;

const CLIENT_LIST_SELECT = "c.id, c.type, c.display_name, c.status, a.name AS activity_name, c.municipality, c.phone,
    c.email, c.updated_at, c.responsible_user_id";

function like(string $term): string
{
    return '%' . wpdb()->esc_like($term) . '%';
}

/** Dodaje ime odgovorne osobe (iz WordPress naloga) svakom redu. */
function with_responsible(array $rows): array
{
    foreach ($rows as &$r) {
        $r['responsible_name'] = !empty($r['responsible_user_id']) ? user_name((int) $r['responsible_user_id']) : '';
    }
    return $rows;
}

/**
 * Pretraga i filteri. Svaka reč upita mora se naći u bar jednom polju: naziv,
 * ime i prezime, MB, PIB, BPG, telefon, email, mesto, opština, delatnost ili
 * vrsta proizvodnje. Filteri se kombinuju.
 *
 * @return array{rows: array<int,array<string,mixed>>, total: int, page: int, per_page: int}
 */
function list_clients(Ctx $ctx, array $f = []): array
{
    require_perm($ctx, 'view');
    [$scope, $params] = client_scope($ctx);
    $where = [$scope];
    $terms = array_slice(preg_split('/\s+/', trim((string) ($f['q'] ?? '')), -1, PREG_SPLIT_NO_EMPTY), 0, 8);
    foreach ($terms as $term) {
        $p = like($term);
        $digits = preg_replace('/\D/', '', $term);
        $where[] = '(c.display_name LIKE ? OR c.email LIKE ? OR c.phone LIKE ? OR c.city LIKE ? OR c.municipality LIKE ?
            OR (? <> \'\' AND c.phone_digits LIKE ?) OR a.name LIKE ?
            OR EXISTS (SELECT 1 FROM ' . table('client_person') . ' pd WHERE pd.client_id = c.id AND (pd.first_name LIKE ? OR pd.last_name LIKE ?))
            OR EXISTS (SELECT 1 FROM ' . table('client_business') . ' bd WHERE bd.client_id = c.id
                       AND (bd.company_name LIKE ? OR bd.registration_number LIKE ? OR bd.tax_number LIKE ?))
            OR EXISTS (SELECT 1 FROM ' . table('client_farm') . ' h WHERE h.client_id = c.id AND h.bpg LIKE ?)
            OR EXISTS (SELECT 1 FROM ' . table('client_productions') . ' cp JOIN ' . table('productions') . ' pr ON pr.id = cp.production_id
                       WHERE cp.client_id = c.id AND pr.name LIKE ?))';
        $dl = strlen($digits) >= 3 ? like($digits) : '';
        array_push($params, $p, $p, $p, $p, $p, $dl, $dl, $p, $p, $p, $p, $p, $p, $p, $p);
    }
    if (!empty($f['type']) && in_array($f['type'], CLIENT_TYPES, true)) {
        $where[] = 'c.type = ?';
        $params[] = $f['type'];
    }
    if (!empty($f['status']) && in_array($f['status'], CLIENT_STATUSES, true)) {
        $where[] = 'c.status = ?';
        $params[] = $f['status'];
    } else {
        $where[] = "c.status <> 'archived'";
    }
    if ($id = positive_int($f['activity_id'] ?? '')) {
        $where[] = 'c.activity_id = ?';
        $params[] = $id;
    }
    if ($id = positive_int($f['responsible_user_id'] ?? '')) {
        $where[] = 'c.responsible_user_id = ?';
        $params[] = $id;
    }
    if (!empty($f['municipality'])) {
        $where[] = 'c.municipality LIKE ?';
        $params[] = like((string) $f['municipality']);
    }
    if ($id = positive_int($f['production_id'] ?? '')) {
        $where[] = 'EXISTS (SELECT 1 FROM ' . table('client_productions') . ' cp WHERE cp.client_id = c.id AND cp.production_id = ?)';
        $params[] = $id;
    }
    $jmbg = preg_replace('/\s+/', '', (string) ($f['jmbg'] ?? ''));
    if ($jmbg !== '') {
        require_perm($ctx, 'sensitive');
        if (!jmbg_enabled()) {
            throw invalid(__('Rad sa JMBG-om nije podešen.', 'crm-platforma'));
        }
        if (!is_valid_jmbg($jmbg)) {
            throw invalid(__('JMBG nije ispravan.', 'crm-platforma'));
        }
        $where[] = 'EXISTS (SELECT 1 FROM ' . table('client_person') . ' pd WHERE pd.client_id = c.id AND pd.jmbg_hash = ?)';
        $params[] = jmbg_hash($jmbg);
    }
    $per_page = min(max((int) ($f['per_page'] ?? 50), 1), 200);
    $page = max((int) ($f['page'] ?? 1), 1);
    $from = 'FROM ' . table('clients') . ' c LEFT JOIN ' . table('activities') . ' a ON a.id = c.activity_id WHERE ' . implode(' AND ', $where);
    $total = (int) val("SELECT COUNT(*) $from", $params);
    $offset = ($page - 1) * $per_page;
    $result = with_responsible(rows('SELECT ' . CLIENT_LIST_SELECT . " $from ORDER BY c.display_name, c.id LIMIT $per_page OFFSET $offset", $params));
    if ($jmbg !== '') {
        audit($ctx->user_id, 'client.jmbg_searched', 'client', null, null, 'Pretraga klijenata po JMBG-u', ['results' => $total]);
    }
    return ['rows' => $result, 'total' => $total, 'page' => $page, 'per_page' => $per_page];
}

/** @return array<string,mixed> */
function get_client(Ctx $ctx, int $id): array
{
    require_perm($ctx, 'view');
    $client = row(
        'SELECT c.*, a.name AS activity_name, lp.display_name AS linked_person_name,
                pd.first_name, pd.last_name, pd.jmbg_hash IS NOT NULL AS has_jmbg,
                bd.company_name, bd.registration_number, bd.tax_number, h.bpg
         FROM ' . table('clients') . ' c
         LEFT JOIN ' . table('activities') . ' a ON a.id = c.activity_id
         LEFT JOIN ' . table('clients') . ' lp ON lp.id = c.linked_person_id
         LEFT JOIN ' . table('client_person') . ' pd ON pd.client_id = c.id
         LEFT JOIN ' . table('client_business') . ' bd ON bd.client_id = c.id
         LEFT JOIN ' . table('client_farm') . ' h ON h.client_id = c.id
         WHERE c.id = ? AND ' . client_scope($ctx)[0],
        array_merge([$id], client_scope($ctx)[1]),
    );
    if (!$client) {
        throw not_found(__('Klijent nije pronađen.', 'crm-platforma'));
    }
    $client['has_jmbg'] = (bool) $client['has_jmbg'];
    $client['responsible_name'] = $client['responsible_user_id'] ? user_name((int) $client['responsible_user_id']) : '';
    $client['productions'] = rows(
        'SELECT pr.id, pr.name, cp.is_primary FROM ' . table('client_productions') . ' cp JOIN ' . table('productions') . ' pr ON pr.id = cp.production_id
         WHERE cp.client_id = ? ORDER BY cp.is_primary DESC, pr.sort_order, pr.name',
        [$id],
    );
    $client['linked_clients'] = rows('SELECT id, display_name, type FROM ' . table('clients') . ' WHERE linked_person_id = ? ORDER BY display_name', [$id]);
    return $client;
}

/**
 * Mogući duplikati. Jedinstveni identifikatori (MB, PIB, BPG, JMBG) blokiraju
 * čuvanje; isti email ili telefon je samo upozorenje.
 *
 * @return array<int,array{field: string, blocking: bool, client_id: int, display_name: string}>
 */
function find_duplicates(array $input, ?int $exclude = null): array
{
    $checks = [];
    if (!empty($input['registration_number'])) {
        $checks[] = ['registration_number', true, 'JOIN ' . table('client_business') . ' d ON d.client_id = c.id WHERE d.registration_number = ?', $input['registration_number']];
    }
    if (!empty($input['tax_number'])) {
        $checks[] = ['tax_number', true, 'JOIN ' . table('client_business') . ' d ON d.client_id = c.id WHERE d.tax_number = ?', $input['tax_number']];
    }
    if (!empty($input['bpg'])) {
        $checks[] = ['bpg', true, 'JOIN ' . table('client_farm') . ' d ON d.client_id = c.id WHERE d.bpg = ?', $input['bpg']];
    }
    if (!empty($input['jmbg']) && jmbg_enabled()) {
        $checks[] = ['jmbg', true, 'JOIN ' . table('client_person') . ' d ON d.client_id = c.id WHERE d.jmbg_hash = ?', jmbg_hash($input['jmbg'])];
    }
    if (!empty($input['email'])) {
        $checks[] = ['email', false, 'WHERE c.email = ?', $input['email']];
    }
    $digits = preg_replace('/\D/', '', (string) ($input['phone'] ?? ''));
    if (strlen($digits) >= 6) {
        $checks[] = ['phone', false, 'WHERE c.phone_digits = ?', $digits];
    }
    $matches = [];
    foreach ($checks as [$field, $blocking, $sql, $value]) {
        foreach (rows("SELECT c.id, c.display_name FROM " . table('clients') . " c $sql AND (? IS NULL OR c.id <> ?) ORDER BY c.created_at LIMIT 5", [$value, $exclude, $exclude]) as $r) {
            $matches[] = ['field' => $field, 'blocking' => $blocking, 'client_id' => (int) $r['id'], 'display_name' => $r['display_name']];
        }
    }
    return $matches;
}

function guard_duplicates(array $input, bool $confirmed, ?int $exclude = null, ?Ctx $ctx = null): void
{
    $matches = find_duplicates($input, $exclude);
    // Klijent drugog korisnika se ne otkriva: samo informacija da postoji.
    foreach ($matches as &$m) {
        if ($ctx && !client_visible($ctx, $m['client_id'])) {
            $m = ['field' => $m['field'], 'blocking' => $m['blocking'], 'client_id' => 0, 'display_name' => __('klijent drugog korisnika', 'crm-platforma')];
        }
    }
    unset($m);
    $blocking = array_values(array_filter($matches, static fn($m) => $m['blocking']));
    if ($blocking) {
        throw conflict(__('Klijent sa istim identifikatorom već postoji.', 'crm-platforma'), ['blocking' => true, 'matches' => $blocking]);
    }
    if ($matches && !$confirmed) {
        throw conflict(__('Pronađeni su mogući duplikati. Proverite ih pre čuvanja.', 'crm-platforma'), ['blocking' => false, 'matches' => $matches]);
    }
}

/** Izabrane vrednosti moraju postojati (i biti aktivne kada se tek biraju). */
function check_references(array $input, ?array $before = null): void
{
    if ($input['activity_id'] && !val('SELECT 1 FROM ' . table('activities') . ' WHERE id = ?', [$input['activity_id']])) {
        throw invalid(__('Izabrana delatnost ne postoji.', 'crm-platforma'), ['activity_id' => __('Neispravan izbor.', 'crm-platforma')]);
    }
    $responsible = $input['responsible_user_id'];
    if ($responsible && $responsible !== (int) ($before['responsible_user_id'] ?? 0) && !is_active_staff($responsible)) {
        throw invalid(__('Odgovorna osoba mora biti aktivan korisnik.', 'crm-platforma'), ['responsible_user_id' => __('Neispravan izbor.', 'crm-platforma')]);
    }
    if ($input['linked_person_id']) {
        $type = val('SELECT type FROM ' . table('clients') . ' WHERE id = ?', [$input['linked_person_id']]);
        if ($type !== 'person' || ($before && (int) $before['id'] === $input['linked_person_id'])) {
            throw invalid(__('Povezano lice mora biti klijent tipa fizičko lice.', 'crm-platforma'), ['linked_person_id' => __('Neispravan izbor.', 'crm-platforma')]);
        }
    }
    if ($input['production_ids']) {
        $found = (int) val('SELECT COUNT(*) FROM ' . table('productions') . ' WHERE id IN (?)', [$input['production_ids']]);
        if ($found !== count($input['production_ids'])) {
            throw invalid(__('Izabrana vrsta proizvodnje ne postoji.', 'crm-platforma'));
        }
    }
}

function write_details(int $id, array $input): void
{
    if ($input['first_name'] !== null) {
        exec_sql('INSERT INTO ' . table('client_person') . ' (client_id, first_name, last_name) VALUES (?, ?, ?)
                  ON DUPLICATE KEY UPDATE first_name = VALUES(first_name), last_name = VALUES(last_name)', [$id, $input['first_name'], $input['last_name']]);
        if ($input['jmbg'] !== null) {
            exec_sql('UPDATE ' . table('client_person') . ' SET jmbg_ciphertext = ?, jmbg_hash = ? WHERE client_id = ?', [
                $input['jmbg'] === '' ? null : encrypt_jmbg($input['jmbg']),
                $input['jmbg'] === '' ? null : jmbg_hash($input['jmbg']),
                $id,
            ]);
        }
    } else {
        exec_sql('DELETE FROM ' . table('client_person') . ' WHERE client_id = ?', [$id]);
    }
    if ($input['company_name'] !== null) {
        exec_sql('INSERT INTO ' . table('client_business') . ' (client_id, company_name, registration_number, tax_number) VALUES (?, ?, ?, ?)
                  ON DUPLICATE KEY UPDATE company_name = VALUES(company_name), registration_number = VALUES(registration_number), tax_number = VALUES(tax_number)',
            [$id, $input['company_name'], $input['registration_number'], $input['tax_number']]);
    } else {
        exec_sql('DELETE FROM ' . table('client_business') . ' WHERE client_id = ?', [$id]);
    }
    if ($input['bpg'] !== null) {
        exec_sql('INSERT INTO ' . table('client_farm') . ' (client_id, bpg) VALUES (?, ?) ON DUPLICATE KEY UPDATE bpg = VALUES(bpg)', [$id, $input['bpg']]);
    } else {
        exec_sql('DELETE FROM ' . table('client_farm') . ' WHERE client_id = ?', [$id]);
    }
    exec_sql('DELETE FROM ' . table('client_productions') . ' WHERE client_id = ?', [$id]);
    foreach ($input['production_ids'] as $production) {
        insert('client_productions', ['client_id' => $id, 'production_id' => $production, 'is_primary' => $production === $input['primary_production_id'] ? 1 : 0]);
    }
}

function db_conflict(\Throwable $e): never
{
    if (is_duplicate_key($e)) {
        throw conflict(__('Klijent sa istim identifikatorom već postoji.', 'crm-platforma'), ['blocking' => true, 'matches' => []]);
    }
    if (is_fk_error($e)) {
        throw invalid(__('Izabrana vrednost ne postoji.', 'crm-platforma'));
    }
    throw $e;
}

function check_jmbg_permission(Ctx $ctx, array $input): void
{
    if ($input['jmbg'] !== null && $input['jmbg'] !== '') {
        require_perm($ctx, 'sensitive');
        if (!jmbg_enabled()) {
            throw invalid(__('Rad sa JMBG-om nije podešen.', 'crm-platforma'), ['jmbg' => __('Rad sa JMBG-om nije podešen.', 'crm-platforma')]);
        }
    }
}

/** @param array<string,mixed> $raw */
function create_client(Ctx $ctx, array $raw, bool $confirm_duplicates = false, string $source = 'form'): int
{
    require_perm($ctx, 'create');
    $input = validate_client($raw);
    check_jmbg_permission($ctx, $input);
    // Klijent koga unese korisnik je njegov; vlasnika menjaju supervizor i master.
    if (!$ctx->sees_all()) {
        $input['responsible_user_id'] = $ctx->user_id;
    }
    return tx(static fn() => insert_client($ctx, $input, $confirm_duplicates, $source));
}

/** Upis normalizovanog zapisa unutar postojeće transakcije (koristi ga i uvoz). */
function insert_client(Ctx $ctx, array $input, bool $confirm_duplicates, string $source = 'form'): int
{
    guard_duplicates($input, $confirm_duplicates, null, $ctx);
    check_references($input);
    try {
        $id = insert('clients', [
            'type' => $input['type'], 'display_name' => $input['display_name'], 'status' => $input['status'],
            'activity_id' => $input['activity_id'], 'responsible_user_id' => $input['responsible_user_id'],
            'linked_person_id' => $input['linked_person_id'], 'phone' => $input['phone'], 'phone_digits' => $input['phone_digits'],
            'email' => $input['email'], 'address' => $input['address'], 'city' => $input['city'], 'municipality' => $input['municipality'],
            'first_contact_date' => $input['first_contact_date'], 'note' => $input['note'], 'created_by' => $ctx->user_id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        write_details($id, $input);
    } catch (DbError $e) {
        db_conflict($e);
    }
    audit($ctx->user_id, 'client.created', 'client', $id, $id,
        sprintf('Kreiran klijent „%s“%s', $input['display_name'], $source === 'import' ? ' (uvoz)' : ''),
        ['type' => $input['type'], 'status' => $input['status'], 'source' => $source]);
    return $id;
}

const TRACKED_CLIENT_FIELDS = [
    'type' => 'tip klijenta', 'display_name' => 'naziv', 'first_name' => 'ime', 'last_name' => 'prezime',
    'company_name' => 'naziv firme', 'registration_number' => 'matični broj', 'tax_number' => 'PIB', 'bpg' => 'BPG',
    'phone' => 'telefon', 'email' => 'email', 'address' => 'adresa', 'city' => 'mesto', 'municipality' => 'opština',
    'activity_id' => 'delatnost', 'linked_person_id' => 'povezano lice', 'first_contact_date' => 'datum prvog kontakta', 'note' => 'napomena',
];

function update_client(Ctx $ctx, int $id, array $raw, bool $confirm_duplicates = false): void
{
    require_perm($ctx, 'edit');
    $input = validate_client($raw);
    check_jmbg_permission($ctx, $input);
    $before = get_client($ctx, $id);
    if (!$ctx->sees_all()) {
        $input['responsible_user_id'] = $before['responsible_user_id'] ? (int) $before['responsible_user_id'] : null;
    }
    if ($before['has_jmbg'] && $input['jmbg'] === '' && !$ctx->can('sensitive')) {
        throw invalid(__('Ova izmena bi uklonila JMBG, za šta je potrebna posebna dozvola.', 'crm-platforma'));
    }
    tx(static function () use ($ctx, $id, $input, $before, $confirm_duplicates) {
        guard_duplicates($input, $confirm_duplicates, $id, $ctx);
        check_references($input, $before);
        try {
            exec_sql('UPDATE ' . table('clients') . ' SET type = ?, display_name = ?, status = ?, activity_id = ?, responsible_user_id = ?,
                      linked_person_id = ?, phone = ?, phone_digits = ?, email = ?, address = ?, city = ?, municipality = ?,
                      first_contact_date = ?, note = ?, updated_at = ? WHERE id = ?', [
                $input['type'], $input['display_name'], $input['status'], $input['activity_id'], $input['responsible_user_id'],
                $input['linked_person_id'], $input['phone'], $input['phone_digits'], $input['email'], $input['address'], $input['city'],
                $input['municipality'], $input['first_contact_date'], $input['note'], now(), $id,
            ]);
            write_details($id, $input);
        } catch (DbError $e) {
            db_conflict($e);
        }
        $changed = [];
        foreach (TRACKED_CLIENT_FIELDS as $key => $label) {
            if ((string) ($before[$key] ?? '') !== (string) ($input[$key] ?? '')) {
                $changed[] = $label;
            }
        }
        $old = implode(',', array_map(static fn($p) => $p['id'] . ($p['is_primary'] ? '*' : ''), $before['productions']));
        $new = array_map(static fn($p) => $p . ($p === $input['primary_production_id'] ? '*' : ''), $input['production_ids']);
        $oldList = explode(',', $old);
        sort($oldList);
        sort($new);
        if (implode(',', array_filter($oldList)) !== implode(',', $new)) {
            $changed[] = 'vrste proizvodnje';
        }
        if ($input['jmbg'] !== null && ($before['has_jmbg'] || $input['jmbg'] !== '')) {
            $changed[] = 'JMBG';
        }
        if ($changed) {
            audit($ctx->user_id, 'client.updated', 'client', $id, $id, 'Izmenjeni podaci klijenta: ' . implode(', ', $changed), ['fields' => $changed]);
        }
        $labels = client_status_labels();
        if ($before['status'] !== $input['status']) {
            audit($ctx->user_id, 'client.status_changed', 'client', $id, $id,
                "Status klijenta: {$labels[$before['status']]} → {$labels[$input['status']]}", ['from' => $before['status'], 'to' => $input['status']]);
        }
        if ((int) $before['responsible_user_id'] !== (int) $input['responsible_user_id']) {
            audit($ctx->user_id, 'client.responsible_changed', 'client', $id, $id,
                'Promenjen vlasnik klijenta: ' . ($before['responsible_name'] ?: 'niko') . ' → ' . ($input['responsible_user_id'] ? user_name($input['responsible_user_id']) : 'niko'),
                ['from' => $before['responsible_user_id'], 'to' => $input['responsible_user_id']]);
        }
    });
}

function set_client_status(Ctx $ctx, int $id, string $status): void
{
    require_perm($ctx, 'edit');
    if (!in_array($status, CLIENT_STATUSES, true)) {
        throw invalid(__('Nepoznat status.', 'crm-platforma'));
    }
    $before = get_client($ctx, $id);
    if ($before['status'] === $status) {
        return;
    }
    tx(static function () use ($ctx, $id, $status, $before) {
        exec_sql('UPDATE ' . table('clients') . ' SET status = ?, updated_at = ? WHERE id = ?', [$status, now(), $id]);
        $labels = client_status_labels();
        audit($ctx->user_id, 'client.status_changed', 'client', $id, $id,
            "Status klijenta: {$labels[$before['status']]} → {$labels[$status]}", ['from' => $before['status'], 'to' => $status]);
    });
}

/** Pun JMBG, samo uz posebnu dozvolu; svaki pristup se evidentira. */
function reveal_jmbg(Ctx $ctx, int $id): string
{
    require_perm($ctx, 'sensitive');
    get_client($ctx, $id);
    $stored = val('SELECT jmbg_ciphertext FROM ' . table('client_person') . ' WHERE client_id = ?', [$id]);
    if (!$stored) {
        throw not_found(__('JMBG nije upisan za ovog klijenta.', 'crm-platforma'));
    }
    audit($ctx->user_id, 'client.jmbg_viewed', 'client', $id, $id, 'Prikazan pun JMBG klijenta');
    return decrypt_jmbg((string) $stored);
}

/** @return array<int,array{id: int, name: string}> */
function client_options(Ctx $ctx, ?string $type = null): array
{
    require_perm($ctx, 'view');
    [$scope, $params] = client_scope($ctx);
    $rows = rows("SELECT c.id, c.display_name AS name FROM " . table('clients') . " c WHERE c.status <> 'archived' AND (? IS NULL OR c.type = ?) AND $scope ORDER BY c.display_name LIMIT 2000", array_merge([$type, $type], $params));
    return array_map(static fn($r) => ['id' => (int) $r['id'], 'name' => $r['name']], $rows);
}
