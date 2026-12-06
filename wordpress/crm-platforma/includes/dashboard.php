<?php
/**
 * Početna strana zaposlenih: pokazatelji i poslednje izmene, u okviru onoga
 * što uloga vidi (korisnik: svoje; supervizor i master: sve).
 */

namespace CrmPlatforma;

defined('ABSPATH') || exit;

/**
 * - Klijenti: svi vidljivi osim arhiviranih.
 * - Aktivni klijenti: status „Aktivan“.
 * - Novi ovog meseca: kreirani u tekućem kalendarskom mesecu (vreme sajta), osim arhiviranih.
 * - Aktivni projekti: status „Ugovoreno“ ili „U toku“.
 * - Otvoreni zadaci: dodeljeni meni, status „Otvoren“ ili „U toku“.
 * - Nepročitane poruke klijenata za vidljive klijente.
 *
 * @return array{kpis: array<string,int>, recent: array<int,array<string,mixed>>, revenue: array<int,array<string,mixed>>}
 */
function dashboard(Ctx $ctx): array
{
    require_perm($ctx, 'view');
    [$scope, $params] = client_scope($ctx);
    [$kscope, $kparams] = collaboration_scope($ctx);
    $month = wp_date('Y-m-01 00:00:00');
    $k = row("SELECT
          COALESCE(SUM(c.status <> 'archived'), 0) AS total,
          COALESCE(SUM(c.status = 'active'), 0) AS active,
          COALESCE(SUM(c.status <> 'archived' AND c.created_at >= ?), 0) AS new_this_month
        FROM " . table('clients') . " c WHERE $scope", array_merge([$month], $params));
    $projects = (int) val('SELECT COUNT(*) FROM ' . table('collaborations') . ' k JOIN ' . table('clients') . " c ON c.id = k.client_id
        WHERE k.status IN (?) AND $kscope", array_merge([ACTIVE_COLLABORATION_STATUSES], $kparams));
    $tasks = (int) val('SELECT COUNT(*) FROM ' . table('tasks') . " WHERE assignee_id = ? AND status IN ('open', 'in_progress')", [$ctx->user_id]);
    $overdue = (int) val('SELECT COUNT(*) FROM ' . table('tasks') . " WHERE assignee_id = ? AND status IN ('open', 'in_progress') AND due_date < ?", [$ctx->user_id, wp_date('Y-m-d')]);
    $unread = (int) val('SELECT COUNT(*) FROM ' . table('messages') . ' m JOIN ' . table('clients') . " c ON c.id = m.client_id
        WHERE m.author_side = 'client' AND m.read_at IS NULL AND $scope", $params);
    $submitted = (int) val('SELECT COUNT(*) FROM ' . table('document_requests') . ' r JOIN ' . table('clients') . " c ON c.id = r.client_id
        WHERE r.status = 'submitted' AND $scope", $params);
    $recent = with_responsible(rows('SELECT ' . CLIENT_LIST_SELECT . ' FROM ' . table('clients') . ' c LEFT JOIN ' . table('activities') . " a ON a.id = c.activity_id
        WHERE c.status <> 'archived' AND $scope ORDER BY c.updated_at DESC, c.id DESC LIMIT 10", $params));
    // Ugovorene vrednosti aktivnih projekata, po valuti.
    $revenue = rows('SELECT k.currency, COUNT(*) AS projects, SUM(k.contract_value) AS value FROM ' . table('collaborations') . ' k
        JOIN ' . table('clients') . " c ON c.id = k.client_id WHERE k.status IN (?) AND k.contract_value IS NOT NULL AND $kscope
        GROUP BY k.currency ORDER BY k.currency", array_merge([ACTIVE_COLLABORATION_STATUSES], $kparams));
    return [
        'kpis' => [
            'total' => (int) $k['total'],
            'active' => (int) $k['active'],
            'new_this_month' => (int) $k['new_this_month'],
            'active_collaborations' => $projects,
            'open_tasks' => $tasks,
            'overdue_tasks' => $overdue,
            'unread_messages' => $unread,
            'submitted_documents' => $submitted,
        ],
        'recent' => $recent,
        'revenue' => $revenue,
    ];
}
