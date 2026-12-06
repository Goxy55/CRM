<?php

namespace CrmTests;

use PHPUnit\Framework\TestCase;

use function CrmPlatforma\{create_client, create_collaboration, dashboard, get_collaboration, list_audit, list_collaborations, list_lookup, list_services, save_lookup, save_service, set_collaboration_status, set_service_active, update_collaboration};

final class CollaborationsTest extends TestCase
{
    private static int $client;
    private static int $bookkeeping;
    private static int $advisory;

    public static function setUpBeforeClass(): void
    {
        self::$client = create_client(admin(), company(['company_name' => 'TEST Kompanija Petrović ' . unique()]));
        self::$bookkeeping = save_service(admin(), null, ['name' => 'Knjigovodstvo ' . unique(), 'description' => 'Mesečno', 'category' => 'Finansije']);
        self::$advisory = save_service(admin(), null, ['name' => 'Finansijsko savetovanje ' . unique(), 'category' => 'Finansije']);
    }

    private function form(array $overrides = []): array
    {
        return $overrides + ['client_id' => self::$client, 'service_id' => self::$bookkeeping, 'title' => 'Knjigovodstvo 2026', 'start_date' => '2026-01-01',
            'planned_end_date' => '2026-12-31', 'status' => 'planned', 'currency' => 'RSD'];
    }

    public function test_klijent_ima_vise_saradnji_sa_nezavisnim_statusima(): void
    {
        $user = supervisor();
        $before = dashboard(admin())['kpis']['active_collaborations'];
        create_collaboration($user, $this->form(['status' => 'in_progress']));
        create_collaboration($user, $this->form(['service_id' => self::$advisory, 'title' => 'Finansijsko savetovanje', 'status' => 'completed']));
        create_collaboration($user, $this->form(['service_id' => self::$advisory, 'title' => 'Priprema projekta', 'status' => 'contracted']));
        $list = list_collaborations(admin(), ['client_id' => self::$client]);
        $pairs = array_map(fn($k) => "{$k['title']}: {$k['status']}", $list);
        sort($pairs);
        $this->assertSame(['Finansijsko savetovanje: completed', 'Knjigovodstvo 2026: in_progress', 'Priprema projekta: contracted'], $pairs);
        $this->assertSame($before + 2, dashboard(admin())['kpis']['active_collaborations']);
        $this->assertCount(1, list_collaborations(admin(), ['client_id' => self::$client, 'status' => 'completed']));
    }

    public function test_ugovorena_vrednost_se_cuva_tacno(): void
    {
        $user = supervisor();
        $a = create_collaboration($user, $this->form(['title' => 'Tačan iznos', 'contract_value' => '1234567890,45', 'currency' => 'eur']));
        $k = get_collaboration(admin(), $a);
        $this->assertSame(['1234567890.45', 'EUR'], [$k['contract_value'], $k['currency']]);
        $this->assertSame('0.10', get_collaboration(admin(), create_collaboration($user, $this->form(['contract_value' => '0.10'])))['contract_value']);
        foreach ([['contract_value' => '12.345'], ['contract_value' => '-5'], ['currency' => 'dinar'], ['start_date' => '2026-05-01', 'planned_end_date' => '2026-04-01'],
            ['start_date' => '2026-02-30'], ['title' => '']] as $bad) {
            $this->assertSame('invalid', outcome(fn() => create_collaboration($user, $this->form($bad))), json_encode($bad));
        }
        $this->assertSame('invalid', outcome(fn() => create_collaboration($user, $this->form(['client_id' => 999999]))));
        $this->assertSame('invalid', outcome(fn() => create_collaboration($user, $this->form(['responsible_user_id' => 999999]))));
    }

