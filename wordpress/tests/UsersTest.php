<?php

namespace CrmTests;

use PHPUnit\Framework\TestCase;

use function CrmPlatforma\{accept_invitation, approve_access_request, count_access_requests, find_invitation, get_client, invite_user, list_audit, list_invitations, list_members, load_ctx, lookups, pending_request_exists, reject_access_request, request_access, revoke_invitation, set_signup_link, signup_link, signup_token_valid, update_member, create_client};

final class UsersTest extends TestCase
{
    private const FULL = ['role' => 'user', 'status' => 'active'];

    private static function token(string $link): string
    {
        return basename(rtrim($link, '/'));
    }

    private function invite(string $email, array $access = []): array
    {
        return invite_user(admin(), $access + ['email' => $email, 'first_name' => 'Nova', 'last_name' => 'Osoba', 'role' => 'user', 'can_export' => 1]);
    }

    public function test_pozivnica_stize_emailom_i_nosi_zadate_dozvole(): void
    {
        $email = 'pozvan-' . unique() . '@example.test';
        $result = $this->invite($email);
        $this->assertTrue($result['mailed']);
        $mail = array_values(array_filter(mails(), fn($m) => $m['to'] === $email))[0];
        $this->assertStringContainsString($result['link'], $mail['message']);
        $this->assertContains($email, array_column(list_invitations(admin()), 'email'));
        $this->assertFalse(find_invitation(self::token($result['link']))['has_account']);
        $this->assertSame('invalid', outcome(fn() => accept_invitation(self::token($result['link']), 'kratka')));
        accept_invitation(self::token($result['link']), PASSWORD);
        $user = get_user_by('email', $email);
        $ctx = load_ctx($user->ID);
        $this->assertSame(['user', 'Nova Osoba'], [$ctx->role, $ctx->name]);
        $this->assertSame(['view' => true, 'create' => true, 'edit' => true, 'export' => true, 'sensitive' => false], $ctx->perms);
        $this->assertTrue(wp_check_password(PASSWORD, $user->user_pass, $user->ID));
        $this->assertContains('crm_member', $user->roles);
        $this->assertFalse($user->has_cap('edit_posts'));
        $this->assertNotContains($email, array_column(list_invitations(admin()), 'email'));
    }

    public function test_pozivnica_vazi_jednom_a_povucena_ne_vazi(): void
    {
        $used = $this->invite('jednom-' . unique() . '@example.test');
        accept_invitation(self::token($used['link']), PASSWORD);
        $this->assertSame('invalid', outcome(fn() => accept_invitation(self::token($used['link']), PASSWORD)));
        $this->assertNull(find_invitation(self::token($used['link'])));
        $revoked = $this->invite('povucena-' . unique() . '@example.test');
        revoke_invitation(admin(), $revoked['id']);
        $this->assertSame('invalid', outcome(fn() => accept_invitation(self::token($revoked['link']), PASSWORD)));
        $this->assertNull(find_invitation('nepostojeci'));
        $this->assertSame('conflict', outcome(fn() => $this->invite(admin()->email)));
        $this->assertSame('forbidden', outcome(fn() => invite_user(member(), ['email' => 'x@example.test', 'first_name' => 'X', 'last_name' => 'Y'])));
    }

    public function test_postojeci_wordpress_nalog_prihvata_pozivnicu_bez_promene_lozinke(): void
    {
        $email = 'postojeci-' . unique() . '@example.test';
        $id = wp_insert_user(['user_login' => 'post' . unique(), 'user_email' => $email, 'user_pass' => 'Postojeca-lozinka-1', 'role' => 'editor']);
        $result = $this->invite($email);
        $this->assertTrue(find_invitation(self::token($result['link']))['has_account']);
        accept_invitation(self::token($result['link']));
        $this->assertNotNull(load_ctx($id));
        $user = get_user_by('id', $id);
        $this->assertTrue(wp_check_password('Postojeca-lozinka-1', $user->user_pass, $id));
        $this->assertContains('editor', $user->roles);
    }

