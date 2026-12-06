<?php
/**
 * Životni ciklus plugina i aplikacija na adresi /crm: rute, provera prijave
 * i prava, obrada formulara (uz WordPress nonce) i prikaz stranica.
 */

namespace CrmPlatforma;

defined('ABSPATH') || exit;

// ---------- Životni ciklus

function activate(): void
{
    migrate();
    add_role(MEMBER_ROLE, 'CRM korisnik', ['read' => true]);
    // Ko aktivira plugin postaje prvi administrator CRM-a.
    $user = get_current_user_id();
    if ($user && current_user_can('manage_options') && !val('SELECT 1 FROM ' . table('members') . " WHERE role = 'admin' AND status = 'active'")) {
        grant_admin($user, 'Administrator dodeljen pri aktivaciji plugina');
    }
    register_rewrite();
    flush_rewrite_rules();
}

function deactivate(): void
{
    flush_rewrite_rules();
}

function grant_admin(int $user_id, string $summary): void
{
    exec_sql('INSERT INTO ' . table('members') . " (user_id, role, status, can_view, can_create, can_edit, can_export, can_view_sensitive, created_at, updated_at)
              VALUES (?, 'admin', 'active', 1, 1, 1, 1, 0, ?, ?)
              ON DUPLICATE KEY UPDATE role = 'admin', status = 'active', updated_at = VALUES(updated_at)", [$user_id, now(), now()]);
    audit($user_id, 'member.admin_granted', 'member', $user_id, null, $summary);
}

function boot(): void
{
    load_plugin_textdomain('crm-platforma', false, dirname(plugin_basename(CRM_PLATFORMA_FILE)) . '/languages');
    if ((int) get_option(DB_VERSION_OPTION, 0) < max(array_keys(migrations()))) {
        migrate();
    }
    hook_users();
    add_action('init', __NAMESPACE__ . '\\register_rewrite');
    add_filter('query_vars', static fn($vars) => array_merge($vars, ['crm_app', 'crm_route']));
    add_action('template_redirect', __NAMESPACE__ . '\\dispatch', 0);
    hook_admin();
}

function register_rewrite(): void
{
    add_rewrite_rule('^' . preg_quote(app_slug(), '#') . '(?:/(.*?))?/?$', 'index.php?crm_app=1&crm_route=$matches[1]', 'top');
}

// ---------- Pomoćne funkcije za odgovor

final class Redirect extends \Exception
{
    public function __construct(public string $to)
    {
        parent::__construct('redirect');
    }
}

function redirect(string $to): never
{
    throw new Redirect($to);
}

function flash(string $tone, string $message): void
{
    if ($uid = get_current_user_id()) {
        set_transient("crm_flash_$uid", ['tone' => $tone, 'message' => $message], 120);
    }
}

function take_flash(): ?array
{
    $uid = get_current_user_id();
    $flash = $uid ? get_transient("crm_flash_$uid") : false;
    if ($flash) {
        delete_transient("crm_flash_$uid");
    }
    return $flash ?: null;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Prijavljen član sa aktivnim članstvom, inače preusmeravanje. */
function require_member(): Ctx
{
    if (!is_user_logged_in()) {
        $here = (is_ssl() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '');
        redirect(url('prijava', ['next' => $here]));
    }
    return current_ctx() ?? redirect(url('bez-pristupa'));
}

function page(Ctx $ctx, string $title, string $content): string
{
    return view('layout', ['ctx' => $ctx, 'title' => $title, 'content' => $content, 'flash' => take_flash(),
        'settings' => get_settings(), 'requests' => count_access_requests($ctx)]);
}

function auth_page(string $title, string $content): string
{
    return view('auth', ['title' => $title, 'content' => $content]);
}

// ---------- Glavni ulaz

function dispatch(): void
{
    if (!get_query_var('crm_app')) {
        return;
    }
    nocache_headers();
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    $segments = array_values(array_filter(explode('/', trim((string) get_query_var('crm_route'), '/')), 'strlen'));
    try {
        if (is_post() && !wp_verify_nonce((string) req('_crm_nonce'), 'crm_platforma')) {
            status_header(403);
            echo auth_page(__('Sesija je istekla', 'crm-platforma'), alert('warning', __('Obrazac je zastareo', 'crm-platforma'),
                e(__('Vratite se, osvežite stranicu i pokušajte ponovo.', 'crm-platforma'))));
            exit;
        }
        $html = route($segments);
        if ($html !== null) {
            echo $html;
        }
    } catch (Redirect $r) {
        wp_safe_redirect($r->to, 303);
    } catch (AppError $e) {
        if ($e->kind === 'forbidden') {
            flash('error', $e->getMessage());
            wp_safe_redirect(url(), 303);
        } else {
            status_header($e->kind === 'not_found' ? 404 : 422);
            echo auth_page(__('Nije pronađeno', 'crm-platforma'), alert('warning', $e->getMessage())
                . '<p class="mt-4 text-center text-sm"><a class="text-brand-700 hover:underline" href="' . esc_url(url()) . '">' . e(__('Nazad na početnu', 'crm-platforma')) . '</a></p>');
        }
    } catch (\Throwable $e) {
        error_log('CRM platforma: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        status_header(500);
        echo auth_page(__('Greška', 'crm-platforma'), alert('error', __('Došlo je do greške', 'crm-platforma'),
            e(__('Stranica trenutno ne može da se prikaže. Pokušajte ponovo; ako se greška ponavlja, obratite se administratoru.', 'crm-platforma'))));
    }
    exit;
}

/** @param array<int,string> $s Delovi putanje posle /crm/. */
function route(array $s): ?string
{
    $first = $s[0] ?? '';
    $id = isset($s[1]) ? positive_int($s[1]) : null;
    return match (true) {
        $s === [] => dashboard_page(require_member()),
        $s === ['prijava'] => login_page(),
        $s === ['odjava'] => logout_action(),
        $first === 'pozivnica' && count($s) === 2 => invitation_page($s[1]),
        $first === 'registracija' && count($s) === 2 => signup_page($s[1]),
        $s === ['bez-pristupa'] => no_access_page(),
        $s === ['klijenti'] => clients_page(require_member()),
        $s === ['klijenti', 'novi'] => client_form_page(require_member(), null),
        $s === ['klijenti', 'uvoz'] => import_page(require_member()),
        $first === 'klijenti' && $id && count($s) === 2 => client_page(require_member(), $id),
        $first === 'klijenti' && $id && ($s[2] ?? '') === 'izmena' && count($s) === 3 => client_form_page(require_member(), $id),
        $s === ['saradnje'] => collaborations_page(require_member()),
        $s === ['saradnje', 'nova'] => collaboration_form_page(require_member(), null),
        $first === 'saradnje' && $id && count($s) === 2 => collaboration_form_page(require_member(), $id),
        $s === ['izvestaji'] => reports_page(require_member()),
        $s === ['izvestaji', 'izvoz'] => export_action(require_member()),
        $s === ['administracija'] => admin_page(require_member()),
        $s === ['podesavanja'] => settings_page(require_member()),
        default => throw not_found(__('Stranica nije pronađena.', 'crm-platforma')),
    };
}

// ---------- Prijava, pozivnice, zahtevi za pristup

function safe_next(string $next): string
{
    return str_starts_with($next, url()) || str_starts_with($next, home_url('/?crm_app=1')) ? $next : url();
}

function login_page(): string
{
    if (is_user_logged_in() && !is_post()) {
        redirect(url());
    }
    $error = '';
    $email = (string) (is_post() ? req('email') : query_arg('email'));
    $next = safe_next((string) req('next', query_arg('next')));
    if (is_post()) {
        $user = wp_signon(['user_login' => $email, 'user_password' => (string) ($_POST['password'] ?? ''), 'remember' => true], is_ssl());
        if (!is_wp_error($user)) {
            redirect($next);
        }
        $error = $user->get_error_code() === 'crm_locked' ? $user->get_error_message() : __('Pogrešna email adresa ili lozinka.', 'crm-platforma');
    }
    return auth_page(__('Prijava', 'crm-platforma'), view('login', ['error' => $error, 'email' => $email, 'next' => $next]));
}

function logout_action(): ?string
{
    if (is_post()) {
        wp_logout();
    }
    redirect(url('prijava'));
}

function invitation_page(string $token): string
{
    $inv = find_invitation($token);
    $errors = [];
    $error = '';
    if ($inv && is_post()) {
        $password = (string) ($_POST['password'] ?? '');
        if (!$inv['has_account'] && $password !== (string) ($_POST['confirm'] ?? '')) {
            $error = __('Lozinke se ne podudaraju.', 'crm-platforma');
        } else {
            try {
                $email = accept_invitation($token, $password);
                return auth_page(__('Nalog je aktiviran', 'crm-platforma'), alert('success', __('Nalog je aktiviran', 'crm-platforma'),
                    e(__('Sada se prijavite svojom email adresom i lozinkom.', 'crm-platforma')))
                    . '<a class="mt-4 ' . btn('primary', 'w-full') . '" href="' . esc_url(url('prijava', ['email' => $email])) . '">' . e(__('Na prijavu', 'crm-platforma')) . '</a>');
            } catch (AppError $e) {
                $error = $e->getMessage();
                $errors = $e->details['fields'] ?? [];
            }
        }
    }
    return auth_page(__('Pozivnica', 'crm-platforma'), view('invitation', ['inv' => $inv, 'error' => $error, 'errors' => $errors]));
}

function signup_page(string $token): string
{
    $valid = signup_token_valid($token);
    $values = ['first_name' => '', 'last_name' => '', 'email' => ''];
    $error = '';
    $errors = [];
    if ($valid && is_post()) {
        $values = ['first_name' => (string) req('first_name'), 'last_name' => (string) req('last_name'), 'email' => (string) req('email')];
        $password = (string) ($_POST['password'] ?? '');
        if (mb_strlen($password) >= 12 && $password !== (string) ($_POST['confirm'] ?? '')) {
            $error = __('Lozinke se ne podudaraju.', 'crm-platforma');
        } else {
            try {
                request_access($token, $values + ['password' => $password]);
                return auth_page(__('Zahtev je poslat', 'crm-platforma'), alert('success', __('Zahtev je poslat', 'crm-platforma'),
                    e(sprintf(__('Administrator će pregledati vaš zahtev. Kada ga odobri, prijavite se adresom %s i lozinkom koju ste upravo uneli.', 'crm-platforma'), $values['email'])))
                    . '<a class="mt-4 ' . btn('primary', 'w-full') . '" href="' . esc_url(url('prijava', ['email' => $values['email']])) . '">' . e(__('Na prijavu', 'crm-platforma')) . '</a>');
            } catch (AppError $e) {
                $error = $e->getMessage();
                $errors = $e->details['fields'] ?? [];
            }
        }
    }
    return auth_page(__('Zahtev za pristup', 'crm-platforma'), view('signup', ['valid' => $valid, 'values' => $values, 'error' => $error, 'errors' => $errors]));
}

function no_access_page(): string
{
    if (!is_user_logged_in()) {
        redirect(url('prijava'));
    }
    if (current_ctx()) {
        redirect(url());
    }
    return auth_page(__('Nema pristupa', 'crm-platforma'), view('no-access', [
        'email' => wp_get_current_user()->user_email,
        'pending' => pending_request_exists(get_current_user_id()),
        'wp_admin' => current_user_can('manage_options'),
    ]));
}

// ---------- Aplikacija

function dashboard_page(Ctx $ctx): string
{
    $data = $ctx->can('view') ? dashboard($ctx) : null;
    return page($ctx, __('Početna', 'crm-platforma'), view('dashboard', ['ctx' => $ctx, 'data' => $data, 'requests' => count_access_requests($ctx)]));
}

const CLIENT_FILTERS = ['q', 'type', 'status', 'activity_id', 'production_id', 'municipality', 'responsible_user_id', 'jmbg'];

function clients_page(Ctx $ctx): string
{
    $f = [];
    foreach (CLIENT_FILTERS as $key) {
        $f[$key] = query_arg($key);
    }
    $f['page'] = max((int) query_arg('page'), 1);
    $error = '';
    try {
        $result = list_clients($ctx, $f);
    } catch (AppError $e) {
        if ($e->kind !== 'invalid') {
            throw $e;
        }
        $error = $e->getMessage();
        $result = ['rows' => [], 'total' => 0, 'page' => 1, 'per_page' => 50];
    }
    return page($ctx, __('Klijenti', 'crm-platforma'), view('clients', ['ctx' => $ctx, 'f' => $f, 'result' => $result, 'error' => $error, 'lookups' => lookups()]));
}

/** Vrednosti formulara iz postojećeg klijenta. */
function client_values(array $c): array
{
    return [
        'type' => $c['type'], 'status' => $c['status'], 'first_name' => $c['first_name'] ?? '', 'last_name' => $c['last_name'] ?? '',
        'company_name' => $c['company_name'] ?? '', 'jmbg' => '', 'registration_number' => $c['registration_number'] ?? '',
        'tax_number' => $c['tax_number'] ?? '', 'bpg' => $c['bpg'] ?? '', 'phone' => $c['phone'] ?? '', 'email' => $c['email'] ?? '',
        'address' => $c['address'] ?? '', 'city' => $c['city'] ?? '', 'municipality' => $c['municipality'] ?? '',
        'activity_id' => $c['activity_id'] ?? '', 'responsible_user_id' => $c['responsible_user_id'] ?? '',
        'linked_person_id' => $c['linked_person_id'] ?? '', 'first_contact_date' => $c['first_contact_date'] ?? '', 'note' => $c['note'] ?? '',
        'agricultural' => $c['type'] !== 'farm' && ($c['bpg'] || $c['productions']),
        'production_ids' => array_map(static fn($p) => (int) $p['id'], $c['productions']),
        'primary_production_id' => (string) (array_values(array_filter($c['productions'], static fn($p) => $p['is_primary']))[0]['id'] ?? ''),
    ];
}

function client_form_page(Ctx $ctx, ?int $id): string
{
    require_perm($ctx, $id ? 'edit' : 'create');
    $client = $id ? get_client($ctx, $id) : null;
    $values = $client ? client_values($client) : ['type' => 'person', 'status' => 'potential', 'responsible_user_id' => $ctx->user_id, 'production_ids' => []];
    $errors = [];
    $error = '';
    $duplicates = null;
    if (is_post()) {
        $values = wp_unslash($_POST);
        unset($values['_crm_nonce'], $values['crm_action'], $values['_wp_http_referer']);
        $values['production_ids'] = array_map('intval', (array) ($values['production_ids'] ?? []));
        try {
            if ($id) {
                update_client($ctx, $id, $values, !empty($_POST['confirm_duplicates']));
                flash('success', __('Izmene su sačuvane.', 'crm-platforma'));
            } else {
                $id = create_client($ctx, $values, !empty($_POST['confirm_duplicates']));
                flash('success', __('Klijent je dodat.', 'crm-platforma'));
            }
            redirect(url("klijenti/$id"));
        } catch (AppError $e) {
            if ($e->kind === 'conflict') {
                $duplicates = $e->details;
            } elseif ($e->kind === 'invalid') {
                $errors = $e->details['fields'] ?? [];
                $error = $e->getMessage();
            } else {
                throw $e;
            }
        }
        $values['jmbg'] = '';
    }
    $title = $client ? sprintf(__('Izmena: %s', 'crm-platforma'), $client['display_name']) : __('Novi klijent', 'crm-platforma');
    return page($ctx, $title, view('client-form', [
        'ctx' => $ctx, 'id' => $id, 'title' => $title, 'v' => $values, 'errors' => $errors, 'error' => $error, 'duplicates' => $duplicates,
        'lookups' => lookups(), 'persons' => client_options($ctx, 'person'), 'has_jmbg' => (bool) ($client['has_jmbg'] ?? false),
    ]));
}

function client_page(Ctx $ctx, int $id): string
{
    $revealed = null;
    if (is_post()) {
        $action = (string) req('crm_action');
        if ($action === 'status') {
            set_client_status($ctx, $id, (string) req('status'));
            flash('success', __('Status je promenjen.', 'crm-platforma'));
            redirect(url("klijenti/$id"));
        }
        if ($action === 'reveal_jmbg') {
            $revealed = reveal_jmbg($ctx, $id);
        }
    }
    $client = get_client($ctx, $id);
    $tab = in_array(query_arg('tab'), ['saradnje', 'aktivnosti', 'dokumentacija'], true) ? query_arg('tab') : 'osnovni';
    $extra = match ($tab) {
        'saradnje' => ['collaborations' => list_collaborations($ctx, ['client_id' => $id])],
        'aktivnosti' => ['audit' => list_audit($ctx, $id, 1, 100)],
        default => [],
    };
    return page($ctx, $client['display_name'], view('client', ['ctx' => $ctx, 'c' => $client, 'tab' => $tab, 'revealed' => $revealed] + $extra));
}

function collaborations_page(Ctx $ctx): string
{
    $f = ['q' => query_arg('q'), 'status' => query_arg('status'), 'service_id' => query_arg('service_id'), 'responsible_user_id' => query_arg('responsible_user_id')];
    return page($ctx, __('Saradnje', 'crm-platforma'), view('collaborations', ['ctx' => $ctx, 'f' => $f, 'rows' => list_collaborations($ctx, $f), 'lookups' => lookups()]));
}

function collaboration_form_page(Ctx $ctx, ?int $id): string
{
    $k = $id ? get_collaboration($ctx, $id) : null;
    if (!$id) {
        require_perm($ctx, 'create');
    }
    $values = $k ?: ['client_id' => query_arg('klijent'), 'status' => 'planned', 'currency' => get_settings()['currency'], 'responsible_user_id' => $ctx->user_id];
    $errors = [];
    $error = '';
    if (is_post()) {
        $action = (string) req('crm_action');
        try {
            if ($action === 'status' && $id) {
                set_collaboration_status($ctx, $id, (string) req('status'));
                flash('success', __('Status je promenjen.', 'crm-platforma'));
                redirect(url("saradnje/$id"));
            }
            $values = wp_unslash($_POST);
            if ($id) {
                $values['client_id'] = $k['client_id'];
                update_collaboration($ctx, $id, $values);
                flash('success', __('Izmene su sačuvane.', 'crm-platforma'));
                redirect(url("klijenti/{$k['client_id']}", ['tab' => 'saradnje']));
            }
            create_collaboration($ctx, $values);
            flash('success', __('Saradnja je dodata.', 'crm-platforma'));
            redirect(url('klijenti/' . (int) $values['client_id'], ['tab' => 'saradnje']));
        } catch (AppError $e) {
            if ($e->kind !== 'invalid') {
                throw $e;
            }
            $errors = $e->details['fields'] ?? [];
            $error = $e->getMessage();
        }
    }
    $clients = $k ? [['id' => (int) $k['client_id'], 'name' => $k['client_name']]] : client_options($ctx);
    return page($ctx, $k ? $k['title'] : __('Nova saradnja', 'crm-platforma'), view('collaboration-form', [
        'ctx' => $ctx, 'k' => $k, 'v' => $values, 'errors' => $errors, 'error' => $error, 'clients' => $clients, 'lookups' => lookups(),
        'readonly' => $k && !$ctx->can('edit'),
    ]));
}

function report_query(): array
{
    return ['from' => query_arg('from'), 'to' => query_arg('to'), 'status' => query_arg('status'),
        'activity_id' => query_arg('activity_id'), 'responsible_user_id' => query_arg('responsible_user_id')];
}

function reports_page(Ctx $ctx): string
{
    $key = in_array(query_arg('report'), REPORT_KEYS, true) ? query_arg('report') : 'total';
    $q = report_query();
    $error = '';
    $report = null;
    try {
        $report = run_report($ctx, $key, $q);
    } catch (AppError $e) {
        if ($e->kind !== 'invalid') {
            throw $e;
        }
        $error = $e->getMessage();
    }
    return page($ctx, __('Izveštaji', 'crm-platforma'), view('reports', ['ctx' => $ctx, 'key' => $key, 'q' => $q, 'report' => $report, 'error' => $error, 'lookups' => lookups()]));
}

function export_action(Ctx $ctx): ?string
{
    if (!wp_verify_nonce(query_arg('_wpnonce'), 'crm_export')) {
        throw forbidden(__('Link za izvoz je istekao. Osvežite stranicu izveštaja.', 'crm-platforma'));
    }
    $file = export_report($ctx, query_arg('report'), report_query(), query_arg('format'));
    header('Content-Type: ' . $file['type']);
    header('Content-Disposition: attachment; filename="' . $file['filename'] . '"');
    header('Content-Length: ' . strlen($file['data']));
    echo $file['data'];
    return null;
}

function import_page(Ctx $ctx): string
{
    require_perm($ctx, 'create');
    $state = ['step' => 1, 'error' => '', 'fields' => import_fields()];
    if (is_post()) {
        $action = (string) req('crm_action');
        $import_id = (string) req('import_id');
        try {
            if ($action === 'upload') {
                $file = $_FILES['file'] ?? null;
                if (!$file || ($file['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
                    throw invalid(__('Izaberite datoteku.', 'crm-platforma'));
                }
                $parsed = parse_import_file((string) $file['name'], (string) $file['tmp_name'], (int) $file['size']);
                $state = ['step' => 2, 'import_id' => store_import($ctx, $parsed), 'parsed' => $parsed, 'mapping' => suggest_mapping($parsed['columns'])] + $state;
            } else {
                $parsed = load_import($ctx, $import_id);
                $mapping = array_map('strval', (array) ($_POST['map'] ?? []));
                if ($action === 'preview') {
                    $state = ['step' => 3, 'import_id' => $import_id, 'parsed' => $parsed, 'mapping' => $mapping,
                        'analysis' => preview_import($ctx, $mapping, $parsed)] + $state;
                } elseif ($action === 'commit') {
                    $report = commit_import($ctx, $mapping, $parsed, !empty($_POST['include_warnings']));
                    discard_import($ctx, $import_id);
                    $state = ['step' => 4, 'report' => $report] + $state;
                } elseif ($action === 'remap') {
                    $state = ['step' => 2, 'import_id' => $import_id, 'parsed' => $parsed, 'mapping' => $mapping] + $state;
                }
            }
        } catch (AppError $e) {
            if ($e->kind !== 'invalid') {
                throw $e;
            }
            $state['error'] = $e->getMessage();
            if (isset($parsed) && $action !== 'upload') {
                $state = ['step' => 2, 'import_id' => $import_id, 'parsed' => $parsed, 'mapping' => $mapping ?? []] + $state;
            }
        }
    }
    return page($ctx, __('Uvoz klijenata', 'crm-platforma'), view('import', ['ctx' => $ctx] + $state));
}

function admin_page(Ctx $ctx): string
{
    require_admin($ctx);
    $tab = in_array(query_arg('tab'), ['usluge', 'sifarnici', 'aktivnosti'], true) ? query_arg('tab') : 'korisnici';
    $notice = null;
    $errors = [];
    if (is_post()) {
        $action = (string) req('crm_action');
        $uid = positive_int(req('user_id')) ?? 0;
        $item = positive_int(req('id'));
        try {
            switch ($action) {
                case 'update_member':
                    update_member($ctx, $uid, wp_unslash($_POST));
                    flash('success', __('Pristup je izmenjen.', 'crm-platforma'));
                    break;
                case 'invite':
                    $result = invite_user($ctx, wp_unslash($_POST));
                    set_transient('crm_invite_' . $ctx->user_id, $result, 300);
                    break;
                case 'revoke_invitation':
                    revoke_invitation($ctx, (int) $item);
                    flash('success', __('Pozivnica je povučena.', 'crm-platforma'));
                    break;
                case 'signup_link':
                    set_signup_link($ctx, (string) req('mode'));
                    flash('success', __('Link za prijavu je ažuriran.', 'crm-platforma'));
                    break;
                case 'approve':
                    approve_access_request($ctx, $uid, wp_unslash($_POST));
                    flash('success', sprintf(__('Pristup je odobren: %s.', 'crm-platforma'), user_name($uid)));
                    break;
                case 'reject':
                    reject_access_request($ctx, $uid);
                    flash('success', __('Zahtev je odbijen.', 'crm-platforma'));
                    break;
                case 'save_service':
                    save_service($ctx, $item, wp_unslash($_POST));
                    flash('success', __('Usluga je sačuvana.', 'crm-platforma'));
                    break;
                case 'service_active':
                    set_service_active($ctx, (int) $item, (bool) req('active'));
                    flash('success', __('Status usluge je promenjen.', 'crm-platforma'));
                    break;
                case 'save_lookup':
                    save_lookup($ctx, (string) req('kind'), $item, (string) req('name'));
                    flash('success', __('Sačuvano.', 'crm-platforma'));
                    break;
                case 'lookup_active':
                    save_lookup($ctx, (string) req('kind'), $item, null, (bool) req('active'));
                    flash('success', __('Sačuvano.', 'crm-platforma'));
                    break;
            }
            redirect(url('administracija', ['tab' => $tab === 'korisnici' ? '' : $tab]));
        } catch (AppError $e) {
            if ($e->kind === 'forbidden') {
                throw $e;
            }
            $notice = $e->getMessage();
            $errors = $e->details['fields'] ?? [];
        }
    }
    $invite = get_transient('crm_invite_' . $ctx->user_id);
    if ($invite) {
        delete_transient('crm_invite_' . $ctx->user_id);
    }
    $data = match ($tab) {
        'korisnici' => ['members' => list_members($ctx), 'requests' => list_members($ctx, 'pending'), 'invitations' => list_invitations($ctx),
            'signup_link' => signup_link($ctx), 'invite' => $invite],
        'usluge' => ['services' => list_services()],
        'sifarnici' => ['activities' => list_lookup('activity'), 'productions' => list_lookup('production')],
        'aktivnosti' => ['audit' => list_audit($ctx, null, max((int) query_arg('page'), 1)), 'page' => max((int) query_arg('page'), 1)],
    };
    return page($ctx, __('Administracija', 'crm-platforma'), view('admin', ['ctx' => $ctx, 'tab' => $tab, 'notice' => $notice, 'errors' => $errors,
        'request_count' => count_access_requests($ctx)] + $data));
}

function settings_page(Ctx $ctx): string
{
    $notice = null;
    $errors = [];
    if (is_post()) {
        $action = (string) req('crm_action');
        try {
            if ($action === 'organization') {
                update_organization($ctx, wp_unslash($_POST));
                flash('success', __('Podešavanja su sačuvana.', 'crm-platforma'));
            } elseif ($action === 'logo') {
                set_logo($ctx, $_FILES['logo'] ?? null);
                flash('success', __('Logo je postavljen.', 'crm-platforma'));
            } elseif ($action === 'remove_logo') {
                set_logo($ctx, null);
                flash('success', __('Logo je uklonjen.', 'crm-platforma'));
            } elseif ($action === 'password') {
                change_password($ctx, (string) ($_POST['current'] ?? ''), (string) ($_POST['next'] ?? ''), (string) ($_POST['confirm'] ?? ''));
                flash('success', __('Lozinka je promenjena. Ostale sesije su odjavljene.', 'crm-platforma'));
            }
            redirect(url('podesavanja'));
        } catch (AppError $e) {
            if ($e->kind === 'forbidden') {
                throw $e;
            }
            $notice = $e->getMessage();
            $errors = $e->details['fields'] ?? [];
        }
    }
    return page($ctx, __('Podešavanja', 'crm-platforma'), view('settings', ['ctx' => $ctx, 'settings' => get_settings(), 'notice' => $notice, 'errors' => $errors]));
}

function change_password(Ctx $ctx, string $current, string $next, string $confirm): void
{
    $user = get_userdata($ctx->user_id);
    if (!$user || !wp_check_password($current, $user->user_pass, $user->ID)) {
        throw invalid(__('Trenutna lozinka nije ispravna.', 'crm-platforma'), ['current' => __('Trenutna lozinka nije ispravna.', 'crm-platforma')]);
    }
    if ($error = password_error($next)) {
        throw invalid($error, ['next' => $error]);
    }
    if ($next !== $confirm) {
        throw invalid(__('Lozinke se ne podudaraju.', 'crm-platforma'), ['confirm' => __('Lozinke se ne podudaraju.', 'crm-platforma')]);
    }
    // Nova lozinka zatvara sve sesije, uključujući tuđe; tekuća se odmah otvara ponovo.
    wp_set_password($next, $user->ID);
    \WP_Session_Tokens::get_instance($user->ID)->destroy_all();
    wp_set_auth_cookie($user->ID, true, is_ssl());
    audit($ctx->user_id, 'member.password_changed', 'member', $ctx->user_id, null, 'Promenjena lozinka');
}
