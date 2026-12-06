<?php
/**
 * Korisnici: WordPress nalozi + članstvo u CRM-u (uloga, status, dozvole).
 * Nalog nastaje pozivnicom ili preko linka za prijavu uz odobrenje
 * administratora; otvorena registracija ne postoji.
 */

namespace CrmPlatforma;

defined('ABSPATH') || exit;

const MEMBER_ROLE = 'crm_member';
const INVITE_DAYS = 7;
const SIGNUP_OPTION = 'crm_platforma_signup_token';
const LOCK_WINDOW_MINUTES = 15;
const LOCK_MAX_FAILURES = 8;
const MAX_REQUESTS_PER_HOUR = 30;
const MAX_PENDING = 200;

/** @return array{role: string, can_export: bool, can_view_sensitive: bool} Uloga i dozvole iz formulara (samo uloge zaposlenih). */
function access_input(array $in): array
{
    $role = (string) ($in['role'] ?? 'user');
    if (!in_array($role, STAFF_ROLES, true)) {
        throw invalid(__('Nepoznata uloga.', 'crm-platforma'));
    }
    return ['role' => $role, 'can_export' => !empty($in['can_export']), 'can_view_sensitive' => !empty($in['can_view_sensitive'])];
}

/**
 * Članovi po grupi: 'staff' (master, supervizor, korisnik), 'pending' (zahtevi
 * za pristup) ili 'clients' (nalozi klijenata na portalu).
 *
 * @return array<int,array<string,mixed>>
 */
