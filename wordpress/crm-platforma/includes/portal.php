<?php
/**
 * Komunikacija sa klijentom: poruke, zahtevi za dokumentaciju, dokumenti i
 * nalozi klijenata na portalu. Zaposleni vide komunikaciju klijenata koje
 * smeju da vide; klijent vidi samo svoju.
 *
 * Dokumenti se čuvaju van javnog pristupa (uploads/crm-private, zabrana
 * preko .htaccess, nasumična imena bez ekstenzije) i preuzimaju se samo kroz
 * aplikaciju, uz proveru prava.
 */

namespace CrmPlatforma;

defined('ABSPATH') || exit;

const DOCUMENT_MAX_BYTES = 10485760;
/** Dozvoljeni tipovi; tip se ne prihvata iz pregledača. */
const DOCUMENT_TYPES = [
    'pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp',
    'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xls' => 'application/vnd.ms-excel', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'odt' => 'application/vnd.oasis.opendocument.text', 'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
    'txt' => 'text/plain', 'csv' => 'text/csv', 'zip' => 'application/zip',
];

/** Klijent koga zaposleni sme da vidi (za komunikaciju i portal naloge). */
function get_client_for_portal_admin(Ctx $ctx, int $client_id): array
{
    require_perm($ctx, 'view');
    return get_client($ctx, $client_id);
}

/** Zaposleni sa pravom na klijenta, ili klijent na svom portalu; vraća stranu ('staff'|'client'). */
function communication_side(Ctx $ctx, int $client_id): string
{
    if ($ctx->is_client()) {
        if ($ctx->client_id !== $client_id) {
            throw not_found(__('Klijent nije pronađen.', 'crm-platforma'));
        }
        return 'client';
    }
    get_client_for_portal_admin($ctx, $client_id);
    return 'staff';
}

function private_dir(): string
{
    $uploads = wp_upload_dir(null, false);
    $dir = $uploads['basedir'] . '/crm-private';
    if (!is_dir($dir)) {
        wp_mkdir_p($dir);
    }
    if (!file_exists("$dir/.htaccess")) {
        file_put_contents("$dir/.htaccess", "# CRM dokumenti: nikada direktno preko veba.\nRequire all denied\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
        file_put_contents("$dir/index.php", "<?php\n// Tiho.\n");
        file_put_contents("$dir/web.config", '<?xml version="1.0"?><configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>');
    }
    return $dir;
}

/**
 * Prijem jednog fajla. $file je unos iz $_FILES; $trusted dozvoljava fajl
 * koji nije stigao kroz upload (samo interne putanje, npr. testovi).
 */
function store_document(Ctx $ctx, int $client_id, array $file, string $side, ?int $request_id = null, ?int $message_id = null, bool $visible = true, bool $trusted = false): int
{
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        throw invalid(__('Fajl je prevelik.', 'crm-platforma'));
    }
    $path = (string) ($file['tmp_name'] ?? '');
    if ($error !== UPLOAD_ERR_OK || !($trusted ? is_file($path) : is_uploaded_file($path))) {
        throw invalid(__('Izaberite fajl.', 'crm-platforma'));
    }
    $size = (int) filesize($path);
    if ($size <= 0) {
        throw invalid(__('Fajl je prazan.', 'crm-platforma'));
    }
    if ($size > DOCUMENT_MAX_BYTES) {
        throw invalid(__('Fajl može imati najviše 10 MB.', 'crm-platforma'));
    }
    $name = sanitize_file_name(wp_basename((string) ($file['name'] ?? 'dokument')));
    $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!isset(DOCUMENT_TYPES[$extension])) {
        throw invalid(__('Dozvoljeni su PDF, slike (JPG, PNG, WebP), Word, Excel, OpenDocument, TXT, CSV i ZIP.', 'crm-platforma'));
    }
    if (class_exists('finfo')) {
        $detected = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (preg_match('#php|html|javascript|x-sh|x-executable|x-msdownload#i', $detected)) {
            throw invalid(__('Sadržaj fajla nije dozvoljen.', 'crm-platforma'));
        }
    }
    $stored = wp_date('Y/m') . '/' . bin2hex(random_bytes(16));
    $target = private_dir() . '/' . $stored;
    wp_mkdir_p(dirname($target));
    $ok = $trusted ? copy($path, $target) : move_uploaded_file($path, $target);
    if (!$ok) {
        throw new \RuntimeException('Fajl nije sačuvan.');
    }
    @chmod($target, 0640);
    try {
        return insert('documents', [
            'client_id' => $client_id, 'request_id' => $request_id, 'message_id' => $message_id, 'uploaded_by' => $ctx->user_id,
            'uploader_side' => $side, 'visible_to_client' => $side === 'client' || $visible, 'original_name' => mb_substr($name, 0, 200),
            'stored_name' => $stored, 'mime' => DOCUMENT_TYPES[$extension], 'size' => $size, 'sha256' => hash_file('sha256', $target), 'created_at' => now(),
        ]);
    } catch (\Throwable $e) {
        @unlink($target);
        throw $e;
    }
}

