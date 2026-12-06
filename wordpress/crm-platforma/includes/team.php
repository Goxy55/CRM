<?php
/**
 * Pregled tima (supervizor i master): po zaposlenom broj klijenata, aktivni
 * projekti, otvoreni zadaci i ugovorene vrednosti; prenos klijenata.
 */

namespace CrmPlatforma;

defined('ABSPATH') || exit;

/** @return array<int,array<string,mixed>> */
function team_overview(Ctx $ctx): array
{
    require_supervisor($ctx);
    $today = wp_date('Y-m-d');
    $people = list_members($ctx, 'staff');
    $clients = array_column(rows('SELECT responsible_user_id AS id, COUNT(*) AS n FROM ' . table('clients') . " WHERE status <> 'archived' GROUP BY responsible_user_id"), 'n', 'id');
    $tasks = [];
    foreach (rows('SELECT assignee_id AS id, COUNT(*) AS open_tasks, SUM(due_date < ?) AS overdue FROM ' . table('tasks') . " WHERE status IN ('open', 'in_progress') GROUP BY assignee_id", [$today]) as $t) {
        $tasks[$t['id']] = $t;
    }
    // Projekat pripada osobi odgovornoj za projekat, a ako nije određena, vlasniku klijenta.
    $projects = [];
    foreach (rows("SELECT COALESCE(k.responsible_user_id, c.responsible_user_id) AS id, k.currency,
            SUM(k.status IN ('contracted', 'in_progress')) AS active,
            SUM(CASE WHEN k.status IN ('contracted', 'in_progress') THEN k.contract_value END) AS active_value,
            SUM(CASE WHEN k.status = 'completed' THEN k.contract_value END) AS done_value
        FROM " . table('collaborations') . ' k JOIN ' . table('clients') . ' c ON c.id = k.client_id GROUP BY id, k.currency') as $p) {
        $projects[$p['id']][] = $p;
    }
    foreach ($people as &$m) {
        $id = (int) $m['user_id'];
        $m['clients'] = (int) ($clients[$id] ?? 0);
        $m['open_tasks'] = (int) ($tasks[$id]['open_tasks'] ?? 0);
        $m['overdue_tasks'] = (int) ($tasks[$id]['overdue'] ?? 0);
        $m['active_projects'] = array_sum(array_map(static fn($p) => (int) $p['active'], $projects[$id] ?? []));
        $m['active_value'] = implode('; ', array_filter(array_map(static fn($p) => $p['active_value'] !== null ? format_money($p['active_value'], $p['currency']) : '', $projects[$id] ?? [])));
        $m['done_value'] = implode('; ', array_filter(array_map(static fn($p) => $p['done_value'] !== null ? format_money($p['done_value'], $p['currency']) : '', $projects[$id] ?? [])));
    }
    return $people;
}

/** Svi klijenti jednog zaposlenog (i njegovi otvoreni projekti) prelaze na drugog. */
function reassign_clients(Ctx $ctx, int $from, int $to, bool $with_projects = true): int
{
    require_supervisor($ctx);
    if ($from === $to) {
        throw invalid(__('Izaberite dve različite osobe.', 'crm-platforma'));
    }
    if (!is_active_staff($to)) {
        throw invalid(__('Klijenti se mogu preneti samo na aktivnog zaposlenog.', 'crm-platforma'));
    }
    return tx(static function () use ($ctx, $from, $to, $with_projects) {
        $ids = array_map('intval', array_column(rows('SELECT id FROM ' . table('clients') . ' WHERE responsible_user_id = ? FOR UPDATE', [$from]), 'id'));
        if ($ids) {
            exec_sql('UPDATE ' . table('clients') . ' SET responsible_user_id = ?, updated_at = ? WHERE id IN (?)', [$to, now(), $ids]);
        }
        $summary = 'Promenjen vlasnik klijenta: ' . user_name($from) . ' → ' . user_name($to) . ' (prenos klijenata)';
        foreach ($ids as $id) {
            audit($ctx->user_id, 'client.responsible_changed', 'client', $id, $id, $summary, ['from' => $from, 'to' => $to]);
        }
        if ($with_projects) {
            exec_sql('UPDATE ' . table('collaborations') . " SET responsible_user_id = ?, updated_at = ? WHERE responsible_user_id = ? AND status NOT IN ('completed', 'cancelled')", [$to, now(), $from]);
        }
        audit($ctx->user_id, 'team.reassigned', 'member', $from, null, sprintf('Preneto %d klijenata sa %s na %s', count($ids), user_name($from), user_name($to)));
        return count($ids);
    });
}