function list_members(Ctx $ctx, string $group = 'staff'): array
{
    $group === 'staff' ? require_supervisor($ctx) : require_admin($ctx);
    $where = match ($group) {
        'pending' => "m.status = 'pending'",
        'clients' => "m.role = 'client' AND m.status <> 'pending'",
        default => "m.status <> 'pending' AND m.role IN ('master', 'supervisor', 'user')",
    };
    $rows = rows('SELECT m.*, c.display_name AS client_name FROM ' . table('members') . ' m LEFT JOIN ' . table('clients') . " c ON c.id = m.client_id
                  WHERE $where ORDER BY m.status, m.created_at");
    $result = [];
    foreach ($rows as $m) {
        $user = get_userdata((int) $m['user_id']);
        if (!$user) {
            continue;
        }
        $m['name'] = user_name((int) $m['user_id']);
        $m['email'] = $user->user_email;
        $m['last_login'] = get_user_meta((int) $m['user_id'], 'crm_last_login', true) ?: null;
        $m['site_admin'] = is_site_admin((int) $m['user_id']);
        $result[] = $m;
    }
    if ($group !== 'pending') {
        $order = ['master' => 0, 'supervisor' => 1, 'user' => 2, 'client' => 3];
        usort($result, static fn($a, $b) => [$a['status'], $order[$a['role']] ?? 9, $a['name']] <=> [$b['status'], $order[$b['role']] ?? 9, $b['name']]);
    }
    return $result;
}

/** Uloga, dozvole i status zaposlenog. Uloga administratora sajta (master) menja se samo u WordPress-u. */
function update_member(Ctx $ctx, int $user_id, array $in): void
{
    require_admin($ctx);
    $before = row('SELECT * FROM ' . table('members') . " WHERE user_id = ? AND status <> 'pending' AND role IN ('master', 'supervisor', 'user')", [$user_id]);
    if (!$before) {
        throw not_found(__('Korisnik nije član.', 'crm-platforma'));
    }
    $status = ($in['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
    if (is_site_admin($user_id)) {
        // Masteru se menjaju samo dodatne dozvole (npr. JMBG); uloga i status ostaju.
        $next = ['role' => 'master', 'can_export' => true, 'can_view_sensitive' => !empty($in['can_view_sensitive'])];
        $status = 'active';
    } else {
        $next = access_input($in);
    }
    tx(static function () use ($ctx, $user_id, $next, $status, $before) {
        exec_sql('UPDATE ' . table('members') . ' SET role = ?, status = ?, can_export = ?, can_view_sensitive = ?, updated_at = ? WHERE user_id = ?',
            [$next['role'], $status, $next['can_export'], $next['can_view_sensitive'], now(), $user_id]);
        $name = user_name($user_id);
        $changes = [];
        if ($before['role'] !== $next['role']) {
            $changes[] = 'uloga: ' . role_labels()[$next['role']];
        }
        foreach (PERMISSIONS as $p) {
            if ((bool) $before[$p] !== $next[$p]) {
                $changes[] = permission_labels()[$p] . ': ' . ($next[$p] ? 'da' : 'ne');
            }
        }
        if ($changes) {
            audit($ctx->user_id, 'member.permissions_changed', 'member', $user_id, null,
                "Promenjena ovlašćenja korisnika $name — " . implode('; ', $changes), $next);
        }
        if ($before['status'] !== $status) {
            audit($ctx->user_id, $status === 'active' ? 'member.activated' : 'member.deactivated', 'member', $user_id, null,
                ($status === 'active' ? 'Aktiviran' : 'Deaktiviran') . " korisnik $name");
            if ($status === 'inactive') {
                // Deaktivacija odmah zatvara sve sesije korisnika.
                \WP_Session_Tokens::get_instance($user_id)->destroy_all();
            }
        }
    });
}

/** Novi WordPress nalog samo sa osnovnim pravom čitanja. */
function create_wp_user(string $email, string $first, string $last, string $password): int
{
    $login = 'crm_' . strtolower(wp_generate_password(10, false));
    $id = wp_insert_user([
        'user_login' => $login,
        'user_email' => $email,
        'user_pass' => $password,
        'first_name' => $first,
        'last_name' => $last,
        'display_name' => trim("$first $last"),
        'role' => MEMBER_ROLE,
    ]);
    if (is_wp_error($id)) {
        throw invalid($id->get_error_message());
    }
    return (int) $id;
}

function password_error(string $password): ?string
{
    if (mb_strlen($password) < 12) {
        return __('Lozinka mora imati najmanje 12 znakova.', 'crm-platforma');
    }
    if (mb_strlen($password) > 128) {
        return __('Lozinka može imati najviše 128 znakova.', 'crm-platforma');
    }
    return null;
}

// ---------- Pozivnice

/** @return array{email: string, first_name: string, last_name: string} */
function person_input(array $in): array
{
    $e = [];
    $email = strtolower(text_field($in, 'email', 200, $e));
    if (!is_email($email)) {
        $e['email'] = __('Neispravna email adresa.', 'crm-platforma');
    }
    $first = text_field($in, 'first_name', 80, $e);
    $last = text_field($in, 'last_name', 80, $e);
    if ($first === '') {
        $e['first_name'] = __('Unesite ime.', 'crm-platforma');
    }
    if ($last === '') {
        $e['last_name'] = __('Unesite prezime.', 'crm-platforma');
    }
    if ($e) {
        throw invalid(__('Proverite označena polja.', 'crm-platforma'), $e);
    }
    return ['email' => $email, 'first_name' => $first, 'last_name' => $last];
}

/**
 * Upis pozivnice i slanje poruke; token se čuva samo kao otisak.
 *
 * @return array{id: int, link: string, mailed: bool}
 */
function create_invitation(Ctx $ctx, array $person, array $access, ?int $client_id, string $summary): array
{
    $existing = get_user_by('email', $person['email']);
    if ($existing) {
        $status = val('SELECT status FROM ' . table('members') . ' WHERE user_id = ?', [$existing->ID]);
        if ($status === 'pending') {
            throw conflict(__('Ova osoba je već zatražila pristup. Odobrite zahtev u listi zahteva za pristup.', 'crm-platforma'));
        }
        if ($status || is_site_admin((int) $existing->ID)) {
            throw conflict(__('Korisnik sa ovom email adresom već ima nalog u CRM-u.', 'crm-platforma'));
        }
    }
    $token = random_token();
    $id = tx(static function () use ($ctx, $person, $access, $client_id, $token, $summary) {
        exec_sql('UPDATE ' . table('invitations') . ' SET revoked_at = ? WHERE email = ? AND accepted_at IS NULL AND revoked_at IS NULL', [now(), $person['email']]);
        $id = insert('invitations', $person + [
            'role' => $access['role'], 'can_export' => $access['can_export'], 'can_view_sensitive' => $access['can_view_sensitive'], 'client_id' => $client_id,
            'token_hash' => token_hash($token), 'expires_at' => wp_date('Y-m-d H:i:s', time() + INVITE_DAYS * DAY_IN_SECONDS),
            'created_by' => $ctx->user_id, 'created_at' => now(),
        ]);
        audit($ctx->user_id, 'member.invited', 'invitation', $id, $client_id, $summary);
        return $id;
    });
    $link = url('pozivnica/' . $token);
    $org = get_settings()['name'];
    $intro = $client_id ? "firma „{$org}“ vas poziva na svoj portal za klijente, gde pratite svoje projekte, šaljete dokumentaciju i poruke."
        : "pozvani ste da koristite CRM firme „{$org}“.";
    $mailed = wp_mail($person['email'], sprintf('Pozivnica — %s', $org),
        "Poštovani {$person['first_name']},\n\n$intro\n\nNalog aktivirate na sledećoj adresi (važi " . INVITE_DAYS . " dana):\n$link\n");
    return ['id' => $id, 'link' => $link, 'mailed' => (bool) $mailed];
}

/** Poziv zaposlenom (supervizor ili korisnik); samo master. */
function invite_user(Ctx $ctx, array $in): array
{
    require_admin($ctx);
    $person = person_input($in);
    $access = access_input($in);
    return create_invitation($ctx, $person, $access, null,
        "Poslata pozivnica: {$person['first_name']} {$person['last_name']} (" . role_labels()[$access['role']] . ')');
}

/** @return array<int,array<string,mixed>> */
function list_invitations(Ctx $ctx, ?int $client_id = null): array
{
    $client_id ? get_client_for_portal_admin($ctx, $client_id) : require_admin($ctx);
    return rows('SELECT id, email, first_name, last_name, role, client_id, expires_at, expires_at < ? AS expired FROM ' . table('invitations') . '
                 WHERE accepted_at IS NULL AND revoked_at IS NULL AND ' . ($client_id ? 'client_id = ?' : 'client_id IS NULL') . ' ORDER BY created_at DESC',
        $client_id ? [now(), $client_id] : [now()]);
}

function revoke_invitation(Ctx $ctx, int $id): void
{
    $inv = row('SELECT client_id FROM ' . table('invitations') . ' WHERE id = ? AND accepted_at IS NULL AND revoked_at IS NULL', [$id])
        ?? throw not_found(__('Pozivnica nije pronađena.', 'crm-platforma'));
    $inv['client_id'] ? get_client_for_portal_admin($ctx, (int) $inv['client_id']) : require_admin($ctx);
    exec_sql('UPDATE ' . table('invitations') . ' SET revoked_at = ? WHERE id = ?', [now(), $id]);
    audit($ctx->user_id, 'member.invitation_revoked', 'invitation', $id, $inv['client_id'] ? (int) $inv['client_id'] : null, 'Povučena pozivnica');
}

/** @return array<string,mixed>|null Važeća pozivnica za token, inače null. */
function find_invitation(string $token): ?array
{
    if (!preg_match('/^[A-Za-z0-9_-]{20,100}$/', $token)) {
        return null;
    }
    $inv = row('SELECT * FROM ' . table('invitations') . ' WHERE token_hash = ? AND accepted_at IS NULL AND revoked_at IS NULL AND expires_at > ?', [token_hash($token), now()]);
    if ($inv) {
        $inv['has_account'] = (bool) get_user_by('email', $inv['email']);
    }
    return $inv;
}

/** Novi korisnik postavlja lozinku; postojeći nalog samo dobija članstvo. */
function accept_invitation(string $token, string $password = ''): string
{
    $inv = find_invitation($token) ?? throw invalid(__('Pozivnica nije važeća ili je istekla. Zatražite novu od firme.', 'crm-platforma'));
    $user = get_user_by('email', $inv['email']);
    if (!$user && ($error = password_error($password))) {
        throw invalid($error, ['password' => $error]);
    }
    return tx(static function () use ($inv, $user, $password) {
        $locked = row('SELECT id FROM ' . table('invitations') . ' WHERE id = ? AND accepted_at IS NULL FOR UPDATE', [$inv['id']]);
        if (!$locked) {
            throw invalid(__('Pozivnica je već iskorišćena.', 'crm-platforma'));
        }
        $user_id = $user ? (int) $user->ID : create_wp_user($inv['email'], $inv['first_name'], $inv['last_name'], $password);
        exec_sql('INSERT INTO ' . table('members') . ' (user_id, role, status, can_export, can_view_sensitive, client_id, created_at, updated_at)
                  VALUES (?, ?, \'active\', ?, ?, ?, ?, ?)
                  ON DUPLICATE KEY UPDATE role = VALUES(role), status = \'active\', can_export = VALUES(can_export),
                    can_view_sensitive = VALUES(can_view_sensitive), client_id = VALUES(client_id), updated_at = VALUES(updated_at)', [
            $user_id, $inv['role'], $inv['can_export'], $inv['can_view_sensitive'], $inv['client_id'], now(), now(),
        ]);
        exec_sql('UPDATE ' . table('invitations') . ' SET accepted_at = ? WHERE id = ?', [now(), $inv['id']]);
        audit($user_id, 'member.joined', 'member', $user_id, $inv['client_id'] ? (int) $inv['client_id'] : null,
            "{$inv['first_name']} {$inv['last_name']} je prihvatio/la pozivnicu (" . role_labels()[$inv['role']] . ')');
        return $inv['email'];
    });
}

// ---------- Link za prijavu i zahtevi za pristup

function signup_link(Ctx $ctx): ?string
{
    require_admin($ctx);
    $token = (string) get_option(SIGNUP_OPTION, '');
    return $token !== '' ? url('registracija/' . $token) : null;
}

/** Uključi (zadrži postojeći), napravi novi (stari prestaje da važi) ili isključi. */
function set_signup_link(Ctx $ctx, string $mode): ?string
{
    require_admin($ctx);
    $existing = (string) get_option(SIGNUP_OPTION, '');
    if (!in_array($mode, ['enable', 'regenerate', 'disable'], true)) {
        throw invalid('Nepoznata radnja.');
    }
    $token = $mode === 'disable' ? '' : ($mode === 'enable' && $existing !== '' ? $existing : random_token());
    if ($token !== $existing) {
        update_option(SIGNUP_OPTION, $token, false);
        [$action, $summary] = $mode === 'disable' ? ['signup_link.disabled', 'Isključen link za prijavu korisnika']
            : ($existing !== '' ? ['signup_link.regenerated', 'Napravljen novi link za prijavu korisnika (prethodni više ne važi)']
                : ['signup_link.enabled', 'Uključen link za prijavu korisnika']);
        audit($ctx->user_id, $action, 'settings', null, null, $summary);
    }
    return $token !== '' ? url('registracija/' . $token) : null;
}

function signup_token_valid(string $token): bool
{
    $current = (string) get_option(SIGNUP_OPTION, '');
    return $current !== '' && preg_match('/^[A-Za-z0-9_-]{20,100}$/', $token) && hash_equals($current, $token);
}

const BAD_PASSWORD = 'Prijava nije uspela. Ako već imate nalog sa ovom email adresom, unesite njegovu postojeću lozinku.';

/** Zahtev za pristup preko linka. Do odobrenja nalog nema pristup podacima. */
function request_access(string $token, array $in): void
{
    if (!signup_token_valid($token)) {
        throw invalid(__('Link za prijavu nije važeći. Zatražite novi od administratora.', 'crm-platforma'));
    }
    $e = [];
    $first = text_field($in, 'first_name', 80, $e);
    $last = text_field($in, 'last_name', 80, $e);
    $email = strtolower(text_field($in, 'email', 200, $e));
    $password = isset($in['password']) && is_string($in['password']) ? $in['password'] : '';
    if ($first === '') {
        $e['first_name'] = __('Unesite ime.', 'crm-platforma');
    }
    if ($last === '') {
        $e['last_name'] = __('Unesite prezime.', 'crm-platforma');
    }
    if (!is_email($email)) {
        $e['email'] = __('Neispravna email adresa.', 'crm-platforma');
    }
    if ($error = password_error($password)) {
        $e['password'] = $error;
    }
    if ($e) {
        throw invalid(__('Proverite označena polja.', 'crm-platforma'), $e);
    }
    $load = row("SELECT SUM(created_at > ?) AS recent, COUNT(*) AS pending FROM " . table('members') . " WHERE status = 'pending'",
        [wp_date('Y-m-d H:i:s', time() - HOUR_IN_SECONDS)]);
    if ((int) $load['recent'] >= MAX_REQUESTS_PER_HOUR || (int) $load['pending'] >= MAX_PENDING) {
        throw invalid(__('Trenutno nije moguće primiti nove zahteve. Pokušajte kasnije.', 'crm-platforma'));
    }
    // Postojeći nalog dokazuje vlasništvo lozinkom, uz isto zaključavanje kao pri prijavi.
    $user = get_user_by('email', $email);
    if ($user) {
        if (is_locked_out($email)) {
            throw invalid(__('Previše neuspelih pokušaja. Pokušajte ponovo za 15 minuta.', 'crm-platforma'));
        }
        $ok = wp_check_password($password, $user->user_pass, $user->ID);
        record_login_attempt($email, $ok);
        if (!$ok) {
            throw invalid(__(BAD_PASSWORD, 'crm-platforma'));
        }
        $status = val('SELECT status FROM ' . table('members') . ' WHERE user_id = ?', [$user->ID]);
        if ($status === 'active') {
            throw conflict(__('Već imate pristup. Prijavite se.', 'crm-platforma'));
        }
        if ($status === 'pending') {
            throw conflict(__('Vaš zahtev već čeka odobrenje administratora.', 'crm-platforma'));
        }
        if ($status === 'inactive') {
            throw invalid(__('Vaš pristup je isključen. Obratite se administratoru.', 'crm-platforma'));
        }
    }
    tx(static function () use ($user, $email, $first, $last, $password) {
        $user_id = $user ? (int) $user->ID : create_wp_user($email, $first, $last, $password);
        insert('members', [
            'user_id' => $user_id, 'role' => 'user', 'status' => 'pending', 'can_export' => 0, 'can_view_sensitive' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        audit($user_id, 'member.requested', 'member', $user_id, null, "Zahtev za pristup: $first $last");
    });
    notify_admins_about_request("$first $last");
}

function notify_admins_about_request(string $name): void
{
    $org = get_settings()['name'];
    foreach (get_users(['capability' => 'manage_options']) as $user) {
        if ($user) {
            wp_mail($user->user_email, "CRM — novi zahtev za pristup ($org)",
                "$name je zatražio/la pristup CRM-u firme „{$org}“.\n\nZahtev pregledajte i odobrite ili odbijte:\n" . url('administracija') . "\n");
        }
    }
}

function count_access_requests(Ctx $ctx): int
{
    return $ctx->is_admin() ? (int) val('SELECT COUNT(*) FROM ' . table('members') . " WHERE status = 'pending'") : 0;
}

function approve_access_request(Ctx $ctx, int $user_id, array $in): void
{
    require_admin($ctx);
    $g = access_input($in);
    tx(static function () use ($ctx, $user_id, $g) {
        $updated = exec_sql('UPDATE ' . table('members') . " SET status = 'active', role = ?, can_export = ?, can_view_sensitive = ?, updated_at = ?
                  WHERE user_id = ? AND status = 'pending'", [$g['role'], $g['can_export'], $g['can_view_sensitive'], now(), $user_id]);
        if (!$updated) {
            throw not_found(__('Zahtev nije pronađen ili je već obrađen.', 'crm-platforma'));
        }
        $granted = array_map(static fn($p) => permission_labels()[$p], array_values(array_filter(PERMISSIONS, static fn($p) => $g[$p])));
        audit($ctx->user_id, 'member.approved', 'member', $user_id, null,
            'Odobren pristup: ' . user_name($user_id) . ' (' . role_labels()[$g['role']] . ($granted ? '; ' . implode(', ', $granted) : '') . ')', $g);
    });
}

/** Odbijen zahtev se uklanja; WordPress nalog ostaje, bez pristupa CRM-u. */
function reject_access_request(Ctx $ctx, int $user_id): void
{
    require_admin($ctx);
    $name = user_name($user_id);
    if (!exec_sql('DELETE FROM ' . table('members') . " WHERE user_id = ? AND status = 'pending'", [$user_id])) {
        throw not_found(__('Zahtev nije pronađen ili je već obrađen.', 'crm-platforma'));
    }
    audit($ctx->user_id, 'member.rejected', 'member', $user_id, null, "Odbijen zahtev za pristup: $name");
}

function pending_request_exists(int $user_id): bool
{
    return (bool) val('SELECT 1 FROM ' . table('members') . " WHERE user_id = ? AND status = 'pending'", [$user_id]);
}

// ---------- Prijava: zaključavanje naloga i poslednja prijava

function is_locked_out(string $email): bool
{
    $email = strtolower($email);
    $since = wp_date('Y-m-d H:i:s', time() - LOCK_WINDOW_MINUTES * MINUTE_IN_SECONDS);
    $last_ok = val('SELECT MAX(created_at) FROM ' . table('login_attempts') . ' WHERE email = ? AND succeeded = 1', [$email]);
    $failures = (int) val('SELECT COUNT(*) FROM ' . table('login_attempts') . ' WHERE email = ? AND succeeded = 0 AND created_at > ? AND created_at > COALESCE(?, \'1000-01-01\')',
        [$email, $since, $last_ok]);
    return $failures >= LOCK_MAX_FAILURES;
}

function record_login_attempt(string $email, bool $succeeded): void
{
    insert('login_attempts', ['email' => strtolower($email), 'succeeded' => $succeeded, 'created_at' => now()]);
    exec_sql('DELETE FROM ' . table('login_attempts') . ' WHERE created_at < ?', [wp_date('Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS)]);
}

/** Email naloga za uneti identifikator (korisničko ime ili email). */
function login_email(string $identifier): string
{
    $identifier = trim($identifier);
    $user = is_email($identifier) ? get_user_by('email', $identifier) : get_user_by('login', $identifier);
    return strtolower($user ? $user->user_email : $identifier);
}

/**
 * Zaključavanje po nalogu, nezavisno od IP adrese: posle LOCK_MAX_FAILURES
 * neuspelih pokušaja u LOCK_WINDOW_MINUTES minuta odbija se i ispravna lozinka.
 * Važi za svaku WordPress prijavu na sajtu.
 */
function lockout_filter($user, $username)
{
    if (is_string($username) && $username !== '' && is_locked_out(login_email($username))) {
        return new \WP_Error('crm_locked', __('Previše neuspelih pokušaja. Pokušajte ponovo za 15 minuta.', 'crm-platforma'));
    }
    return $user;
}

function hook_users(): void
{
    add_filter('authenticate', __NAMESPACE__ . '\\lockout_filter', 99, 2);
    add_action('wp_login_failed', static function ($username) {
        if (is_string($username) && $username !== '') {
            record_login_attempt(login_email($username), false);
        }
    });
    add_action('wp_login', static function ($login, $user) {
        record_login_attempt($user->user_email, true);
        update_user_meta($user->ID, 'crm_last_login', now());
    }, 10, 2);
    // Korisnici samo sa CRM ulogom nemaju šta da traže u WordPress administraciji.
    add_action('admin_init', static function () {
        if (wp_doing_ajax() || !is_user_logged_in()) {
            return;
        }
        $user = wp_get_current_user();
        if (in_array(MEMBER_ROLE, (array) $user->roles, true) && !current_user_can('edit_posts')) {
            wp_safe_redirect(url());
            exit;
        }
    });
    add_filter('show_admin_bar', static fn($show) => in_array(MEMBER_ROLE, (array) wp_get_current_user()->roles, true) ? false : $show);
}
