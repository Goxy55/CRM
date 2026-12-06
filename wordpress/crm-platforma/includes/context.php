<?php
/**
 * Ko radi, sa kojom ulogom i šta sme da vidi. Kontekst nastaje isključivo iz
 * WordPress naloga i članstva u bazi; sve provere su na serveru.
 *
 * Uloge:
 * - master: svaki administrator sajta (manage_options); upravlja svime.
 * - supervisor: vidi sve klijente, projekte, zadatke i tim; dodeljuje zadatke i vlasnike klijenata.
 * - user: vidi samo svoje klijente, projekte i zadatke.
 * - client: samo portal svog klijenta (projekti, zahtevi za dokumentaciju, poruke).
 */

namespace CrmPlatforma;

defined('ABSPATH') || exit;

final class Ctx
{
    /** @param array<string,bool> $perms view, create, edit, export, sensitive */
    public function __construct(
        public int $user_id,
        public string $name,
        public string $email,
        public string $role,
        public array $perms,
        public ?int $client_id = null,
    ) {
    }

    /** Master upravlja korisnicima, katalogom, šifarnicima i evidencijom. */
    public function is_admin(): bool
    {
        return $this->role === 'master';
    }

    /** Master i supervizor vide sve podatke firme. */
    public function sees_all(): bool
    {
        return $this->role === 'master' || $this->role === 'supervisor';
    }

    public function is_client(): bool
    {
        return $this->role === 'client';
    }

    public function can(string $permission): bool
    {
        return !empty($this->perms[$permission]);
    }
}

function user_name(int $user_id): string
{
    $user = get_userdata($user_id);
    if (!$user) {
        return '';
    }
    $name = trim($user->first_name . ' ' . $user->last_name);
    return $name !== '' ? $name : (string) $user->display_name;
}

function is_site_admin(int $user_id): bool
{
    return user_can($user_id, 'manage_options');
}

/** Kontekst aktivnog člana, ili null ako korisnik nema pristup CRM-u. */
function load_ctx(int $user_id): ?Ctx
{
    $user = $user_id > 0 ? get_userdata($user_id) : false;
    if (!$user) {
        return null;
    }
    $member = row('SELECT * FROM ' . table('members') . ' WHERE user_id = ?', [$user_id]);
    if (is_site_admin($user_id)) {
        // Administrator sajta je uvek master; red u tabeli čuva samo dodatne dozvole.
        if (!$member) {
            insert('members', ['user_id' => $user_id, 'role' => 'master', 'status' => 'active', 'can_export' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $member = ['can_view_sensitive' => 0];
        } elseif ($member['role'] !== 'master' || $member['status'] !== 'active') {
            exec_sql('UPDATE ' . table('members') . " SET role = 'master', status = 'active', client_id = NULL, updated_at = ? WHERE user_id = ?", [now(), $user_id]);
        }
        return new Ctx($user_id, user_name($user_id), (string) $user->user_email, 'master', [
            'view' => true, 'create' => true, 'edit' => true, 'export' => true, 'sensitive' => (bool) $member['can_view_sensitive'],
        ]);
    }
    if (!$member || $member['status'] !== 'active' || $member['role'] === 'master') {
        return null;
    }
    if ($member['role'] === 'client') {
        return new Ctx($user_id, user_name($user_id), (string) $user->user_email, 'client',
            ['view' => false, 'create' => false, 'edit' => false, 'export' => false, 'sensitive' => false], (int) $member['client_id']);
    }
    // Osetljivi podaci (JMBG) traže izričitu dozvolu i za supervizora i mastera.
    return new Ctx($user_id, user_name($user_id), (string) $user->user_email, $member['role'], [
        'view' => true, 'create' => true, 'edit' => true, 'export' => (bool) $member['can_export'], 'sensitive' => (bool) $member['can_view_sensitive'],
    ]);
}

function current_ctx(): ?Ctx
{
    return load_ctx(get_current_user_id());
}

const PERMISSION_DENIED = [
    'view' => 'Nemate dozvolu za pregled podataka.',
    'create' => 'Nemate dozvolu za unos podataka.',
    'edit' => 'Nemate dozvolu za izmenu podataka.',
    'export' => 'Nemate dozvolu za izvoz podataka.',
    'sensitive' => 'Nemate dozvolu za pristup osetljivim podacima.',
];

function require_perm(Ctx $ctx, string $permission): void
{
    if (!$ctx->can($permission)) {
        throw forbidden(__(PERMISSION_DENIED[$permission], 'crm-platforma'));
    }
}

/** Samo master. */
function require_admin(Ctx $ctx): void
{
    if (!$ctx->is_admin()) {
        throw forbidden(__('Ova radnja je dostupna samo masteru (administratoru sajta).', 'crm-platforma'));
    }
}

/** Master ili supervizor. */
function require_supervisor(Ctx $ctx): void
{
    if (!$ctx->sees_all()) {
        throw forbidden(__('Ova radnja je dostupna supervizoru i masteru.', 'crm-platforma'));
    }
}

/**
 * Uslov vidljivosti klijenata za upit sa aliasom tabele klijenata.
 *
 * @return array{0: string, 1: array<int,mixed>}
 */
function client_scope(Ctx $ctx, string $alias = 'c'): array
{
    if ($ctx->sees_all()) {
        return ['1 = 1', []];
    }
    if ($ctx->is_client()) {
        return ["$alias.id = ?", [$ctx->client_id]];
    }
    return ["$alias.responsible_user_id = ?", [$ctx->user_id]];
}

/** Projekat je vidljiv korisniku ako je njegov klijent ili je on odgovoran za projekat. */
function collaboration_scope(Ctx $ctx, string $k = 'k', string $c = 'c'): array
{
    if ($ctx->sees_all()) {
        return ['1 = 1', []];
    }
    if ($ctx->is_client()) {
        return ["$k.client_id = ?", [$ctx->client_id]];
    }
    return ["($c.responsible_user_id = ? OR $k.responsible_user_id = ?)", [$ctx->user_id, $ctx->user_id]];
}

function client_visible(Ctx $ctx, int $client_id): bool
{
    [$scope, $params] = client_scope($ctx);
    return (bool) val('SELECT 1 FROM ' . table('clients') . " c WHERE c.id = ? AND $scope", array_merge([$client_id], $params));
}

/** Zaposleni koji smeju biti odgovorna osoba ili izvršilac zadatka. */
function is_active_staff(int $user_id): bool
{
    return (bool) val('SELECT 1 FROM ' . table('members') . " WHERE user_id = ? AND status = 'active' AND role IN ('master', 'supervisor', 'user')", [$user_id]);
}