    public function test_promena_uloge_i_dozvola_vazi_odmah_i_belezi_se(): void
    {
        $m = member();
        update_member(admin(), $m->user_id, ['can_export' => 1] + self::FULL);
        $this->assertSame(['export' => true, 'sensitive' => false], array_intersect_key(load_ctx($m->user_id)->perms, ['export' => 1, 'sensitive' => 1]));
        update_member(admin(), $m->user_id, ['role' => 'supervisor', 'can_export' => 1] + self::FULL);
        $this->assertTrue(load_ctx($m->user_id)->sees_all());
        $log = implode("\n", array_column(array_filter(list_audit(admin())['rows'], fn($r) => $r['action'] === 'member.permissions_changed'), 'summary'));
        $this->assertMatchesRegularExpression('/Izvoz izveštaja: da/', $log);
        $this->assertMatchesRegularExpression('/uloga: Supervizor/', $log);
        // Master se ne dodeljuje u CRM-u, a uloge menja samo master.
        $this->assertSame('invalid', outcome(fn() => update_member(admin(), $m->user_id, ['role' => 'master'] + self::FULL)));
        $this->assertSame('invalid', outcome(fn() => update_member(admin(), $m->user_id, ['role' => 'client'] + self::FULL)));
        $this->assertSame('forbidden', outcome(fn() => update_member(load_ctx($m->user_id), $m->user_id, ['role' => 'supervisor'] + self::FULL)));
        $this->assertSame('forbidden', outcome(fn() => list_members(member())));
        $this->assertSame('ok', outcome(fn() => list_members(supervisor())));
        $this->assertSame('forbidden', outcome(fn() => list_members(supervisor(), 'pending')));
    }

    public function test_deaktivacija_odmah_ukida_pristup_i_sesije(): void
    {
        $m = member();
        $manager = \WP_Session_Tokens::get_instance($m->user_id);
        $manager->create(time() + 3600);
        $this->assertCount(1, $manager->get_all());
        update_member(admin(), $m->user_id, ['status' => 'inactive'] + self::FULL);
        $this->assertNull(load_ctx($m->user_id));
        $this->assertCount(0, $manager->get_all());
        $this->assertNotContains($m->user_id, array_column(array_filter(lookups()['members'], fn($x) => $x['active']), 'id'));
        update_member(admin(), $m->user_id, self::FULL);
        $this->assertNotNull(load_ctx($m->user_id));
    }

    public function test_administrator_sajta_je_uvek_master(): void
    {
        // Pokušaj da se masteru oduzme uloga ili pristup menja samo dozvolu za JMBG.
        update_member(admin(), 1, ['role' => 'user', 'status' => 'inactive', 'can_view_sensitive' => 1]);
        $ctx = load_ctx(1);
        $this->assertSame(['master', true, true], [$ctx->role, $ctx->can('export'), $ctx->can('sensitive')]);
        update_member(admin(), 1, ['can_view_sensitive' => 0]);
        $this->assertFalse(load_ctx(1)->can('sensitive'));
        // Novi administrator sajta je master bez ikakvog upisa u CRM-u.
        $id = wp_insert_user(['user_login' => 'adm' . unique(), 'user_email' => 'adm-' . unique() . '@example.test', 'user_pass' => PASSWORD, 'role' => 'administrator']);
        $this->assertSame('master', load_ctx($id)->role);
        $this->assertContains($id, array_map('intval', array_column(list_members(admin()), 'user_id')));
        // Kad izgubi WordPress ulogu administratora, gubi i CRM.
        (new \WP_User($id))->set_role('subscriber');
        $this->assertNull(load_ctx($id));
    }

