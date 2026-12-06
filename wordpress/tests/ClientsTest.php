<?php

namespace CrmTests;

use PHPUnit\Framework\TestCase;

use function CrmPlatforma\{create_client, dashboard, get_client, list_audit, list_clients, lookups, reveal_jmbg, rows, set_client_status, table, update_client};

final class ClientsTest extends TestCase
{
    private static function production(string $name): int
    {
        foreach (lookups()['productions'] as $p) {
            if ($p['name'] === $name) {
                return (int) $p['id'];
            }
        }
        throw new \RuntimeException($name);
    }

    private static function activity(string $name): int
    {
        foreach (lookups()['activities'] as $a) {
            if ($a['name'] === $name) {
                return (int) $a['id'];
            }
        }
        throw new \RuntimeException($name);
    }

    public function test_sifarnici_su_podesivi_i_imaju_pocetne_vrednosti(): void
    {
        $names = array_column(lookups()['productions'], 'name');
        $this->assertCount(8, $names);
        $this->assertContains('Pčelarstvo', $names);
        $this->assertContains('Poljoprivreda', array_column(lookups()['activities'], 'name'));
    }

    public function test_cetiri_tipa_cuvaju_samo_polja_svog_tipa(): void
    {
        $admin = admin();
        $p = get_client($admin, create_client($admin, person(['first_name' => 'Ana', 'last_name' => 'Anić', 'company_name' => 'Zanemareno', 'tax_number' => digits(9)])));
        $this->assertSame(['person', 'Ana Anić', null, null], [$p['type'], $p['display_name'], $p['company_name'], $p['tax_number']]);
        $c = get_client($admin, create_client($admin, company(['company_name' => 'TEST Agro d.o.o.', 'registration_number' => '1234 5678', 'first_name' => 'X'])));
        $this->assertSame(['company', 'TEST Agro d.o.o.', '12345678', null], [$c['type'], $c['display_name'], $c['registration_number'], $c['first_name']]);
        $e = get_client($admin, create_client($admin, ['type' => 'entrepreneur', 'company_name' => 'TEST SZR Kovač', 'first_name' => 'Mile', 'last_name' => 'Kovač']));
        $this->assertSame(['TEST SZR Kovač', 'Mile'], [$e['display_name'], $e['first_name']]);
        $this->assertSame('invalid', outcome(fn() => create_client($admin, ['type' => 'company'])));
        $this->assertSame('invalid', outcome(fn() => create_client($admin, person(['email' => 'nije-email']))));
        $this->assertSame('invalid', outcome(fn() => create_client($admin, company(['tax_number' => '123']))));
        $this->assertSame('invalid', outcome(fn() => create_client($admin, person(['type' => 'nepostojeci']))));
    }

    public function test_gazdinstvo_ima_vise_proizvodnji_primarnu_i_vezu_sa_licem(): void
    {
        $admin = admin();
        $holder = create_client($admin, person(['first_name' => 'Jovan', 'last_name' => 'Jović']));
        $farm = create_client($admin, person([
            'type' => 'farm', 'first_name' => 'Jovan', 'last_name' => 'Jović', 'bpg' => digits(12), 'linked_person_id' => $holder,
            'production_ids' => [self::production('Ratarstvo'), self::production('Stočarstvo'), self::production('Pčelarstvo')],
            'primary_production_id' => self::production('Stočarstvo'), 'activity_id' => self::activity('Poljoprivreda'),
        ]));
        $detail = get_client($admin, $farm);
        $names = array_column($detail['productions'], 'name');
        sort($names);
        $this->assertSame(['Pčelarstvo', 'Ratarstvo', 'Stočarstvo'], $names);
        $this->assertSame(['Stočarstvo'], array_column(array_filter($detail['productions'], fn($p) => $p['is_primary']), 'name'));
        $this->assertSame($holder, (int) $detail['linked_person_id']);
        $this->assertSame([$farm], array_map('intval', array_column(get_client($admin, $holder)['linked_clients'], 'id')));
        $this->assertCount(3, rows('SELECT * FROM ' . table('client_productions') . ' WHERE client_id = ?', [$farm]));
        $this->assertSame('invalid', outcome(fn() => create_client($admin, person(['type' => 'farm', 'production_ids' => [self::production('Ratarstvo')], 'primary_production_id' => self::production('Voćarstvo')]))));
        $this->assertSame('invalid', outcome(fn() => create_client($admin, person(['type' => 'farm', 'linked_person_id' => $farm]))));
    }

