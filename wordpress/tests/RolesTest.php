<?php

namespace CrmTests;

use PHPUnit\Framework\TestCase;

use function CrmPlatforma\{create_client, create_collaboration, create_request, create_task, dashboard, get_task, invite_client, list_client_accounts, list_documents,
    list_messages, list_requests, list_tasks, accept_invitation, load_ctx, open_document, portal_counts, portal_projects, private_dir, reassign_clients,
    review_request, run_report, save_service, send_message, set_client_account_status, set_task_status, staff_communication_counts, submit_request_document,
    team_overview, update_task, upload_staff_document, get_client, list_audit, rows, table};

/** Zadaci, tim (supervizor) i portal klijenta sa dokumentima i porukama. */
final class RolesTest extends TestCase
{
    private static int $service;

    public static function setUpBeforeClass(): void
    {
        self::$service = save_service(admin(), null, ['name' => 'Usluga uloga ' . unique()]);
    }

    private function project(\CrmPlatforma\Ctx $ctx, int $client, array $o = []): int
    {
        return create_collaboration($ctx, $o + ['client_id' => $client, 'service_id' => self::$service, 'title' => 'Projekat ' . unique(), 'status' => 'in_progress',
            'currency' => 'RSD', 'contract_value' => '100000', 'note' => 'Interna napomena']);
    }

    public function test_supervizor_dodeljuje_zadatke_a_korisnik_vidi_samo_svoje(): void
    {
        $supervisor = supervisor();
        $user = member();
        $other = member();
        $client = create_client($supervisor, person(['responsible_user_id' => $user->user_id]));
        $task = create_task($supervisor, ['title' => 'Pozvati klijenta', 'assignee_id' => $user->user_id, 'client_id' => $client, 'due_date' => '2020-01-01', 'priority' => 'high']);
        $mail = array_values(array_filter(mails(), fn($m) => $m['to'] === $user->email && str_contains($m['subject'], 'Pozvati klijenta')));
        $this->assertNotEmpty($mail);
        $this->assertSame('ok', outcome(fn() => get_task($user, $task)));
        $this->assertTrue(get_task($user, $task)['overdue']);
        $this->assertSame('not_found', outcome(fn() => get_task($other, $task)));
        $this->assertSame([$task], array_map('intval', array_column(list_tasks($user), 'id')));
        $this->assertSame(1, dashboard($user)['kpis']['overdue_tasks']);
        // Izvršilac menja status, ali ne i sam zadatak.
        set_task_status($user, $task, 'done');
        $this->assertSame('done', get_task($supervisor, $task)['status']);
        $this->assertNotNull(get_task($supervisor, $task)['completed_at']);
        $this->assertSame('forbidden', outcome(fn() => update_task($user, $task, ['title' => 'Promena', 'assignee_id' => $user->user_id])));
        // Korisnik pravi zadatke samo sebi i samo za svoje klijente.
        $own = create_task($user, ['title' => 'Moj zadatak', 'assignee_id' => $other->user_id, 'client_id' => $client]);
        $this->assertSame($user->user_id, (int) get_task($supervisor, $own)['assignee_id']);
        $foreign = create_client(admin(), person());
        $this->assertSame('invalid', outcome(fn() => create_task($user, ['title' => 'Tuđi klijent', 'client_id' => $foreign])));
        $this->assertSame('invalid', outcome(fn() => create_task($supervisor, ['title' => 'Bez izvršioca', 'assignee_id' => 999999])));
        $this->assertSame('invalid', outcome(fn() => create_task($supervisor, ['title' => '', 'assignee_id' => $user->user_id])));
        // Supervizor premešta zadatak drugom zaposlenom.
        update_task($supervisor, $own, ['title' => 'Moj zadatak', 'assignee_id' => $other->user_id, 'status' => 'in_progress']);
        $this->assertSame('ok', outcome(fn() => get_task($other, $own)));
        $this->assertContains('task.updated', array_column(list_audit(admin())['rows'], 'action'));
        $portal = portal_user($client);
        $this->assertSame('forbidden', outcome(fn() => list_tasks($portal)));
        $this->assertSame('forbidden', outcome(fn() => create_task($portal, ['title' => 'X'])));
    }