    public function test_link_za_prijavu_ukljucuje_menja_i_iskljucuje_samo_administrator(): void
    {
        set_signup_link(admin(), 'disable');
        $this->assertNull(signup_link(admin()));
        $this->assertSame('forbidden', outcome(fn() => set_signup_link(member(), 'enable')));
        $link = set_signup_link(admin(), 'enable');
        $this->assertMatchesRegularExpression('#^http://localhost:3999/crm/registracija/[A-Za-z0-9_-]{40,}/$#', $link);
        $this->assertSame($link, set_signup_link(admin(), 'enable'));
        $fresh = set_signup_link(admin(), 'regenerate');
        $this->assertNotSame($link, $fresh);
        $this->assertFalse(signup_token_valid(self::token($link)));
        $this->assertTrue(signup_token_valid(self::token($fresh)));
        $this->assertFalse(signup_token_valid("' OR 1=1 --"));
        $actions = array_column(list_audit(admin())['rows'], 'action');
        foreach (['signup_link.enabled', 'signup_link.regenerated'] as $a) {
            $this->assertContains($a, $actions);
        }
    }

    private function tester(array $o = []): array
    {
        return $o + ['first_name' => 'Tester', 'last_name' => 'Probni' . unique(), 'email' => 'tester-' . unique() . '@example.test', 'password' => PASSWORD];
    }

    public function test_zahtev_za_pristup_nema_pristup_do_odobrenja(): void
    {
        $token = self::token(set_signup_link(admin(), 'enable'));
        $input = $this->tester();
        request_access($token, $input);
        $uid = get_user_by('email', $input['email'])->ID;
        $this->assertNull(load_ctx($uid));
        $this->assertTrue(pending_request_exists($uid));
        $this->assertNotContains($uid, array_column(list_members(admin()), 'user_id'));
        $this->assertNotContains($uid, array_column(lookups()['members'], 'id'));
        $this->assertSame('not_found', outcome(fn() => update_member(admin(), $uid, self::FULL)));
        $this->assertContains($input['email'], array_column(list_members(admin(), 'pending'), 'email'));
        $this->assertGreaterThan(0, count_access_requests(admin()));
        $this->assertSame(0, count_access_requests(member()));
        $this->assertNotEmpty(array_filter(mails(), fn($m) => str_contains($m['subject'], 'novi zahtev za pristup')));
        // Nalog nastao preko linka nema pristup WordPress administraciji.
        $this->assertFalse(get_user_by('id', $uid)->has_cap('edit_posts'));
    }

    public function test_odobrenje_dodeljuje_ulogu_i_dozvole(): void
    {
        $token = self::token(set_signup_link(admin(), 'enable'));
        $input = $this->tester();
        request_access($token, $input);
        $uid = get_user_by('email', $input['email'])->ID;
        $this->assertSame('forbidden', outcome(fn() => approve_access_request(member(), $uid, [])));
        $this->assertSame('invalid', outcome(fn() => approve_access_request(admin(), $uid, ['role' => 'master'])));
        approve_access_request(admin(), $uid, ['role' => 'user', 'can_export' => 1]);
        $ctx = load_ctx($uid);
        $this->assertSame(['view' => true, 'create' => true, 'edit' => true, 'export' => true, 'sensitive' => false], $ctx->perms);
        $this->assertSame('not_found', outcome(fn() => approve_access_request(admin(), $uid, [])));
        $summary = array_values(array_filter(list_audit(admin())['rows'], fn($r) => $r['action'] === 'member.approved'))[0]['summary'];
        $this->assertSame("Odobren pristup: {$input['first_name']} {$input['last_name']} (Korisnik; Izvoz izveštaja)", $summary);
        $this->assertSame('ok', outcome(fn() => get_client($ctx, create_client(admin(), person(['responsible_user_id' => $uid])))));
        $this->assertSame('not_found', outcome(fn() => get_client($ctx, create_client(admin(), person()))));
    }

    public function test_odbijanje_uklanja_zahtev_a_aktivno_clanstvo_se_ne_brise(): void
    {
        $token = self::token(set_signup_link(admin(), 'enable'));
        $input = $this->tester();
        request_access($token, $input);
        $uid = get_user_by('email', $input['email'])->ID;
        reject_access_request(admin(), $uid);
        $this->assertFalse(pending_request_exists($uid));
        $this->assertNull(load_ctx($uid));
        $this->assertSame('not_found', outcome(fn() => reject_access_request(admin(), 1)));
        $this->assertNotNull(load_ctx(1));
    }

