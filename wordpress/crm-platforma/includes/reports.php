<?php
/**
 * Izveštaji nad evidencijom klijenata i projekata, sa filterima.
 */

namespace CrmPlatforma;

defined('ABSPATH') || exit;

const REPORT_KEYS = ['total', 'by_municipality', 'by_activity', 'by_production', 'active_clients', 'by_service', 'new_by_month', 'by_responsible', 'revenue'];

/** @return array<string,string> */
function report_titles(): array
{
    return [
        'total' => __('Ukupan broj klijenata', 'crm-platforma'),
        'by_municipality' => __('Klijenti po opštinama', 'crm-platforma'),
        'by_activity' => __('Klijenti po delatnostima', 'crm-platforma'),
        'by_production' => __('Klijenti po vrsti proizvodnje', 'crm-platforma'),
        'active_clients' => __('Aktivni klijenti', 'crm-platforma'),
        'by_service' => __('Klijenti po vrstama usluga', 'crm-platforma'),
        'new_by_month' => __('Novi klijenti po mesecima', 'crm-platforma'),
        'by_responsible' => __('Klijenti po odgovornoj osobi', 'crm-platforma'),
        'revenue' => __('Prihodi po odgovornoj osobi', 'crm-platforma'),
    ];
}

/** @return array{from: string, to: string, status: string, activity_id: ?int, responsible_user_id: ?int} */
function report_filters(array $in): array
{
    $from = (string) ($in['from'] ?? '');
    $to = (string) ($in['to'] ?? '');
    foreach (['from' => $from, 'to' => $to] as $value) {
        if ($value !== '' && !valid_date($value)) {
            throw invalid(__('Neispravan datum u periodu.', 'crm-platforma'));
        }
    }
    if ($from !== '' && $to !== '' && $from > $to) {
        throw invalid(__('Početak perioda je posle kraja.', 'crm-platforma'));
    }
    $status = (string) ($in['status'] ?? '');
    if ($status !== '' && !in_array($status, CLIENT_STATUSES, true)) {
        throw invalid(__('Nepoznat status.', 'crm-platforma'));
    }
    return [
        'from' => $from,
        'to' => $to,
        'status' => $status,
        'activity_id' => positive_int($in['activity_id'] ?? ''),
        'responsible_user_id' => positive_int($in['responsible_user_id'] ?? ''),
    ];
}

/**
 * Klijenti obuhvaćeni filterima, kao izvedena tabela `s`. Period se odnosi na
 * datum prvog kontakta, a ako on nije unet, na datum unosa klijenta.
 * Arhivirani ulaze samo kada se izričito traži status „Arhiviran“.
 *
 * @return array{0: string, 1: array<int,mixed>}
 */
function scoped(array $f): array
{
    [$scope, $params] = $f['scope'];
    $sql = '(SELECT c.*, COALESCE(c.first_contact_date, DATE(c.created_at)) AS ref_date FROM ' . table('clients') . " c WHERE $scope";
    if ($f['status'] !== '') {
        $sql .= ' AND c.status = ?';
        $params[] = $f['status'];
    } else {
        $sql .= " AND c.status <> 'archived'";
    }
    if ($f['activity_id']) {
        $sql .= ' AND c.activity_id = ?';
        $params[] = $f['activity_id'];
    }
    if ($f['responsible_user_id']) {
        $sql .= ' AND c.responsible_user_id = ?';
        $params[] = $f['responsible_user_id'];
    }
    if ($f['from'] !== '' && empty($f['period_on_projects'])) {
        $sql .= ' AND COALESCE(c.first_contact_date, DATE(c.created_at)) >= ?';
        $params[] = $f['from'];
    }
    if ($f['to'] !== '' && empty($f['period_on_projects'])) {
        $sql .= ' AND COALESCE(c.first_contact_date, DATE(c.created_at)) <= ?';
        $params[] = $f['to'];
    }
    return [$sql . ') s', $params];
}