    public function test_tim_pregled_i_prenos_klijenata(): void
    {
        $supervisor = supervisor();
        $leaving = member();
        $taking = member();
        $a = create_client($leaving, person());
        $b = create_client($leaving, company());
        $open = $this->project($leaving, $a);
        $done = $this->project($leaving, $b, ['status' => 'completed', 'contract_value' => '50000']);
        create_task($supervisor, ['title' => 'Otvoren', 'assignee_id' => $leaving->user_id]);
        $row = array_values(array_filter(team_overview($supervisor), fn($p) => (int) $p['user_id'] === $leaving->user_id))[0];
        $this->assertSame([2, 1, 1], [$row['clients'], $row['active_projects'], $row['open_tasks']]);
        $this->assertStringContainsString('100.000,00', $row['active_value']);
        $this->assertStringContainsString('50.000,00', $row['done_value']);
        $this->assertSame('forbidden', outcome(fn() => team_overview($leaving)));
        $this->assertSame('forbidden', outcome(fn() => reassign_clients($leaving, $leaving->user_id, $taking->user_id)));
        $this->assertSame('invalid', outcome(fn() => reassign_clients($supervisor, $leaving->user_id, $leaving->user_id)));
        $this->assertSame(2, reassign_clients($supervisor, $leaving->user_id, $taking->user_id));
        $this->assertSame('ok', outcome(fn() => get_client($taking, $a)));
        $this->assertSame('not_found', outcome(fn() => get_client($leaving, $a)));
        $projects = array_column(rows('SELECT id, responsible_user_id FROM ' . table('collaborations') . ' WHERE id IN (?)', [[$open, $done]]), 'responsible_user_id', 'id');
        // Otvoreni projekti prelaze na novog vlasnika, završeni ostaju u istoriji prethodnog.
        $this->assertSame([$taking->user_id, $leaving->user_id], [(int) $projects[$open], (int) $projects[$done]]);
        $this->assertNotEmpty(array_filter(list_audit(admin(), $a)['rows'], fn($r) => $r['action'] === 'client.responsible_changed'));
        // Izveštaj o prihodima obuhvata samo klijente koje korisnik vidi; završeni projekat ostaje upisan prethodnoj osobi.
        $labels = array_column(run_report($taking, 'revenue')['rows'], 'label');
        $this->assertEqualsCanonicalizing([$taking->name, $leaving->name], $labels);
        $this->assertSame([], run_report(member(), 'revenue')['rows']);
    }

    public function test_portal_klijenta_vidi_samo_svoje_i_bez_internih_podataka(): void
    {
        $owner = member();
        $client = create_client($owner, company(['email' => 'portal-' . unique() . '@example.test']));
        $other_client = create_client($owner, person());
        $project = $this->project($owner, $client);
        $this->project($owner, $other_client);
        $invite = invite_client($owner, $client, ['first_name' => 'Marko', 'last_name' => 'Klijent', 'email' => $email = 'marko-' . unique() . '@example.test']);
        $this->assertNotEmpty(array_filter(mails(), fn($m) => $m['to'] === $email && str_contains($m['message'], 'portal')));
        accept_invitation(basename(rtrim($invite['link'], '/')), PASSWORD);
        $portal = load_ctx(get_user_by('email', $email)->ID);
        $this->assertSame(['client', $client], [$portal->role, $portal->client_id]);
        $this->assertFalse($portal->can('view'));
        $projects = portal_projects($portal);
        $this->assertSame([$project], array_map('intval', array_column($projects, 'id')));
        $this->assertArrayNotHasKey('contract_value', $projects[0]);
        $this->assertArrayNotHasKey('note', $projects[0]);
        $this->assertSame('not_found', outcome(fn() => list_messages($portal, $other_client)));
        $this->assertSame('forbidden', outcome(fn() => invite_client($portal, $client, ['first_name' => 'X', 'last_name' => 'Y', 'email' => 'x-' . unique() . '@example.test'])));
        $this->assertSame('forbidden', outcome(fn() => create_request($portal, $client, ['title' => 'Sam sebi'])));
        // Drugi zaposleni (korisnik) ne vidi komunikaciju tuđeg klijenta.
        $this->assertSame('not_found', outcome(fn() => list_messages(member(), $client)));
        $this->assertSame('not_found', outcome(fn() => invite_client(member(), $client, ['first_name' => 'X', 'last_name' => 'Y', 'email' => 'y-' . unique() . '@example.test'])));
        $this->assertSame([$portal->user_id], array_map('intval', array_column(list_client_accounts($owner, $client), 'user_id')));
        set_client_account_status($owner, $client, $portal->user_id, false);
        $this->assertNull(load_ctx($portal->user_id));
        set_client_account_status($owner, $client, $portal->user_id, true);
        $this->assertNotNull(load_ctx($portal->user_id));
    }