    public function test_ponovljen_zahtev_i_postojeci_clanovi_dobijaju_jasnu_poruku(): void
    {
        $token = self::token(set_signup_link(admin(), 'enable'));
        $input = $this->tester();
        request_access($token, $input);
        $this->assertSame('conflict', outcome(fn() => request_access($token, $input)));
        $inactive = member();
        update_member(admin(), $inactive->user_id, ['status' => 'inactive'] + self::FULL);
        $this->assertSame('invalid', outcome(fn() => request_access($token, $this->tester(['email' => $inactive->email]))));
        $this->assertSame('conflict', outcome(fn() => $this->invite($input['email'])));
        $this->assertSame('invalid', outcome(fn() => request_access('nepostojeci-token-1234567890', $this->tester())));
    }

    public function test_postojeci_nalog_dokazuje_lozinku_uz_zakljucavanje(): void
    {
        $token = self::token(set_signup_link(admin(), 'enable'));
        $email = 'drugi-sajt-' . unique() . '@example.test';
        wp_insert_user(['user_login' => 'ds' . unique(), 'user_email' => $email, 'user_pass' => PASSWORD, 'role' => 'subscriber']);
        $wrong = caught(fn() => request_access($token, $this->tester(['email' => $email, 'password' => 'pogresna-lozinka-1'])));
        $this->assertMatchesRegularExpression('/postojeću lozinku/', $wrong->getMessage());
        request_access($token, $this->tester(['email' => $email]));
        $this->assertContains($email, array_column(list_members(admin(), 'pending'), 'email'));
        $victim = 'zrtva-' . unique() . '@example.test';
        wp_insert_user(['user_login' => 'zr' . unique(), 'user_email' => $victim, 'user_pass' => PASSWORD, 'role' => 'subscriber']);
        for ($i = 0; $i < 8; $i++) {
            outcome(fn() => request_access($token, $this->tester(['email' => $victim, 'password' => "pogresna-lozinka-$i"])));
        }
        $this->assertMatchesRegularExpression('/Previše neuspelih pokušaja/', caught(fn() => request_access($token, $this->tester(['email' => $victim])))->getMessage());
    }

    public function test_prijava_se_zakljucava_posle_vise_neuspelih_pokusaja(): void
    {
        $m = member();
        for ($i = 0; $i < 8; $i++) {
            $this->assertTrue(is_wp_error(wp_authenticate($m->email, "pogresna-$i-lozinka")));
            do_action('wp_login_failed', $m->email, new \WP_Error());
        }
        $locked = wp_authenticate($m->email, PASSWORD);
        $this->assertSame('crm_locked', $locked->get_error_code());
        $other = member();
        $this->assertInstanceOf(\WP_User::class, wp_authenticate($other->email, PASSWORD));
    }

    public function test_provera_unosa_i_ogranicenje_broja_zahteva(): void
    {
        $token = self::token(set_signup_link(admin(), 'enable'));
        foreach ([['password' => 'kratka'], ['email' => 'nije-email'], ['first_name' => '']] as $bad) {
            $this->assertSame('invalid', outcome(fn() => request_access($token, $this->tester($bad))), json_encode($bad));
        }
        $pending = count(list_members(admin(), 'pending'));
        $made = 0;
        while (true) {
            $e = outcome(fn() => request_access($token, $this->tester()));
            if ($e !== 'ok') {
                break;
            }
            $made++;
            $this->assertLessThan(40, $made);
        }
        // Granica je 30 zahteva na sat; zahtevi iz prethodnih testova već čekaju i ulaze u nju.
        $this->assertSame(30 - $pending, $made);
        $this->assertMatchesRegularExpression('/nije moguće primiti nove zahteve/', caught(fn() => request_access($token, $this->tester()))->getMessage());
    }
}
