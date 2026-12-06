<?php
/**
 * Evidencija aktivnosti. Zapisi se samo dodaju: u pluginu ne postoji kod koji
 * ih menja ili briše, a okidači u bazi to odbijaju gde hosting to dozvoljava.
 * Ne beležiti lozinke, JMBG ni druge nepotrebne osetljive vrednosti.
 */

namespace CrmPlatforma;

defined('ABSPATH') || exit;

/** @param array<string,mixed> $metadata */
function audit(?int $user_id, string $action, string $entity_type, string|int|null $entity_id, ?int $client_id, string $summary, array $metadata = []): void
{
    insert('audit', [
        'user_id' => $user_id,
        'action' => $action,
        'entity_type' => $entity_type,
        'entity_id' => $entity_id === null ? null : (string) $entity_id,
        'client_id' => $client_id,
        'summary' => $summary,
        'metadata' => $metadata ? wp_json_encode($metadata) : null,
        'created_at' => now(),
    ]);
}

/**
 * Istorija za jednog klijenta (svi sa pravom pregleda) ili cele firme (administrator).
 *
 * @return array{rows: array<int,array<string,mixed>>, total: int}
 */
function list_audit(Ctx $ctx, ?int $client_id = null, int $page = 1, int $per_page = 50): array
{
    if ($client_id) {
        require_perm($ctx, 'view');
    } else {
        require_admin($ctx);
    }
    $where = $client_id ? 'WHERE a.client_id = ?' : 'WHERE 1 = 1';
    $params = $client_id ? [$client_id] : [];
    $total = (int) val('SELECT COUNT(*) FROM ' . table('audit') . " a $where", $params);
    $offset = (max($page, 1) - 1) * $per_page;
    $rows = rows(
        'SELECT a.id, a.created_at, a.user_id, a.action, a.client_id, a.summary, c.display_name AS client_name
         FROM ' . table('audit') . ' a LEFT JOIN ' . table('clients') . " c ON c.id = a.client_id
         $where ORDER BY a.created_at DESC, a.id DESC LIMIT $per_page OFFSET $offset",
        $params,
    );
    foreach ($rows as &$r) {
        $r['user_name'] = $r['user_id'] ? user_name((int) $r['user_id']) : '';
    }
    return ['rows' => $rows, 'total' => $total];
}
