<?php
/**
 * Ko radi i sa kojim dozvolama. Kontekst nastaje isključivo iz aktivnog
 * članstva u bazi; sve provere prava se rade na serveru.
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
    ) {
    }

    public function is_admin(): bool
    {
        return $this->role === 'admin';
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

/** Kontekst aktivnog člana, ili null ako korisnik nema aktivno članstvo. */
function load_ctx(int $user_id): ?Ctx
{
    if ($user_id <= 0) {
        return null;
    }
    $member = row('SELECT * FROM ' . table('members') . " WHERE user_id = ? AND status = 'active'", [$user_id]);
    $user = get_userdata($user_id);
    if (!$member || !$user) {
        return null;
    }
    $admin = $member['role'] === 'admin';
    return new Ctx($user_id, user_name($user_id), (string) $user->user_email, $member['role'], [
        'view' => $admin || (bool) $member['can_view'],
        'create' => $admin || (bool) $member['can_create'],
        'edit' => $admin || (bool) $member['can_edit'],
        'export' => $admin || (bool) $member['can_export'],
        // Osetljivi podaci traže izričitu dozvolu i za administratora.
        'sensitive' => (bool) $member['can_view_sensitive'],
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

function require_admin(Ctx $ctx): void
{
    if (!$ctx->is_admin()) {
        throw forbidden(__('Ova radnja je dostupna samo administratoru.', 'crm-platforma'));
    }
}