    public function test_izmena_ostavlja_trag_polja_statusa_i_odgovorne_osobe(): void
    {
        $admin = admin();
        $member = member();
        $id = create_client($admin, company(['company_name' => 'TEST Izmena d.o.o.', 'phone' => '011 111 111']));
        update_client($member, $id, company(['company_name' => 'TEST Izmena d.o.o.', 'phone' => '011 222 222', 'municipality' => 'Šabac', 'status' => 'active', 'responsible_user_id' => $member->user_id]));
        $c = get_client($admin, $id);
        $this->assertSame(['011 222 222', 'Šabac', 'active', $member->name], [$c['phone'], $c['municipality'], $c['status'], $c['responsible_name']]);
        set_client_status($admin, $id, 'archived');
        $log = list_audit($admin, $id)['rows'];
        $actions = array_column($log, 'action');
        foreach (['client.created', 'client.updated', 'client.status_changed', 'client.responsible_changed'] as $a) {
            $this->assertContains($a, $actions);
        }
        $updated = array_values(array_filter($log, fn($r) => $r['action'] === 'client.updated'))[0];
        $this->assertMatchesRegularExpression('/telefon.*opština/', $updated['summary']);
        $this->assertSame($member->name, $updated['user_name']);
        $summaries = array_column($log, 'summary');
        $this->assertContains('Status klijenta: Potencijalni → Aktivan', $summaries);
        $this->assertContains('Status klijenta: Aktivan → Arhiviran', $summaries);
        $this->assertSame(0, list_clients($admin, ['q' => 'TEST Izmena'])['total']);
        $this->assertSame(1, list_clients($admin, ['q' => 'TEST Izmena', 'status' => 'archived'])['total']);
    }

    public function test_pokazatelji_prate_promene_u_bazi(): void
    {
        $admin = admin();
        $before = dashboard($admin)['kpis'];
        $id = create_client($admin, person(['status' => 'active']));
        $after = dashboard($admin)['kpis'];
        $this->assertSame($before['total'] + 1, $after['total']);
        $this->assertSame($before['active'] + 1, $after['active']);
        $this->assertSame($before['new_this_month'] + 1, $after['new_this_month']);
        $this->assertSame($id, (int) dashboard($admin)['recent'][0]['id']);
        set_client_status($admin, $id, 'archived');
        $this->assertSame($before, dashboard($admin)['kpis']);
    }

    public function test_jedinstveni_identifikatori_blokiraju_cuvanje(): void
    {
        $admin = admin();
        [$mb, $pib, $bpg] = [digits(8), digits(9), digits(12)];
        $first = create_client($admin, company(['company_name' => 'TEST Original d.o.o.', 'registration_number' => $mb, 'tax_number' => $pib]));
        create_client($admin, person(['type' => 'farm', 'bpg' => $bpg]));
        foreach ([company(['registration_number' => $mb]), company(['tax_number' => $pib]), person(['type' => 'farm', 'bpg' => $bpg])] as $dup) {
            $e = caught(fn() => create_client($admin, $dup, true));
            $this->assertSame('conflict', $e->kind);
            $this->assertTrue($e->details['blocking']);
        }
        $e = caught(fn() => create_client($admin, company(['tax_number' => $pib])));
        $this->assertSame(['field' => 'tax_number', 'blocking' => true, 'client_id' => $first, 'display_name' => 'TEST Original d.o.o.'], $e->details['matches'][0]);
        $other = create_client($admin, company());
        $this->assertSame('conflict', outcome(fn() => update_client($admin, $other, company(['tax_number' => $pib]))));
        $this->assertSame('ok', outcome(fn() => update_client($admin, $first, company(['company_name' => 'TEST Original d.o.o.', 'registration_number' => $mb, 'tax_number' => $pib]))));
    }

    public function test_isti_email_ili_telefon_su_upozorenje_uz_potvrdu(): void
    {
        $admin = admin();
        $email = 'dup-' . unique() . '@example.test';
        $phone = '+381 64 ' . digits(3) . '-' . digits(2) . '-' . digits(2);
        $first = create_client($admin, person(['email' => $email, 'phone' => $phone]));
        $e = caught(fn() => create_client($admin, person(['email' => strtoupper($email)])));
        $this->assertSame('conflict', $e->kind);
        $this->assertFalse($e->details['blocking']);
        $this->assertSame([['field' => 'email', 'blocking' => false, 'client_id' => $first, 'display_name' => get_client($admin, $first)['display_name']]], $e->details['matches']);
        $this->assertSame('phone', caught(fn() => create_client($admin, person(['phone' => preg_replace('/\D/', '', $phone)])))->details['matches'][0]['field']);
        $this->assertSame('ok', outcome(fn() => create_client($admin, person(['email' => $email]), true)));
    }

