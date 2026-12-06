<?php

namespace CrmTests;

use PHPUnit\Framework\TestCase;

use function CrmPlatforma\{create_client, create_collaboration, exec_sql, export_report, list_audit, lookups, parse_xlsx, run_report, save_service, set_client_status, table};

use const CrmPlatforma\REPORT_KEYS;

final class ReportsTest extends TestCase
{
    private static \CrmPlatforma\Ctx $member;

    public static function setUpBeforeClass(): void
    {
        // Izveštaji broje sve klijente, pa ova klasa kreće od prazne evidencije.
        exec_sql('DELETE FROM ' . table('members') . " WHERE role = 'client'");
        foreach (['documents', 'document_requests', 'messages', 'tasks', 'collaborations', 'client_productions', 'client_farm', 'client_business', 'client_person'] as $t) {
            exec_sql('DELETE FROM ' . table($t));
        }
        exec_sql('DELETE FROM ' . table('invitations') . ' WHERE client_id IS NOT NULL');
        exec_sql('UPDATE ' . table('clients') . ' SET linked_person_id = NULL');
        exec_sql('DELETE FROM ' . table('clients'));
        self::$member = member(['can_export' => 0]);
        $l = lookups();
        $production = fn($n) => (int) array_values(array_filter($l['productions'], fn($p) => $p['name'] === $n))[0]['id'];
        $activity = fn($n) => (int) array_values(array_filter($l['activities'], fn($p) => $p['name'] === $n))[0]['id'];
        $accounting = save_service(admin(), null, ['name' => 'Izveštaj knjigovodstvo ' . unique()]);
        $ipard = save_service(admin(), null, ['name' => 'Izveštaj IPARD ' . unique()]);
        $collab = fn($client, $service, $status = 'in_progress') => create_collaboration(admin(), ['client_id' => $client, 'service_id' => $service, 'title' => 'Saradnja', 'status' => $status, 'currency' => 'RSD']);
        $farm1 = create_client(admin(), person(['type' => 'farm', 'first_name' => 'Čedomir', 'last_name' => 'Žikić', 'status' => 'active', 'municipality' => 'Šid', 'activity_id' => $activity('Poljoprivreda'),
            'first_contact_date' => '2026-01-10', 'responsible_user_id' => self::$member->user_id, 'production_ids' => [$production('Ratarstvo'), $production('Stočarstvo')], 'primary_production_id' => $production('Ratarstvo')]));
        $farm2 = create_client(admin(), person(['type' => 'farm', 'status' => 'active', 'municipality' => 'Šid', 'activity_id' => $activity('Poljoprivreda'), 'first_contact_date' => '2026-01-20', 'production_ids' => [$production('Ratarstvo')]]));
        $firm = create_client(admin(), company(['status' => 'active', 'municipality' => 'Ruma', 'activity_id' => $activity('Trgovina'), 'first_contact_date' => '2026-02-05', 'responsible_user_id' => self::$member->user_id]));
        create_client(admin(), person(['status' => 'potential', 'first_contact_date' => '2026-02-15']));
        create_client(admin(), person(['status' => 'contacted', 'municipality' => 'Ruma', 'first_contact_date' => '2025-12-01']));
        $archived = create_client(admin(), company(['municipality' => 'Šid', 'first_contact_date' => '2026-01-05']));
        set_client_status(admin(), $archived, 'archived');
        $collab($farm1, $ipard);
        $collab($farm1, $accounting);
        $collab($farm1, $accounting, 'completed');
        $collab($farm2, $ipard);
        $collab($firm, $accounting, 'cancelled');
    }

    private static function by_label(array $rows): array
    {
        return array_column($rows, 'clients', 'label');
    }

    public function test_svih_osam_izvestaja_racuna_iz_stvarnih_podataka(): void
    {
        $total = run_report(admin(), 'total');
        $this->assertSame(['Fizičko lice' => 2, 'Poljoprivredno gazdinstvo' => 2, 'Preduzetnik' => 0, 'Privredno društvo' => 1], self::by_label($total['rows']));
        $this->assertSame(5, $total['total']['clients']);
        // Pri istom broju redosled je abecedni (kolacija baze: Š se svrstava uz S).
        $this->assertSame(['Ruma' => 2, 'Šid' => 2, 'Nije uneto' => 1], self::by_label(run_report(admin(), 'by_municipality')['rows']));
        $this->assertSame(['Nije uneto' => 2, 'Poljoprivreda' => 2, 'Trgovina' => 1], self::by_label(run_report(admin(), 'by_activity')['rows']));
        $this->assertSame(['2025-12' => 1, '2026-01' => 2, '2026-02' => 2], self::by_label(run_report(admin(), 'new_by_month')['rows']));
        $this->assertSame(['Nije dodeljeno' => 3, self::$member->name => 2], self::by_label(run_report(admin(), 'by_responsible')['rows']));
        $active = run_report(admin(), 'active_clients');
        $this->assertCount(3, $active['rows']);
        $farm = array_values(array_filter($active['rows'], fn($r) => $r['name'] === 'Čedomir Žikić'))[0];
        $this->assertSame(['Poljoprivredno gazdinstvo', 'Šid', self::$member->name], [$farm['type'], $farm['municipality'], $farm['responsible']]);
    }

