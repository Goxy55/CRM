<?php

namespace CrmTests;

use CrmPlatforma\AppError;
use CrmPlatforma\Ctx;

use function CrmPlatforma\create_wp_user;
use function CrmPlatforma\exec_sql;
use function CrmPlatforma\table;
use function CrmPlatforma\insert;
use function CrmPlatforma\load_ctx;
use function CrmPlatforma\now;

const PASSWORD = 'Test-lozinka-12345';

function unique(): string
{
    return substr(bin2hex(random_bytes(4)), 0, 8);
}

/** Master: administrator sajta koji je aktivirao plugin (WordPress korisnik 1), sa dozvolom za JMBG. */
function admin(): Ctx
{
    return load_ctx(1) ?? throw new \RuntimeException('Nema administratora.');
}

/** Novi zaposleni (podrazumevano uloga „korisnik“) sa zadatim dozvolama. */
function member(array $access = []): Ctx
{
    $email = 'user-' . unique() . '@example.test';
    $id = create_wp_user($email, 'Korisnik', unique(), PASSWORD);
    $access += ['role' => 'user', 'can_export' => 0, 'can_view_sensitive' => 0];
    insert('members', $access + ['user_id' => $id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    return load_ctx($id);
}

function supervisor(array $access = []): Ctx
{
    return member(['role' => 'supervisor'] + $access);
}

/** Nalog klijenta na portalu. */
function portal_user(int $client_id): Ctx
{
    $id = create_wp_user('klijent-' . unique() . '@example.test', 'Klijent', unique(), PASSWORD);
    insert('members', ['user_id' => $id, 'role' => 'client', 'client_id' => $client_id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    return load_ctx($id);
}

/** Privremeni fajl zadatog imena i sadržaja, u obliku unosa iz $_FILES. */
function upload(string $name, string $content = "%PDF-1.4\n% test\n"): array
{
    $path = tempnam(sys_get_temp_dir(), 'crm-up');
    file_put_contents($path, $content);
    return ['name' => $name, 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => strlen($content)];
}

function person(array $overrides = []): array
{
    return $overrides + ['type' => 'person', 'first_name' => 'Petar', 'last_name' => 'Test-' . unique(), 'status' => 'potential'];
}

function company(array $overrides = []): array
{
    return $overrides + ['type' => 'company', 'company_name' => 'TEST Firma ' . unique() . ' d.o.o.', 'status' => 'potential'];
}

/** Sintetički identifikator: nasumične cifre zadate dužine. */
function digits(int $n): string
{
    $out = '';
    for ($i = 0; $i < $n; $i++) {
        $out .= random_int(0, 9);
    }
    return $out;
}

/** Sintetički JMBG sa ispravnom kontrolnom cifrom i nemogućim datumom rođenja (00.00.). */
function fake_jmbg(): string
{
    $body = '0000' . digits(8);
    $d = array_map('intval', str_split($body));
    $sum = 0;
    for ($i = 0; $i < 6; $i++) {
        $sum += (7 - $i) * ($d[$i] + $d[$i + 6]);
    }
    $control = 11 - ($sum % 11);
    return $body . ($control > 9 ? 0 : $control);
}

/** 'ok' ili vrsta AppError greške (invalid, conflict, forbidden, not_found). */
function outcome(callable $fn): string
{
    try {
        $fn();
        return 'ok';
    } catch (AppError $e) {
        return $e->kind;
    }
}

function caught(callable $fn): AppError
{
    try {
        $fn();
    } catch (AppError $e) {
        return $e;
    }
    throw new \RuntimeException('Očekivana je AppError greška.');
}

/** @return array<int,array<string,mixed>> Poruke koje bi bile poslate. */
function mails(): array
{
    $files = glob(CRM_TEST_MAIL_DIR . '/*.json') ?: [];
    sort($files);
    return array_map(static fn($f) => json_decode((string) file_get_contents($f), true), $files);
}