    public function test_pretraga_po_svim_poljima_i_kombinovani_filteri(): void
    {
        $admin = admin();
        [$pib, $mb, $bpg, $tag] = [digits(9), digits(8), digits(12), 'Zz' . digits(5)];
        create_client($admin, company(['company_name' => "TEST $tag Mlin d.o.o.", 'tax_number' => $pib, 'registration_number' => $mb, 'email' => "$tag@example.test",
            'phone' => '065/555-0101', 'municipality' => 'Ruma', 'activity_id' => self::activity('Trgovina')]));
        create_client($admin, person(['type' => 'farm', 'first_name' => 'Mira', 'last_name' => "{$tag}ić", 'bpg' => $bpg,
            'production_ids' => [self::production('Vinogradarstvo')], 'municipality' => 'Inđija', 'status' => 'active']));
        $count = fn(string $q, array $extra = []) => list_clients($admin, ['q' => $q] + $extra)['total'];
        $this->assertSame(2, $count($tag));
        $this->assertSame(1, $count(strtolower($tag) . ' mlin'));
        foreach ([$pib, $mb, $bpg, "$tag@example", "$tag trgovina", "$tag vinogradarstvo", "$tag Mira"] as $q) {
            $this->assertSame(1, $count($q), $q);
        }
        $this->assertSame(1, $count('0655550101'));
        $this->assertSame(1, $count($tag, ['type' => 'farm']));
        $this->assertSame(1, $count($tag, ['status' => 'active', 'municipality' => 'inđ']));
        $this->assertSame(0, $count($tag, ['production_id' => self::production('Vinogradarstvo'), 'activity_id' => self::activity('Trgovina')]));
        $this->assertSame(0, $count('100%_nepostojece'));
        $this->assertSame(0, $count("' OR 1=1 -- "));
    }

    public function test_jmbg_sifrovan_samo_ovlascenima_i_svaki_pristup_se_belezi(): void
    {
        $admin = admin();
        $sensitive = member(['can_view_sensitive' => 1]);
        $regular = member();
        $jmbg = fake_jmbg();
        $this->assertSame('forbidden', outcome(fn() => create_client($regular, person(['jmbg' => $jmbg]))));
        $this->assertSame('invalid', outcome(fn() => create_client($sensitive, person(['jmbg' => '1234567890123']))));
        $id = create_client($sensitive, person(['jmbg' => $jmbg]));
        $stored = rows('SELECT * FROM ' . table('client_person') . ' WHERE client_id = ?', [$id])[0];
        $this->assertStringNotContainsString($jmbg, json_encode($stored));
        $this->assertStringStartsWith('v1.', $stored['jmbg_ciphertext']);
        $detail = get_client($regular, $id);
        $this->assertTrue($detail['has_jmbg']);
        $this->assertStringNotContainsString($jmbg, json_encode($detail));
        $this->assertSame('forbidden', outcome(fn() => reveal_jmbg($regular, $id)));
        $this->assertSame('forbidden', outcome(fn() => reveal_jmbg($admin, $id)));
        $this->assertSame($jmbg, reveal_jmbg($sensitive, $id));
        $this->assertSame('forbidden', outcome(fn() => list_clients($regular, ['jmbg' => $jmbg])));
        $this->assertSame([$id], array_map('intval', array_column(list_clients($sensitive, ['jmbg' => $jmbg])['rows'], 'id')));
        $this->assertSame(0, list_clients($sensitive, ['q' => $jmbg])['total']);
        $this->assertSame('conflict', outcome(fn() => create_client($sensitive, person(['jmbg' => $jmbg]))));
        $actions = array_column(list_audit($admin)['rows'], 'action');
        $this->assertContains('client.jmbg_viewed', $actions);
        $this->assertContains('client.jmbg_searched', $actions);
        $this->assertStringNotContainsString($jmbg, json_encode(rows('SELECT summary, metadata FROM ' . table('audit'))));
        update_client($regular, $id, person(['first_name' => 'Novo', 'last_name' => 'Ime']));
        $this->assertSame($jmbg, reveal_jmbg($sensitive, $id));
        $this->assertSame('invalid', outcome(fn() => update_client($regular, $id, person(['remove_jmbg' => '1']))));
        update_client($sensitive, $id, person(['remove_jmbg' => '1']));
        $this->assertFalse(get_client($admin, $id)['has_jmbg']);
    }

    public function test_dozvole_odredjuju_unos_izmenu_i_pregled(): void
    {
        $admin = admin();
        $read_only = member(['can_create' => 0, 'can_edit' => 0]);
        $no_view = member(['can_view' => 0, 'can_create' => 0, 'can_edit' => 0]);
        $id = create_client($admin, person());
        $this->assertSame('forbidden', outcome(fn() => create_client($read_only, person())));
        $this->assertSame('forbidden', outcome(fn() => update_client($read_only, $id, person())));
        $this->assertSame('forbidden', outcome(fn() => set_client_status($read_only, $id, 'active')));
        $this->assertSame('ok', outcome(fn() => get_client($read_only, $id)));
        $this->assertSame('forbidden', outcome(fn() => get_client($no_view, $id)));
        $this->assertSame('forbidden', outcome(fn() => list_clients($no_view)));
        $this->assertSame('forbidden', outcome(fn() => list_audit($read_only)));
        $this->assertSame('not_found', outcome(fn() => get_client($admin, 999999)));
    }
}