function grouped(array $f, string $label_sql, string $joins = '', string $order = 'clients DESC, label'): array
{
    [$from, $params] = scoped($f);
    return array_map(
        static fn($r) => ['label' => $r['label'], 'clients' => (int) $r['clients']],
        rows("SELECT $label_sql AS label, COUNT(DISTINCT s.id) AS clients FROM $from $joins GROUP BY label ORDER BY $order", $params),
    );
}

function distinct_clients(array $f, string $joins = ''): int
{
    [$from, $params] = scoped($f);
    return (int) val("SELECT COUNT(DISTINCT s.id) FROM $from $joins", $params);
}

/**
 * @return array{key: string, title: string, columns: array<int,array{key: string, label: string, numeric?: bool}>,
 *   rows: array<int,array<string,mixed>>, total: ?array<string,mixed>, note: string, chart: bool, filters: array<string,mixed>}
 */
function run_report(Ctx $ctx, string $key, array $in = []): array
{
    require_perm($ctx, 'view');
    if (!in_array($key, REPORT_KEYS, true)) {
        throw invalid(__('Nepoznat izveštaj.', 'crm-platforma'));
    }
    $f = report_filters($in);
    if ($key === 'active_clients') {
        $f['status'] = 'active';
    }
    // Korisnik vidi izveštaje samo za svoje klijente.
    $f['scope'] = client_scope($ctx);
    $f['period_on_projects'] = $key === 'revenue';
    $count = ['key' => 'clients', 'label' => __('Broj klijenata', 'crm-platforma'), 'numeric' => true];
    $named = static fn(string $label) => [['key' => 'label', 'label' => $label], $count];
    $all = distinct_clients($f);
    $report = ['key' => $key, 'title' => report_titles()[$key], 'filters' => $f, 'note' => '', 'chart' => true,
        'total' => ['label' => __('Ukupno', 'crm-platforma'), 'clients' => $all]];
    switch ($key) {
        case 'total':
            $by_type = array_column(grouped($f, 's.type'), 'clients', 'label');
            $report['columns'] = $named(__('Tip klijenta', 'crm-platforma'));
            $report['rows'] = array_map(static fn($t) => ['label' => client_type_labels()[$t], 'clients' => $by_type[$t] ?? 0], CLIENT_TYPES);
            break;
        case 'by_municipality':
            $report['columns'] = $named(__('Opština', 'crm-platforma'));
            $report['rows'] = grouped($f, "COALESCE(NULLIF(TRIM(s.municipality), ''), 'Nije uneto')");
            break;
        case 'by_activity':
            $report['columns'] = $named(__('Delatnost', 'crm-platforma'));
            $report['rows'] = grouped($f, "COALESCE(a.name, 'Nije uneto')", 'LEFT JOIN ' . table('activities') . ' a ON a.id = s.activity_id');
            break;
        case 'by_production':
            $report['columns'] = $named(__('Vrsta proizvodnje', 'crm-platforma'));
            $report['rows'] = grouped($f, 'pr.name', 'JOIN ' . table('client_productions') . ' cp ON cp.client_id = s.id JOIN ' . table('productions') . ' pr ON pr.id = cp.production_id');
            $report['total'] = ['label' => __('Jedinstvenih klijenata sa proizvodnjom', 'crm-platforma'),
                'clients' => distinct_clients($f, 'JOIN ' . table('client_productions') . ' cp ON cp.client_id = s.id')];
            $report['note'] = __('Klijent sa više vrsta proizvodnje prikazan je u svakoj od njih, pa zbir redova može biti veći od broja jedinstvenih klijenata.', 'crm-platforma');
            break;
        case 'by_service':
            [$from, $params] = scoped($f);
            $join = 'JOIN ' . table('collaborations') . " k ON k.client_id = s.id AND k.status <> 'cancelled'";
            $report['columns'] = [...$named(__('Usluga', 'crm-platforma')), ['key' => 'collaborations', 'label' => __('Broj projekata', 'crm-platforma'), 'numeric' => true]];
            $report['rows'] = array_map(static fn($r) => ['label' => $r['label'], 'clients' => (int) $r['clients'], 'collaborations' => (int) $r['collaborations']],
                rows("SELECT sv.name AS label, COUNT(DISTINCT s.id) AS clients, COUNT(k.id) AS collaborations FROM $from $join
                      JOIN " . table('services') . ' sv ON sv.id = k.service_id GROUP BY sv.id, sv.name ORDER BY clients DESC, label', $params));
            $report['total'] = ['label' => __('Jedinstvenih klijenata sa projektom', 'crm-platforma'), 'clients' => distinct_clients($f, $join),
                'collaborations' => array_sum(array_column($report['rows'], 'collaborations'))];
            $report['note'] = __('Otkazani projekti se ne računaju. Klijent sa više usluga prikazan je u svakoj od njih.', 'crm-platforma');
            break;
        case 'new_by_month':
            $report['columns'] = $named(__('Mesec', 'crm-platforma'));
            $report['rows'] = grouped($f, "DATE_FORMAT(s.ref_date, '%Y-%m')", '', 'label');
            $report['note'] = __('Mesec se određuje po datumu prvog kontakta, a ako nije unet, po datumu unosa klijenta.', 'crm-platforma');
            break;
        case 'by_responsible':
            $report['columns'] = $named(__('Odgovorna osoba', 'crm-platforma'));
            $rows = grouped($f, 's.responsible_user_id', '', 'clients DESC');
            foreach ($rows as &$r) {
                $r['label'] = $r['label'] ? user_name((int) $r['label']) : __('Nije dodeljeno', 'crm-platforma');
            }
            usort($rows, static fn($a, $b) => [$b['clients'], $a['label']] <=> [$a['clients'], $b['label']]);
            $report['rows'] = $rows;
            break;
        case 'revenue':
            [$from, $params] = scoped($f);
            $period = '';
            if ($f['from'] !== '') {
                $period .= ' AND COALESCE(k.start_date, DATE(k.created_at)) >= ?';
                $params[] = $f['from'];
            }
            if ($f['to'] !== '') {
                $period .= ' AND COALESCE(k.start_date, DATE(k.created_at)) <= ?';
                $params[] = $f['to'];
            }
            $report['chart'] = false;
            $report['columns'] = [
                ['key' => 'label', 'label' => __('Odgovorna osoba', 'crm-platforma')], ['key' => 'currency', 'label' => __('Valuta', 'crm-platforma')],
                ['key' => 'active_count', 'label' => __('Aktivni projekti', 'crm-platforma'), 'numeric' => true],
                ['key' => 'active_value', 'label' => __('Ugovoreno (aktivni)', 'crm-platforma'), 'numeric' => true],
                ['key' => 'done_count', 'label' => __('Završeni projekti', 'crm-platforma'), 'numeric' => true],
                ['key' => 'done_value', 'label' => __('Ugovoreno (završeni)', 'crm-platforma'), 'numeric' => true],
            ];
            $rows = rows("SELECT COALESCE(k.responsible_user_id, s.responsible_user_id) AS person, k.currency,
                    SUM(k.status IN ('contracted', 'in_progress')) AS active_count,
                    SUM(CASE WHEN k.status IN ('contracted', 'in_progress') THEN k.contract_value END) AS active_value,
                    SUM(k.status = 'completed') AS done_count,
                    SUM(CASE WHEN k.status = 'completed' THEN k.contract_value END) AS done_value
                FROM $from JOIN " . table('collaborations') . " k ON k.client_id = s.id
                WHERE k.status IN ('contracted', 'in_progress', 'completed') $period
                GROUP BY person, k.currency", $params);
            $report['rows'] = array_map(static fn($r) => [
                'label' => $r['person'] ? user_name((int) $r['person']) : __('Nije dodeljeno', 'crm-platforma'), 'currency' => $r['currency'],
                'active_count' => (int) $r['active_count'], 'active_value' => format_amount($r['active_value']),
                'done_count' => (int) $r['done_count'], 'done_value' => format_amount($r['done_value']),
            ], $rows);
            usort($report['rows'], static fn($a, $b) => [$a['label'], $a['currency']] <=> [$b['label'], $b['currency']]);
            $report['total'] = null;
            $report['note'] = __('Prihod je zbir ugovorenih vrednosti projekata (bez fakturisanja i naplate), po valuti. Period se odnosi na datum početka projekta. Odgovorna osoba je osoba odgovorna za projekat, a ako nije određena, vlasnik klijenta.', 'crm-platforma');
            break;
        case 'active_clients':
            [$from, $params] = scoped($f);
            $report['chart'] = false;
            $report['columns'] = [
                ['key' => 'name', 'label' => __('Klijent', 'crm-platforma')], ['key' => 'type', 'label' => __('Tip', 'crm-platforma')],
                ['key' => 'municipality', 'label' => __('Opština', 'crm-platforma')], ['key' => 'activity', 'label' => __('Delatnost', 'crm-platforma')],
                ['key' => 'responsible', 'label' => __('Odgovorna osoba', 'crm-platforma')], ['key' => 'phone', 'label' => __('Telefon', 'crm-platforma')],
                ['key' => 'email', 'label' => __('Email', 'crm-platforma')],
            ];
            $report['rows'] = array_map(static fn($r) => [
                'name' => $r['display_name'], 'type' => client_type_labels()[$r['type']], 'municipality' => $r['municipality'],
                'activity' => $r['activity'], 'responsible' => $r['responsible_user_id'] ? user_name((int) $r['responsible_user_id']) : '',
                'phone' => $r['phone'], 'email' => $r['email'],
            ], rows("SELECT s.display_name, s.type, s.municipality, a.name AS activity, s.responsible_user_id, s.phone, s.email
                     FROM $from LEFT JOIN " . table('activities') . ' a ON a.id = s.activity_id ORDER BY s.display_name LIMIT 5000', $params));
            $report['total'] = ['name' => __('Ukupno aktivnih klijenata', 'crm-platforma'), 'type' => (string) count($report['rows'])];
            break;
    }
    return $report;
}

/** Opis filtera za zaglavlje izveštaja. */
function describe_filters(array $f): string
{
    $parts = [];
    if ($f['from'] !== '' || $f['to'] !== '') {
        $parts[] = sprintf(__('Period: %s – %s', 'crm-platforma'), $f['from'] !== '' ? format_date($f['from']) : '…', $f['to'] !== '' ? format_date($f['to']) : '…');
    }
    if ($f['status'] !== '') {
        $parts[] = __('Status:', 'crm-platforma') . ' ' . client_status_labels()[$f['status']];
    }
    if ($f['activity_id']) {
        $parts[] = __('Delatnost:', 'crm-platforma') . ' ' . (string) val('SELECT name FROM ' . table('activities') . ' WHERE id = ?', [$f['activity_id']]);
    }
    if ($f['responsible_user_id']) {
        $parts[] = __('Odgovorna osoba:', 'crm-platforma') . ' ' . user_name($f['responsible_user_id']);
    }
    return $parts ? implode(' · ', $parts) : __('Bez filtera (svi klijenti osim arhiviranih)', 'crm-platforma');
}

/** Izvoz izveštaja: traži dozvolu za izvoz i ostavlja trag u evidenciji. */
function export_report(Ctx $ctx, string $key, array $in, string $format): array
{
    require_perm($ctx, 'export');
    if (!in_array($format, ['xlsx', 'pdf'], true)) {
        throw invalid(__('Nepoznat format.', 'crm-platforma'));
    }
    $report = run_report($ctx, $key, $in);
    $meta = ['org' => get_settings()['name'], 'filters' => describe_filters($report['filters']), 'generated' => wp_date('d.m.Y. H:i')];
    $data = $format === 'xlsx' ? report_xlsx($report, $meta) : report_pdf($report, $meta);
    audit($ctx->user_id, 'report.exported', 'report', $key, null, sprintf('Izvezen izveštaj „%s“ (%s)', $report['title'], strtoupper($format)),
        ['format' => $format, 'rows' => count($report['rows'])]);
    return ['data' => $data, 'filename' => 'izvestaj-' . str_replace('_', '-', $key) . '-' . wp_date('Y-m-d') . '.' . $format,
        'type' => $format === 'xlsx' ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'application/pdf'];
}
