<?php
/**
 * Zadaci. Supervizor i master dodeljuju zadatke bilo kom zaposlenom;
 * korisnik pravi zadatke samo sebi i vidi zadatke koji su mu dodeljeni ili
 * koje je sam napravio.
 */

namespace CrmPlatforma;

defined('ABSPATH') || exit;

function task_select(): string
{
    return 'SELECT t.*, c.display_name AS client_name, k.title AS collaboration_title FROM ' . table('tasks') . ' t
            LEFT JOIN ' . table('clients') . ' c ON c.id = t.client_id
            LEFT JOIN ' . table('collaborations') . ' k ON k.id = t.collaboration_id';
}

/** @return array{0: string, 1: array<int,mixed>} */
function task_scope(Ctx $ctx): array
{
    return $ctx->sees_all() ? ['1 = 1', []] : ['(t.assignee_id = ? OR t.created_by = ?)', [$ctx->user_id, $ctx->user_id]];
}

function with_task_people(array $rows): array
{
    foreach ($rows as &$r) {
        $r['assignee_name'] = user_name((int) $r['assignee_id']);
        $r['creator_name'] = user_name((int) $r['created_by']);
        $r['overdue'] = in_array($r['status'], ['open', 'in_progress'], true) && $r['due_date'] && $r['due_date'] < wp_date('Y-m-d');
    }
    return $rows;
}

/**
 * Filteri: status ('' = otvoreni i u toku, 'all' = svi), assignee_id, client_id, collaboration_id, q.
 *
 * @return array<int,array<string,mixed>>
 */