    public function test_klijent_sa_vise_proizvodnji_ne_uvecava_jedinstveni_broj(): void
    {
        $r = run_report(admin(), 'by_production');
        $this->assertSame(['Ratarstvo' => 2, 'Stočarstvo' => 1], self::by_label($r['rows']));
        $this->assertSame(['label' => 'Jedinstvenih klijenata sa proizvodnjom', 'clients' => 2], $r['total']);
    }

    public function test_po_uslugama_bez_otkazanih_i_klijent_jednom_po_usluzi(): void
    {
        $r = run_report(admin(), 'by_service');
        $rows = array_map(fn($x) => [preg_replace('/ \w{8}$/', '', $x['label']), $x['clients'], $x['collaborations']], $r['rows']);
        $this->assertSame([['Izveštaj IPARD', 2, 2], ['Izveštaj knjigovodstvo', 1, 2]], $rows);
        $this->assertSame([2, 4], [$r['total']['clients'], $r['total']['collaborations']]);
    }

    public function test_period_i_filteri_suzavaju_rezultat(): void
    {
        $count = fn(array $f) => run_report(admin(), 'total', $f)['total']['clients'];
        $this->assertSame(2, $count(['from' => '2026-01-01', 'to' => '2026-01-31']));
        $this->assertSame(2, $count(['from' => '2026-02-01']));
        $this->assertSame(3, $count(['status' => 'active']));
        $this->assertSame(1, $count(['status' => 'archived']));
        $this->assertSame([['label' => 'Ruma', 'clients' => 1], ['label' => 'Šid', 'clients' => 1]],
            run_report(admin(), 'by_municipality', ['responsible_user_id' => self::$member->user_id])['rows']);
        foreach ([['from' => '2026-03-01', 'to' => '2026-01-01'], ['from' => "1'; DROP TABLE x;--"], ['status' => 'nepostojeci']] as $bad) {
            $this->assertSame('invalid', outcome(fn() => run_report(admin(), 'total', $bad)));
        }
        $this->assertSame('invalid', outcome(fn() => run_report(admin(), 'nepostojeci')));
    }

    public function test_izvoz_u_excel_sadrzi_iste_podatke(): void
    {
        $file = export_report(admin(), 'by_municipality', [], 'xlsx');
        $this->assertMatchesRegularExpression('/^izvestaj-by-municipality-\d{4}-\d{2}-\d{2}\.xlsx$/', $file['filename']);
        $path = \tempnam(sys_get_temp_dir(), 'report.xlsx');
        file_put_contents($path, $file['data']);
        $cells = parse_xlsx($path);
        $this->assertSame(['Klijenti po opštinama'], $cells[0]);
        $this->assertSame([['Opština', 'Broj klijenata'], ['Ruma', '2'], ['Šid', '2'], ['Nije uneto', '1'], ['Ukupno', '5']], array_slice($cells, 4, 5));
    }

    public function test_izvoz_u_pdf_za_svaki_izvestaj(): void
    {
        foreach (REPORT_KEYS as $key) {
            $data = export_report(admin(), $key, [], 'pdf')['data'];
            $this->assertStringStartsWith('%PDF-', $data, $key);
            $this->assertGreaterThan(5000, strlen($data), $key);
            $this->assertStringContainsString('%%EOF', substr($data, -10), $key);
        }
        // Keš metrike fonta je napravljen unapred i isporučuje se uz plugin.
        $cache = CRM_PLATFORMA_DIR . 'vendor/tfpdf/font/unifont/dejavusans.mtx.php';
        $this->assertFileExists($cache);
        // Putanja do fonta je relativna, pa keš važi na svakom serveru.
        $this->assertStringContainsString("\$ttffile=__DIR__.'/DejaVuSans.ttf';", (string) file_get_contents($cache));
    }

    public function test_izvoz_trazi_dozvolu_i_ostavlja_trag(): void
    {
        $this->assertSame('forbidden', outcome(fn() => export_report(self::$member, 'total', [], 'xlsx')));
        $this->assertSame('ok', outcome(fn() => run_report(self::$member, 'total')));
        $this->assertSame('invalid', outcome(fn() => export_report(admin(), 'total', [], 'docx')));
        $summaries = array_column(array_filter(list_audit(admin())['rows'], fn($r) => $r['action'] === 'report.exported'), 'summary');
        $this->assertContains('Izvezen izveštaj „Klijenti po opštinama“ (XLSX)', $summaries);
    }
}
