<?php
/**
 * Projekti (u bazi: collaborations): neograničen broj po klijentu, vezane za uslugu iz kataloga.
 */

namespace CrmPlatforma;

defined('ABSPATH') || exit;

function collaboration_select(): string
{
    return 'SELECT k.*, c.display_name AS client_name, s.name AS service_name
            FROM ' . table('collaborations') . ' k
            JOIN ' . table('clients') . ' c ON c.id = k.client_id
            JOIN ' . table('services') . ' s ON s.id = k.service_id';
}

/** @return array<int,array<string,mixed>> */
function list_collaborations(Ctx $ctx, array $f = []): array
{
    require_perm($ctx, 'view');
    [$scope, $params] = collaboration_scope($ctx);
    $where = [$scope];
    if (isset($f['client_id'])) {
        $where[] = 'k.client_id = ?';
        $params[] = (int) $f['client_id'];
    }
    if (!empty($f['status']) && in_array($f['status'], COLLABORATION_STATUSES, true)) {
        $where[] = 'k.status = ?';
        $params[] = $f['status'];
    }
    if ($id = positive_int($f['service_id'] ?? '')) {
        $where[] = 'k.service_id = ?';
        $params[] = $id;
    }
    if ($id = positive_int($f['responsible_user_id'] ?? '')) {
        $where[] = 'k.responsible_user_id = ?';
        $params[] = $id;
    }
    if (!empty($f['q'])) {
        $where[] = '(k.title LIKE ? OR c.display_name LIKE ?)';
        array_push($params, like((string) $f['q']), like((string) $f['q']));
    }
    return with_responsible(rows(collaboration_select() . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY k.updated_at DESC LIMIT 500', $params));
}

/** @return array<string,mixed> */
function get_collaboration(Ctx $ctx, int $id): array
{
    require_perm($ctx, 'view');
    [$scope, $params] = collaboration_scope($ctx);
    $k = row(collaboration_select() . " WHERE k.id = ? AND $scope", array_merge([$id], $params));
    if (!$k) {
        throw not_found(__('Projekat nije pronađen.', 'crm-platforma'));
    }
    $k['responsible_name'] = $k['responsible_user_id'] ? user_name((int) $k['responsible_user_id']) : '';
    return $k;
}

function check_collaboration_references(Ctx $ctx, array $input, ?array $before = null): void
{
    if (!$before && !client_visible($ctx, $input['client_id'])) {
        throw invalid(__('Izabrani klijent ne postoji.', 'crm-platforma'), ['client_id' => __('Neispravan izbor.', 'crm-platforma')]);
    }
    $service = row('SELECT active FROM ' . table('services') . ' WHERE id = ?', [$input['service_id']]);
    if (!$service) {
        throw invalid(__('Izabrana usluga ne postoji.', 'crm-platforma'), ['service_id' => __('Neispravan izbor.', 'crm-platforma')]);
    }
    // Deaktivirana usluga ostaje na postojećim projektima, ali se ne bira za nove.
    if (!$service['active'] && (int) ($before['service_id'] ?? 0) !== $input['service_id']) {
        throw invalid(__('Izabrana usluga je deaktivirana.', 'crm-platforma'), ['service_id' => __('Usluga je deaktivirana.', 'crm-platforma')]);
    }
    $responsible = $input['responsible_user_id'];
    if ($responsible && $responsible !== (int) ($before['responsible_user_id'] ?? 0) && !is_active_staff($responsible)) {
        throw invalid(__('Odgovorna osoba mora biti aktivan korisnik.', 'crm-platforma'), ['responsible_user_id' => __('Neispravan izbor.', 'crm-platforma')]);
    }
}

function touch_client(int $client_id): void
{
    exec_sql('UPDATE ' . table('clients') . ' SET updated_at = ? WHERE id = ?', [now(), $client_id]);
}

function create_collaboration(Ctx $ctx, array $raw): int
{
    require_perm($ctx, 'create');
    $input = validate_collaboration($raw);
    // Korisnik vodi projekte za sebe; odgovornu osobu biraju supervizor i master.
    if (!$ctx->sees_all()) {
        $input['responsible_user_id'] = $ctx->user_id;
    }
    return tx(static function () use ($ctx, $input) {
        check_collaboration_references($ctx, $input);
        $id = insert('collaborations', $input + ['created_by' => $ctx->user_id, 'created_at' => now(), 'updated_at' => now()]);
        touch_client($input['client_id']);
        audit($ctx->user_id, 'collaboration.created', 'collaboration', $id, $input['client_id'], "Kreiran projekat „{$input['title']}“",
            ['status' => $input['status'], 'service_id' => $input['service_id']]);
        return $id;
    });
}

const TRACKED_COLLABORATION_FIELDS = [
    'service_id' => 'usluga', 'title' => 'naziv', 'description' => 'opis', 'start_date' => 'datum početka',
    'planned_end_date' => 'planirani završetak', 'contract_value' => 'ugovorena vrednost', 'currency' => 'valuta',
    'responsible_user_id' => 'odgovorna osoba', 'note' => 'napomena',
];

function update_collaboration(Ctx $ctx, int $id, array $raw): void
{
    require_perm($ctx, 'edit');
    $input = validate_collaboration($raw);
    $before = get_collaboration($ctx, $id);
    if ($input['client_id'] !== (int) $before['client_id']) {
        throw invalid(__('Projekat se ne može prebaciti na drugog klijenta.', 'crm-platforma'));
    }
    if (!$ctx->sees_all()) {
        $input['responsible_user_id'] = $before['responsible_user_id'] ? (int) $before['responsible_user_id'] : null;
    }
    tx(static function () use ($ctx, $id, $input, $before) {
        check_collaboration_references($ctx, $input, $before);
        exec_sql('UPDATE ' . table('collaborations') . ' SET service_id = ?, title = ?, description = ?, start_date = ?, planned_end_date = ?,
                  status = ?, contract_value = ?, currency = ?, responsible_user_id = ?, note = ?, updated_at = ? WHERE id = ?', [
            $input['service_id'], $input['title'], $input['description'], $input['start_date'], $input['planned_end_date'],
            $input['status'], $input['contract_value'], $input['currency'], $input['responsible_user_id'], $input['note'], now(), $id,
        ]);
        touch_client($input['client_id']);
        $changed = [];
        foreach (TRACKED_COLLABORATION_FIELDS as $key => $label) {
            $old = $before[$key];
            $new = $input[$key];
            $same = $key === 'contract_value' ? ($old === null && $new === null) || ($old !== null && $new !== null && bccomp_safe($old, $new))
                : (string) ($old ?? '') === (string) ($new ?? '');
            if (!$same) {
                $changed[] = $label;
            }
        }
        $client = (int) $before['client_id'];
        if ($changed) {
            audit($ctx->user_id, 'collaboration.updated', 'collaboration', $id, $client,
                "Izmenjen projekat „{$input['title']}“: " . implode(', ', $changed), ['fields' => $changed]);
        }
        if ($before['status'] !== $input['status']) {
            $l = collaboration_status_labels();
            audit($ctx->user_id, 'collaboration.status_changed', 'collaboration', $id, $client,
                "Status projekta „{$input['title']}“: {$l[$before['status']]} → {$l[$input['status']]}", ['from' => $before['status'], 'to' => $input['status']]);
        }
    });
}

/** Poređenje dva decimalna zapisa bez float-a („50000.00“ i „50000“ su isti). */
function bccomp_safe(string $a, string $b): bool
{
    $norm = static function (string $v): string {
        [$int, $dec] = array_pad(explode('.', $v, 2), 2, '');
        return ltrim($int, '0') . '.' . str_pad(rtrim($dec, '0'), 2, '0');
    };
    return $norm($a) === $norm($b);
}

function set_collaboration_status(Ctx $ctx, int $id, string $status): void
{
    require_perm($ctx, 'edit');
    if (!in_array($status, COLLABORATION_STATUSES, true)) {
        throw invalid(__('Nepoznat status.', 'crm-platforma'));
    }
    $before = get_collaboration($ctx, $id);
    if ($before['status'] === $status) {
        return;
    }
    tx(static function () use ($ctx, $id, $status, $before) {
        exec_sql('UPDATE ' . table('collaborations') . ' SET status = ?, updated_at = ? WHERE id = ?', [$status, now(), $id]);
        touch_client((int) $before['client_id']);
        $l = collaboration_status_labels();
        audit($ctx->user_id, 'collaboration.status_changed', 'collaboration', $id, (int) $before['client_id'],
            "Status projekta „{$before['title']}“: {$l[$before['status']]} → {$l[$status]}", ['from' => $before['status'], 'to' => $status]);
    });
}
