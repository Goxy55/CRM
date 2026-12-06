<?php
/**
 * Početna strana: pokazatelji i poslednje izmene.
 */

namespace CrmPlatforma;

defined('ABSPATH') || exit;

/**
 * - Ukupno klijenata: svi osim arhiviranih.
 * - Aktivni klijenti: status „Aktivan“.
 * - Novi ovog meseca: kreirani u tekućem kalendarskom mesecu (vreme sajta), osim arhiviranih.
 * - Aktivne saradnje: status „Ugovoreno“ ili „U toku“.
 *
 * @return array{kpis: array<string,int>, recent: array<int,array<string,mixed>>}
 */
function dashboard(Ctx $ctx): array
{
    require_perm($ctx, 'view');
    $month = wp_date('Y-m-01 00:00:00');
    $k = row("SELECT
          SUM(status <> 'archived') AS total,
          SUM(status = 'active') AS active,
          SUM(status <> 'archived' AND created_at >= ?) AS new_this_month
        FROM " . table('clients'), [$month]);
    $collabs = (int) val('SELECT COUNT(*) FROM ' . table('collaborations') . ' WHERE status IN (?)', [ACTIVE_COLLABORATION_STATUSES]);
    $recent = with_responsible(rows('SELECT ' . CLIENT_LIST_SELECT . ' FROM ' . table('clients') . ' c LEFT JOIN ' . table('activities') . " a ON a.id = c.activity_id
        WHERE c.status <> 'archived' ORDER BY c.updated_at DESC, c.id DESC LIMIT 10"));
    return [
        'kpis' => [
            'total' => (int) $k['total'],
            'active' => (int) $k['active'],
            'new_this_month' => (int) $k['new_this_month'],
            'active_collaborations' => $collabs,
        ],
        'recent' => $recent,
    ];
}