    public function test_poruke_i_dokumentacija_izmedju_klijenta_i_firme(): void
    {
        $owner = member();
        $client = create_client($owner, person());
        $portal = portal_user($client);
        send_message($portal, $client, 'Da li vam treba još nešto?', upload('pitanje.pdf'), null, true);
        $this->assertNotEmpty(array_filter(mails(), fn($m) => $m['to'] === $owner->email && str_contains($m['subject'], 'Nova poruka klijenta')));
        $this->assertStringNotContainsString('Da li vam treba', json_encode(mails()));
        $this->assertSame(1, staff_communication_counts($client)['unread']);
        $thread = list_messages($owner, $client);
        $this->assertSame(0, staff_communication_counts($client)['unread']);
        $this->assertSame(['Da li vam treba još nešto?', 'client'], [$thread[0]['body'], $thread[0]['author_side']]);
        $this->assertSame('pitanje.pdf', $thread[0]['attachments'][0]['original_name']);
        send_message($owner, $client, 'Treba izvod iz APR-a.');
        $this->assertSame(1, portal_counts($portal)['unread']);
        $this->assertSame('invalid', outcome(fn() => send_message($portal, $client, '   ')));
        $this->assertStringNotContainsString('Da li vam treba', json_encode(rows('SELECT summary, metadata FROM ' . table('audit'))));

        $request = create_request($owner, $client, ['title' => 'Izvod iz APR-a', 'due_date' => '2026-12-31']);
        $this->assertSame(1, portal_counts($portal)['open_requests']);
        $this->assertSame('forbidden', outcome(fn() => submit_request_document($owner, $request, upload('apr.pdf'), true)));
        $doc = submit_request_document($portal, $request, upload('apr.pdf', "%PDF-1.4\nAPR\n"), true);
        $this->assertSame('submitted', list_requests($owner, $client)[0]['status']);
        $this->assertSame(1, dashboard($owner)['kpis']['submitted_documents']);
        $this->assertSame('invalid', outcome(fn() => review_request($owner, $request, false, '')));
        review_request($owner, $request, false, 'Fali druga strana.');
        $this->assertSame(['rejected', 'Fali druga strana.'], [list_requests($portal, $client)[0]['status'], list_requests($portal, $client)[0]['review_note']]);
        submit_request_document($portal, $request, upload('apr-2.pdf'), true);
        review_request($owner, $request, true);
        $this->assertSame('accepted', list_requests($portal, $client)[0]['status']);
        $this->assertSame('invalid', outcome(fn() => submit_request_document($portal, $request, upload('kasno.pdf'), true)));

        // Interni dokument firme klijent ne vidi; podeljeni vidi.
        $internal = upload_staff_document($owner, $client, upload('interno.pdf'), false, true);
        $shared = upload_staff_document($owner, $client, upload('ugovor.pdf'), true, true);
        $visible = array_map('intval', array_column(list_documents($portal, $client), 'id'));
        $this->assertContains($shared, $visible);
        $this->assertContains($doc, $visible);
        $this->assertNotContains($internal, $visible);
        $this->assertSame('not_found', outcome(fn() => open_document($portal, $internal)));
        $this->assertSame("%PDF-1.4\nAPR\n", file_get_contents(open_document($owner, $doc)['path']));
        $this->assertSame('not_found', outcome(fn() => open_document(member(), $doc)));
        $this->assertSame('not_found', outcome(fn() => open_document(portal_user(create_client(admin(), person())), $doc)));
        $this->assertContains('document.downloaded', array_column(list_audit(admin(), $client)['rows'], 'action'));
    }

    public function test_dokumenti_su_zasticeni_i_proveravaju_se(): void
    {
        $owner = member();
        $client = create_client($owner, person());
        foreach (['skripta.php' => '<?php echo 1;', 'strana.html' => '<html></html>', 'program.exe' => 'MZ', 'lazni.pdf' => "<?php system('id');"] as $name => $content) {
            $this->assertSame('invalid', outcome(fn() => upload_staff_document($owner, $client, upload($name, $content), true, true)), $name);
        }
        $this->assertSame('invalid', outcome(fn() => upload_staff_document($owner, $client, upload('prazan.pdf', ''), true, true)));
        $this->assertSame('invalid', outcome(fn() => upload_staff_document($owner, $client, upload('veliki.pdf', str_repeat('a', 10485761)), true, true)));
        // Fajl koji nije stigao kroz upload se ne prihvata.
        $this->assertSame('invalid', outcome(fn() => upload_staff_document($owner, $client, upload('ugovor.pdf'), true)));
        $id = upload_staff_document($owner, $client, upload('Ugovor 2026 (konačan).pdf'), true, true);
        $doc = open_document($owner, $id);
        $this->assertStringStartsWith(private_dir() . '/', $doc['path']);
        $this->assertDoesNotMatchRegularExpression('/\.pdf$|Ugovor/', $doc['stored_name']);
        $this->assertFileExists(private_dir() . '/.htaccess');
        $this->assertStringContainsString('Require all denied', file_get_contents(private_dir() . '/.htaccess'));
        $this->assertSame(hash('sha256', "%PDF-1.4\n% test\n"), $doc['sha256']);
    }
}