    public function test_promena_statusa_i_izmena_ostavljaju_trag(): void
    {
        $user = supervisor();
        $id = create_collaboration($user, $this->form(['title' => 'Praćenje statusa']));
        set_collaboration_status($user, $id, 'negotiation');
        update_collaboration(admin(), $id, $this->form(['title' => 'Praćenje statusa', 'status' => 'contracted', 'contract_value' => '50000', 'responsible_user_id' => $user->user_id]));
        $k = get_collaboration(admin(), $id);
        $this->assertSame(['contracted', '50000.00', $user->name], [$k['status'], $k['contract_value'], $k['responsible_name']]);
        // Iznos 50000 i 50000.00 su isti: ponovno čuvanje ne beleži izmenu vrednosti.
        update_collaboration(admin(), $id, $this->form(['title' => 'Praćenje statusa', 'status' => 'contracted', 'contract_value' => '50000.00', 'responsible_user_id' => $user->user_id]));
        $log = array_column(array_filter(list_audit(admin(), self::$client)['rows'], fn($r) => str_contains($r['summary'], 'Praćenje statusa')), 'summary');
        foreach (['Kreiran projekat „Praćenje statusa“', 'Status projekta „Praćenje statusa“: Planirano → Pregovori', 'Status projekta „Praćenje statusa“: Pregovori → Ugovoreno',
            'Izmenjen projekat „Praćenje statusa“: ugovorena vrednost, odgovorna osoba'] as $expected) {
            $this->assertContains($expected, $log);
        }
        $this->assertCount(1, array_filter($log, fn($s) => str_starts_with($s, 'Izmenjen projekat')));
        $portal = portal_user(self::$client);
        $this->assertSame('forbidden', outcome(fn() => set_collaboration_status($portal, $id, 'cancelled')));
        $this->assertSame('forbidden', outcome(fn() => create_collaboration($portal, $this->form())));
        // Korisnik ne vidi tuđe projekte i ne pravi projekte za tuđe klijente.
        $user = member();
        $this->assertSame('not_found', outcome(fn() => get_collaboration($user, $id)));
        $this->assertSame('invalid', outcome(fn() => create_collaboration($user, $this->form())));
        $mine = create_client($user, person());
        $own = create_collaboration($user, $this->form(['client_id' => $mine, 'responsible_user_id' => 1]));
        $this->assertSame($user->user_id, (int) get_collaboration(admin(), $own)['responsible_user_id']);
        $this->assertSame([$own], array_map('intval', array_column(list_collaborations($user), 'id')));
        $other = create_client(admin(), person());
        $this->assertSame('invalid', outcome(fn() => update_collaboration(admin(), $id, $this->form(['client_id' => $other]))));
    }

    public function test_katalog_usluga_dodavanje_izmena_deaktivacija(): void
    {
        $name = 'Biznis planovi ' . unique();
        $id = save_service(admin(), null, ['name' => $name]);
        save_service(admin(), $id, ['name' => "$name i studije", 'description' => 'Izrada', 'category' => 'Konsalting']);
        $row = array_values(array_filter(list_services(), fn($s) => (int) $s['id'] === $id))[0];
        $this->assertSame(["$name i studije", 'Konsalting', '1'], [$row['name'], $row['category'], (string) $row['active']]);
        $this->assertSame('conflict', outcome(fn() => save_service(admin(), null, ['name' => mb_strtoupper("$name i studije")])));
        set_service_active(admin(), $id, false);
        $this->assertSame('invalid', outcome(fn() => create_collaboration(admin(), $this->form(['service_id' => $id]))));
        set_service_active(admin(), $id, true);
        $this->assertSame('ok', outcome(fn() => create_collaboration(admin(), $this->form(['service_id' => $id, 'title' => 'Posle aktivacije']))));
        $actions = array_column(list_audit(admin())['rows'], 'action');
        foreach (['service.created', 'service.updated', 'service.deactivated', 'service.activated'] as $a) {
            $this->assertContains($a, $actions);
        }
    }

    public function test_deaktivacija_cuva_istoriju_postojecih_saradnji(): void
    {
        set_service_active(admin(), self::$bookkeeping, false);
        $existing = list_collaborations(admin(), ['service_id' => self::$bookkeeping]);
        $this->assertNotEmpty($existing);
        $row = array_values(array_filter(list_services(), fn($s) => (int) $s['id'] === self::$bookkeeping))[0];
        $this->assertSame([0, count($existing)], [(int) $row['active'], (int) $row['collaborations']]);
        $k = $existing[0];
        $this->assertSame('ok', outcome(fn() => update_collaboration(admin(), (int) $k['id'], $this->form(['client_id' => (int) $k['client_id'], 'title' => $k['title'], 'status' => 'completed']))));
        set_service_active(admin(), self::$bookkeeping, true);
    }

    public function test_katalog_i_sifarnike_menja_samo_administrator(): void
    {
        $user = member();
        $this->assertSame('forbidden', outcome(fn() => save_service($user, null, ['name' => 'Neovlašćeno'])));
        $this->assertSame('forbidden', outcome(fn() => set_service_active($user, self::$bookkeeping, false)));
        $this->assertSame('forbidden', outcome(fn() => save_lookup($user, 'activity', null, 'Neovlašćeno')));
        $id = save_lookup(admin(), 'production', null, 'Gljivarstvo ' . unique());
        save_lookup(admin(), 'production', $id, 'Proizvodnja gljiva');
        save_lookup(admin(), 'production', $id, null, false);
        $row = array_values(array_filter(list_lookup('production'), fn($p) => (int) $p['id'] === $id))[0];
        $this->assertSame(['Proizvodnja gljiva', 0], [$row['name'], (int) $row['active']]);
        $this->assertSame('conflict', outcome(fn() => save_lookup(admin(), 'production', null, 'RATARSTVO')));
        $this->assertSame('invalid', outcome(fn() => save_lookup(admin(), 'nepostojeci', null, 'X')));
    }
}