function list_tasks(Ctx $ctx, array $f = []): array
{
    require_perm($ctx, 'view');
    [$scope, $params] = task_scope($ctx);
    $where = [$scope];
    $status = (string) ($f['status'] ?? '');
    if ($status === '') {
        $where[] = "t.status IN ('open', 'in_progress')";
    } elseif (in_array($status, TASK_STATUSES, true)) {
        $where[] = 't.status = ?';
        $params[] = $status;
    }
    if ($id = positive_int($f['assignee_id'] ?? '')) {
        $where[] = 't.assignee_id = ?';
        $params[] = $id;
    }
    if ($id = positive_int($f['client_id'] ?? '')) {
        $where[] = 't.client_id = ?';
        $params[] = $id;
    }
    if ($id = positive_int($f['collaboration_id'] ?? '')) {
        $where[] = 't.collaboration_id = ?';
        $params[] = $id;
    }
    if (!empty($f['q'])) {
        $where[] = '(t.title LIKE ? OR c.display_name LIKE ?)';
        array_push($params, like((string) $f['q']), like((string) $f['q']));
    }
    return with_task_people(rows(task_select() . ' WHERE ' . implode(' AND ', $where) . "
        ORDER BY FIELD(t.status, 'in_progress', 'open', 'done', 'cancelled'), t.due_date IS NULL, t.due_date, FIELD(t.priority, 'high', 'normal', 'low'), t.id DESC LIMIT 500", $params));
}

function get_task(Ctx $ctx, int $id): array
{
    require_perm($ctx, 'view');
    [$scope, $params] = task_scope($ctx);
    $task = row(task_select() . " WHERE t.id = ? AND $scope", array_merge([$id], $params));
    if (!$task) {
        throw not_found(__('Zadatak nije pronađen.', 'crm-platforma'));
    }
    return with_task_people([$task])[0];
}

/** @return array<string,mixed> */
function validate_task(array $in): array
{
    $e = [];
    $title = text_field($in, 'title', 200, $e);
    if ($title === '') {
        $e['title'] = __('Unesite naziv zadatka.', 'crm-platforma');
    }
    $description = text_field($in, 'description', 4000, $e);
    $due = text_field($in, 'due_date', 10, $e);
    if ($due !== '' && !valid_date($due)) {
        $e['due_date'] = __('Neispravan datum.', 'crm-platforma');
    }
    $priority = (string) ($in['priority'] ?? 'normal');
    if (!in_array($priority, TASK_PRIORITIES, true)) {
        $e['priority'] = __('Nepoznat prioritet.', 'crm-platforma');
    }
    $status = (string) ($in['status'] ?? 'open');
    if (!in_array($status, TASK_STATUSES, true)) {
        $e['status'] = __('Nepoznat status.', 'crm-platforma');
    }
    $assignee = id_field($in, 'assignee_id', $e);
    $client = id_field($in, 'client_id', $e);
    $collaboration = id_field($in, 'collaboration_id', $e);
    if ($e) {
        throw invalid(__('Proverite označena polja.', 'crm-platforma'), $e);
    }
    return ['title' => $title, 'description' => nil($description), 'due_date' => nil($due), 'priority' => $priority, 'status' => $status,
        'assignee_id' => $assignee, 'client_id' => $client, 'collaboration_id' => $collaboration];
}

function check_task_references(Ctx $ctx, array &$input, ?array $before = null): void
{
    if (!$ctx->sees_all()) {
        // Korisnik pravi zadatke samo sebi i ne prebacuje ih drugima.
        $input['assignee_id'] = $before ? (int) $before['assignee_id'] : $ctx->user_id;
    }
    if (!$input['assignee_id'] || ((int) ($before['assignee_id'] ?? 0) !== $input['assignee_id'] && !is_active_staff($input['assignee_id']))) {
        throw invalid(__('Izaberite izvršioca među aktivnim zaposlenima.', 'crm-platforma'), ['assignee_id' => __('Neispravan izbor.', 'crm-platforma')]);
    }
    if ($input['collaboration_id']) {
        $k = row('SELECT client_id FROM ' . table('collaborations') . ' WHERE id = ?', [$input['collaboration_id']]);
        if (!$k || ($input['client_id'] && (int) $k['client_id'] !== $input['client_id'])) {
            throw invalid(__('Projekat ne pripada izabranom klijentu.', 'crm-platforma'), ['collaboration_id' => __('Neispravan izbor.', 'crm-platforma')]);
        }
        $input['client_id'] = (int) $k['client_id'];
        if ((int) ($before['collaboration_id'] ?? 0) !== $input['collaboration_id']) {
            get_collaboration($ctx, $input['collaboration_id']);
        }
    }
    if ($input['client_id'] && (int) ($before['client_id'] ?? 0) !== $input['client_id'] && !client_visible($ctx, $input['client_id'])) {
        throw invalid(__('Izabrani klijent nije dostupan.', 'crm-platforma'), ['client_id' => __('Neispravan izbor.', 'crm-platforma')]);
    }
}

function notify_assignee(Ctx $ctx, int $task_id, array $input): void
{
    if ($input['assignee_id'] === $ctx->user_id) {
        return;
    }
    $user = get_userdata($input['assignee_id']);
    if ($user) {
        wp_mail($user->user_email, 'CRM — dodeljen vam je zadatak: ' . $input['title'],
            "{$ctx->name} vam je dodelio/la zadatak „{$input['title']}“" . ($input['due_date'] ? ' (rok ' . format_date($input['due_date']) . ')' : '') . ".\n\n" . url("zadaci/$task_id") . "\n");
    }
}

function create_task(Ctx $ctx, array $raw): int
{
    require_perm($ctx, 'create');
    $input = validate_task($raw);
    $input['status'] = $input['status'] === 'done' ? 'open' : $input['status'];
    check_task_references($ctx, $input);
    $id = tx(static function () use ($ctx, $input) {
        $id = insert('tasks', $input + ['created_by' => $ctx->user_id, 'created_at' => now(), 'updated_at' => now()]);
        audit($ctx->user_id, 'task.created', 'task', $id, $input['client_id'],
            "Kreiran zadatak „{$input['title']}“ za " . user_name($input['assignee_id']));
        return $id;
    });
    notify_assignee($ctx, $id, $input);
    return $id;
}

/** Izmena: autor, supervizor ili master; izvršilac menja samo status (set_task_status). */
function update_task(Ctx $ctx, int $id, array $raw): void
{
    require_perm($ctx, 'edit');
    $before = get_task($ctx, $id);
    if (!$ctx->sees_all() && (int) $before['created_by'] !== $ctx->user_id) {
        throw forbidden(__('Zadatak menja onaj ko ga je dodelio; vi menjate njegov status.', 'crm-platforma'));
    }
    $input = validate_task($raw);
    check_task_references($ctx, $input, $before);
    tx(static function () use ($ctx, $id, $input, $before) {
        exec_sql('UPDATE ' . table('tasks') . ' SET title = ?, description = ?, due_date = ?, priority = ?, status = ?, assignee_id = ?, client_id = ?,
                  collaboration_id = ?, completed_at = ?, updated_at = ? WHERE id = ?', [
            $input['title'], $input['description'], $input['due_date'], $input['priority'], $input['status'], $input['assignee_id'], $input['client_id'],
            $input['collaboration_id'], $input['status'] === 'done' ? ($before['completed_at'] ?: now()) : null, now(), $id,
        ]);
        $changes = [];
        foreach (['title' => 'naziv', 'description' => 'opis', 'due_date' => 'rok', 'priority' => 'prioritet', 'client_id' => 'klijent', 'collaboration_id' => 'projekat'] as $key => $label) {
            if ((string) ($before[$key] ?? '') !== (string) ($input[$key] ?? '')) {
                $changes[] = $label;
            }
        }
        if ((int) $before['assignee_id'] !== $input['assignee_id']) {
            $changes[] = 'izvršilac: ' . user_name($input['assignee_id']);
        }
        if ($before['status'] !== $input['status']) {
            $changes[] = 'status: ' . task_status_labels()[$input['status']];
        }
        if ($changes) {
            audit($ctx->user_id, 'task.updated', 'task', $id, $input['client_id'], "Izmenjen zadatak „{$input['title']}“: " . implode(', ', $changes));
        }
    });
    if ((int) $before['assignee_id'] !== $input['assignee_id']) {
        notify_assignee($ctx, $id, $input);
    }
}

function set_task_status(Ctx $ctx, int $id, string $status): void
{
    require_perm($ctx, 'view');
    if (!in_array($status, TASK_STATUSES, true)) {
        throw invalid(__('Nepoznat status.', 'crm-platforma'));
    }
    $task = get_task($ctx, $id);
    if ($task['status'] === $status) {
        return;
    }
    exec_sql('UPDATE ' . table('tasks') . ' SET status = ?, completed_at = ?, updated_at = ? WHERE id = ?',
        [$status, $status === 'done' ? now() : null, now(), $id]);
    $l = task_status_labels();
    audit($ctx->user_id, 'task.status_changed', 'task', $id, $task['client_id'] ? (int) $task['client_id'] : null,
        "Status zadatka „{$task['title']}“: {$l[$task['status']]} → {$l[$status]}");
}