function document_visible_sql(string $side): string
{
    return $side === 'client' ? "(d.uploader_side = 'client' OR d.visible_to_client = 1)" : '1 = 1';
}

/** @return array<int,array<string,mixed>> */
function list_documents(Ctx $ctx, int $client_id): array
{
    $side = communication_side($ctx, $client_id);
    $docs = rows('SELECT d.*, r.title AS request_title FROM ' . table('documents') . ' d LEFT JOIN ' . table('document_requests') . ' r ON r.id = d.request_id
                  WHERE d.client_id = ? AND ' . document_visible_sql($side) . ' ORDER BY d.created_at DESC, d.id DESC', [$client_id]);
    foreach ($docs as &$d) {
        $d['uploader_name'] = user_name((int) $d['uploaded_by']);
    }
    return $docs;
}

/** Dokument za preuzimanje, uz proveru prava; preuzimanje se evidentira. */
function open_document(Ctx $ctx, int $id): array
{
    $doc = row('SELECT * FROM ' . table('documents') . ' WHERE id = ?', [$id]) ?? throw not_found(__('Dokument nije pronađen.', 'crm-platforma'));
    $side = communication_side($ctx, (int) $doc['client_id']);
    if ($side === 'client' && $doc['uploader_side'] !== 'client' && !$doc['visible_to_client']) {
        throw not_found(__('Dokument nije pronađen.', 'crm-platforma'));
    }
    $path = private_dir() . '/' . $doc['stored_name'];
    if (!is_file($path)) {
        throw not_found(__('Fajl dokumenta nedostaje na serveru.', 'crm-platforma'));
    }
    audit($ctx->user_id, 'document.downloaded', 'document', $id, (int) $doc['client_id'], "Preuzet dokument „{$doc['original_name']}“");
    return $doc + ['path' => $path];
}

function upload_staff_document(Ctx $ctx, int $client_id, array $file, bool $visible, bool $trusted = false): int
{
    require_perm($ctx, 'edit');
    communication_side($ctx, $client_id);
    $id = store_document($ctx, $client_id, $file, 'staff', null, null, $visible, $trusted);
    audit($ctx->user_id, 'document.uploaded', 'document', $id, $client_id, 'Firma je dodala dokument' . ($visible ? ' (vidljiv klijentu)' : ' (interni)'));
    if ($visible) {
        notify_client_accounts($client_id, 'Novi dokument od firme', 'Firma vam je poslala novi dokument.');
    }
    return $id;
}

// ---------- Poruke

/** @return array<int,array<string,mixed>> Poruke klijenta; otvaranje označava poruke druge strane kao pročitane. */
function list_messages(Ctx $ctx, int $client_id): array
{
    $side = communication_side($ctx, $client_id);
    exec_sql('UPDATE ' . table('messages') . ' SET read_at = ? WHERE client_id = ? AND author_side <> ? AND read_at IS NULL', [now(), $client_id, $side]);
    $messages = rows('SELECT m.*, k.title AS collaboration_title FROM ' . table('messages') . ' m LEFT JOIN ' . table('collaborations') . ' k ON k.id = m.collaboration_id
                      WHERE m.client_id = ? ORDER BY m.created_at, m.id', [$client_id]);
    $attachments = [];
    foreach (rows('SELECT d.id, d.message_id, d.original_name, d.size FROM ' . table('documents') . ' d WHERE d.client_id = ? AND d.message_id IS NOT NULL AND ' . document_visible_sql($side), [$client_id]) as $d) {
        $attachments[$d['message_id']][] = $d;
    }
    foreach ($messages as &$m) {
        $m['author_name'] = user_name((int) $m['author_id']);
        $m['attachments'] = $attachments[$m['id']] ?? [];
    }
    return $messages;
}

function send_message(Ctx $ctx, int $client_id, string $body, ?array $file = null, ?int $collaboration_id = null, bool $trusted = false): int
{
    $side = communication_side($ctx, $client_id);
    $body = trim($body);
    if ($body === '' || mb_strlen($body) > 5000) {
        throw invalid(__('Unesite poruku (najviše 5000 znakova).', 'crm-platforma'), ['body' => __('Unesite poruku.', 'crm-platforma')]);
    }
    if ($collaboration_id && (int) val('SELECT client_id FROM ' . table('collaborations') . ' WHERE id = ?', [$collaboration_id]) !== $client_id) {
        throw invalid(__('Projekat ne pripada klijentu.', 'crm-platforma'));
    }
    $has_file = $file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $id = tx(static function () use ($ctx, $client_id, $body, $side, $collaboration_id, $file, $has_file, $trusted) {
        $id = insert('messages', ['client_id' => $client_id, 'collaboration_id' => $collaboration_id, 'author_id' => $ctx->user_id,
            'author_side' => $side, 'body' => $body, 'created_at' => now()]);
        if ($has_file) {
            store_document($ctx, $client_id, $file, $side, null, $id, true, $trusted);
        }
        // Sadržaj poruke se ne upisuje u evidenciju.
        audit($ctx->user_id, 'message.sent', 'message', $id, $client_id, $side === 'client' ? 'Klijent je poslao poruku' : 'Firma je poslala poruku klijentu');
        return $id;
    });
    if ($side === 'client') {
        notify_staff_for_client($client_id, 'Nova poruka klijenta', "{$ctx->name} je poslao/la poruku.");
    } else {
        notify_client_accounts($client_id, 'Nova poruka od firme', 'Imate novu poruku od firme.');
    }
    return $id;
}

// ---------- Zahtevi za dokumentaciju

/** @return array<int,array<string,mixed>> */
function list_requests(Ctx $ctx, int $client_id): array
{
    $side = communication_side($ctx, $client_id);
    $requests = rows('SELECT r.*, k.title AS collaboration_title FROM ' . table('document_requests') . ' r LEFT JOIN ' . table('collaborations') . ' k ON k.id = r.collaboration_id
                      WHERE r.client_id = ? ORDER BY FIELD(r.status, \'requested\', \'rejected\', \'submitted\', \'accepted\'), r.created_at DESC', [$client_id]);
    $docs = [];
    foreach (rows('SELECT d.id, d.request_id, d.original_name, d.size, d.created_at FROM ' . table('documents') . ' d WHERE d.client_id = ? AND d.request_id IS NOT NULL AND ' . document_visible_sql($side), [$client_id]) as $d) {
        $docs[$d['request_id']][] = $d;
    }
    foreach ($requests as &$r) {
        $r['documents'] = $docs[$r['id']] ?? [];
        $r['requested_by_name'] = user_name((int) $r['requested_by']);
    }
    return $requests;
}

function create_request(Ctx $ctx, int $client_id, array $in): int
{
    require_perm($ctx, 'edit');
    if (communication_side($ctx, $client_id) !== 'staff') {
        throw forbidden();
    }
    $e = [];
    $title = text_field($in, 'title', 200, $e);
    if ($title === '') {
        $e['title'] = __('Unesite šta je potrebno dostaviti.', 'crm-platforma');
    }
    $description = text_field($in, 'description', 2000, $e);
    $due = text_field($in, 'due_date', 10, $e);
    if ($due !== '' && !valid_date($due)) {
        $e['due_date'] = __('Neispravan datum.', 'crm-platforma');
    }
    $collaboration = id_field($in, 'collaboration_id', $e);
    if ($collaboration && (int) val('SELECT client_id FROM ' . table('collaborations') . ' WHERE id = ?', [$collaboration]) !== $client_id) {
        $e['collaboration_id'] = __('Projekat ne pripada klijentu.', 'crm-platforma');
    }
    if ($e) {
        throw invalid(__('Proverite označena polja.', 'crm-platforma'), $e);
    }
    $id = insert('document_requests', ['client_id' => $client_id, 'collaboration_id' => $collaboration, 'title' => $title, 'description' => nil($description),
        'due_date' => nil($due), 'requested_by' => $ctx->user_id, 'created_at' => now(), 'updated_at' => now()]);
    audit($ctx->user_id, 'document_request.created', 'document_request', $id, $client_id, "Zatražena dokumentacija: „{$title}“");
    notify_client_accounts($client_id, "Potrebna dokumentacija: $title", "Firma traži da dostavite: $title" . ($due !== '' ? ' (rok ' . format_date($due) . ')' : '') . '.');
    return $id;
}

/** Klijent dostavlja fajl za zahtev; zahtev prelazi u „Dostavljeno“. */
function submit_request_document(Ctx $ctx, int $request_id, array $file, bool $trusted = false): int
{
    if (!$ctx->is_client()) {
        throw forbidden();
    }
    $request = row('SELECT * FROM ' . table('document_requests') . ' WHERE id = ? AND client_id = ?', [$request_id, $ctx->client_id])
        ?? throw not_found(__('Zahtev nije pronađen.', 'crm-platforma'));
    if ($request['status'] === 'accepted') {
        throw invalid(__('Ovaj zahtev je već prihvaćen.', 'crm-platforma'));
    }
    $id = tx(static function () use ($ctx, $request, $file, $trusted) {
        $id = store_document($ctx, (int) $request['client_id'], $file, 'client', (int) $request['id'], null, true, $trusted);
        exec_sql('UPDATE ' . table('document_requests') . " SET status = 'submitted', updated_at = ? WHERE id = ?", [now(), $request['id']]);
        audit($ctx->user_id, 'document_request.submitted', 'document_request', (int) $request['id'], (int) $request['client_id'], "Klijent je dostavio dokument za „{$request['title']}“");
        return $id;
    });
    notify_staff_for_client((int) $request['client_id'], "Dostavljen dokument: {$request['title']}", "{$ctx->name} je dostavio/la dokument za zahtev „{$request['title']}“.");
    return $id;
}

function review_request(Ctx $ctx, int $request_id, bool $accept, string $note = ''): void
{
    require_perm($ctx, 'edit');
    $request = row('SELECT * FROM ' . table('document_requests') . ' WHERE id = ?', [$request_id]) ?? throw not_found(__('Zahtev nije pronađen.', 'crm-platforma'));
    if (communication_side($ctx, (int) $request['client_id']) !== 'staff') {
        throw forbidden();
    }
    $note = trim($note);
    if (!$accept && $note === '') {
        throw invalid(__('Napišite klijentu šta treba dopuniti.', 'crm-platforma'), ['review_note' => __('Unesite napomenu.', 'crm-platforma')]);
    }
    $status = $accept ? 'accepted' : 'rejected';
    exec_sql('UPDATE ' . table('document_requests') . ' SET status = ?, review_note = ?, reviewed_by = ?, updated_at = ? WHERE id = ?',
        [$status, nil(mb_substr($note, 0, 2000)), $ctx->user_id, now(), $request_id]);
    audit($ctx->user_id, 'document_request.reviewed', 'document_request', $request_id, (int) $request['client_id'],
        "Dokumentacija „{$request['title']}“: " . request_status_labels()[$status]);
    notify_client_accounts((int) $request['client_id'], "Dokumentacija „{$request['title']}“: " . request_status_labels()[$status],
        $accept ? 'Firma je prihvatila dostavljenu dokumentaciju.' : "Firma traži dopunu: $note");
}

// ---------- Nalozi klijenata

function invite_client(Ctx $ctx, int $client_id, array $in): array
{
    require_perm($ctx, 'edit');
    $client = get_client_for_portal_admin($ctx, $client_id);
    $person = person_input($in);
    return create_invitation($ctx, $person, ['role' => 'client', 'can_export' => false, 'can_view_sensitive' => false], $client_id,
        "Klijent pozvan na portal: {$person['first_name']} {$person['last_name']} ({$client['display_name']})");
}

/** @return array<int,array<string,mixed>> */
function list_client_accounts(Ctx $ctx, int $client_id): array
{
    get_client_for_portal_admin($ctx, $client_id);
    $rows = rows('SELECT user_id, status, created_at FROM ' . table('members') . " WHERE role = 'client' AND client_id = ? ORDER BY created_at", [$client_id]);
    foreach ($rows as &$r) {
        $user = get_userdata((int) $r['user_id']);
        $r['name'] = user_name((int) $r['user_id']);
        $r['email'] = $user ? $user->user_email : '';
        $r['last_login'] = get_user_meta((int) $r['user_id'], 'crm_last_login', true) ?: null;
    }
    return $rows;
}

function set_client_account_status(Ctx $ctx, int $client_id, int $user_id, bool $active): void
{
    require_perm($ctx, 'edit');
    get_client_for_portal_admin($ctx, $client_id);
    if (!exec_sql('UPDATE ' . table('members') . " SET status = ?, updated_at = ? WHERE user_id = ? AND role = 'client' AND client_id = ?",
        [$active ? 'active' : 'inactive', now(), $user_id, $client_id])
        && !val('SELECT 1 FROM ' . table('members') . " WHERE user_id = ? AND role = 'client' AND client_id = ?", [$user_id, $client_id])) {
        throw not_found(__('Nalog klijenta nije pronađen.', 'crm-platforma'));
    }
    if (!$active) {
        \WP_Session_Tokens::get_instance($user_id)->destroy_all();
    }
    audit($ctx->user_id, $active ? 'client_account.activated' : 'client_account.deactivated', 'member', $user_id, $client_id,
        ($active ? 'Uključen' : 'Isključen') . ' pristup portalu: ' . user_name($user_id));
}

// ---------- Portal klijenta

/** Osnovni podaci klijenta za njegov portal. */
function portal_client(Ctx $ctx): array
{
    if (!$ctx->is_client()) {
        throw forbidden();
    }
    $client = row('SELECT id, display_name, responsible_user_id FROM ' . table('clients') . ' WHERE id = ?', [$ctx->client_id]) ?? throw not_found();
    $client['responsible_name'] = $client['responsible_user_id'] ? user_name((int) $client['responsible_user_id']) : '';
    return $client;
}

/** Projekti klijenta za portal: bez internih napomena i ugovorenih vrednosti. */
function portal_projects(Ctx $ctx): array
{
    if (!$ctx->is_client()) {
        throw forbidden();
    }
    return rows('SELECT k.id, k.title, k.status, k.start_date, k.planned_end_date, k.updated_at, s.name AS service_name FROM ' . table('collaborations') . ' k
                 JOIN ' . table('services') . " s ON s.id = k.service_id WHERE k.client_id = ? AND k.status <> 'cancelled' ORDER BY k.updated_at DESC", [$ctx->client_id]);
}

function portal_counts(Ctx $ctx): array
{
    return [
        'unread' => (int) val('SELECT COUNT(*) FROM ' . table('messages') . " WHERE client_id = ? AND author_side = 'staff' AND read_at IS NULL", [$ctx->client_id]),
        'open_requests' => (int) val('SELECT COUNT(*) FROM ' . table('document_requests') . " WHERE client_id = ? AND status IN ('requested', 'rejected')", [$ctx->client_id]),
    ];
}

/** Broj nepročitanih poruka i dostavljenih dokumenata klijenta, za zaposlene. */
function staff_communication_counts(int $client_id): array
{
    return [
        'unread' => (int) val('SELECT COUNT(*) FROM ' . table('messages') . " WHERE client_id = ? AND author_side = 'client' AND read_at IS NULL", [$client_id]),
        'submitted' => (int) val('SELECT COUNT(*) FROM ' . table('document_requests') . " WHERE client_id = ? AND status = 'submitted'", [$client_id]),
    ];
}

// ---------- Obaveštenja emailom (bez sadržaja poruka i dokumenata)

function notify_client_accounts(int $client_id, string $subject, string $text): void
{
    $org = get_settings()['name'];
    foreach (rows('SELECT user_id FROM ' . table('members') . " WHERE role = 'client' AND client_id = ? AND status = 'active'", [$client_id]) as $m) {
        $user = get_userdata((int) $m['user_id']);
        if ($user) {
            wp_mail($user->user_email, "$org — $subject", "$text\n\nPrijavite se na portal da vidite detalje:\n" . url() . "\n");
        }
    }
}

function notify_staff_for_client(int $client_id, string $subject, string $text): void
{
    $client = row('SELECT display_name, responsible_user_id FROM ' . table('clients') . ' WHERE id = ?', [$client_id]);
    $recipients = $client && $client['responsible_user_id'] ? [(int) $client['responsible_user_id']]
        : array_map(static fn($u) => $u->ID, get_users(['capability' => 'manage_options']));
    foreach ($recipients as $user_id) {
        $user = get_userdata($user_id);
        if ($user) {
            wp_mail($user->user_email, "CRM — $subject ({$client['display_name']})", "$text\n\n" . url("klijenti/$client_id", ['tab' => 'komunikacija']) . "\n");
        }
    }
}
