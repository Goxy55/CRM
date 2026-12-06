<?php
/**
 * Uvoz klijenata iz .xlsx i .csv: čitanje, mapiranje kolona, provera,
 * pregled i potvrda. Datoteka se ne čuva; pročitani redovi čekaju potvrdu
 * najviše sat vremena u privremenom zapisu prijavljenog korisnika.
 */

namespace CrmPlatforma;

defined('ABSPATH') || exit;

const IMPORT_MAX_BYTES = 5242880;
const IMPORT_MAX_ROWS = 2000;

/** @return array<string,array{label: string, aliases: array<int,string>}> JMBG se namerno ne uvozi. */
function import_fields(): array
{
    return [
        'type' => ['label' => __('Tip klijenta', 'crm-platforma'), 'aliases' => ['tip', 'tip klijenta', 'vrsta klijenta']],
        'first_name' => ['label' => __('Ime', 'crm-platforma'), 'aliases' => ['ime']],
        'last_name' => ['label' => __('Prezime', 'crm-platforma'), 'aliases' => ['prezime']],
        'company_name' => ['label' => __('Naziv firme', 'crm-platforma'), 'aliases' => ['naziv', 'naziv firme', 'firma', 'pravno lice', 'naziv pravnog lica']],
        'registration_number' => ['label' => __('Matični broj', 'crm-platforma'), 'aliases' => ['maticni broj', 'mb', 'maticni']],
        'tax_number' => ['label' => __('PIB', 'crm-platforma'), 'aliases' => ['pib']],
        'bpg' => ['label' => __('BPG', 'crm-platforma'), 'aliases' => ['bpg', 'broj gazdinstva', 'broj poljoprivrednog gazdinstva']],
        'phone' => ['label' => __('Telefon', 'crm-platforma'), 'aliases' => ['telefon', 'tel', 'mobilni', 'broj telefona']],
        'email' => ['label' => __('Email', 'crm-platforma'), 'aliases' => ['email', 'e-mail', 'mejl', 'e-posta']],
        'address' => ['label' => __('Adresa', 'crm-platforma'), 'aliases' => ['adresa', 'ulica']],
        'city' => ['label' => __('Mesto', 'crm-platforma'), 'aliases' => ['mesto', 'grad', 'naselje']],
        'municipality' => ['label' => __('Opština', 'crm-platforma'), 'aliases' => ['opstina']],
        'activity' => ['label' => __('Delatnost', 'crm-platforma'), 'aliases' => ['delatnost']],
        'status' => ['label' => __('Status klijenta', 'crm-platforma'), 'aliases' => ['status', 'status klijenta']],
        'first_contact_date' => ['label' => __('Datum prvog kontakta', 'crm-platforma'), 'aliases' => ['datum prvog kontakta', 'prvi kontakt', 'datum']],
        'productions' => ['label' => __('Vrste proizvodnje (odvojene zarezom)', 'crm-platforma'), 'aliases' => ['proizvodnja', 'vrsta proizvodnje', 'proizvodnje']],
        'note' => ['label' => __('Napomena', 'crm-platforma'), 'aliases' => ['napomena', 'komentar', 'beleska']],
    ];
}

/** Mala slova, bez dijakritika i višestrukih razmaka (za poređenje naziva). */
function fold(string $text): string
{
    $text = mb_strtolower(trim($text));
    $text = strtr($text, ['č' => 'c', 'ć' => 'c', 'š' => 's', 'ž' => 'z', 'đ' => 'dj']);
    $text = remove_accents($text);
    return preg_replace('/\s+/', ' ', $text);
}

/** @return array<string,int> Predlog mapiranja: polje → indeks kolone. */
function suggest_mapping(array $columns): array
{
    $folded = array_map(__NAMESPACE__ . '\\fold', $columns);
    $mapping = [];
    foreach (import_fields() as $key => $def) {
        foreach ($folded as $i => $name) {
            if (in_array($name, $def['aliases'], true)) {
                $mapping[$key] = $i;
                break;
            }
        }
    }
    return $mapping;
}

/**
 * Excel na srpskom Windows-u često čuva CSV u kodnoj strani 1250. Konverzija
 * ide preko sopstvene tabele, jer mbstring/iconv na nekim serverima nemaju
 * tu kodnu stranu.
 */
function decode_text(string $bytes): string
{
    $bytes = preg_replace('/^\xEF\xBB\xBF/', '', $bytes);
    if (mb_check_encoding($bytes, 'UTF-8')) {
        return $bytes;
    }
    static $upper = [
        0x20AC, 0x0000, 0x201A, 0x0000, 0x201E, 0x2026, 0x2020, 0x2021, 0x0000, 0x2030, 0x0160, 0x2039, 0x015A, 0x0164, 0x017D, 0x0179,
        0x0000, 0x2018, 0x2019, 0x201C, 0x201D, 0x2022, 0x2013, 0x2014, 0x0000, 0x2122, 0x0161, 0x203A, 0x015B, 0x0165, 0x017E, 0x017A,
        0x00A0, 0x02C7, 0x02D8, 0x0141, 0x00A4, 0x0104, 0x00A6, 0x00A7, 0x00A8, 0x00A9, 0x015E, 0x00AB, 0x00AC, 0x00AD, 0x00AE, 0x017B,
        0x00B0, 0x00B1, 0x02DB, 0x0142, 0x00B4, 0x00B5, 0x00B6, 0x00B7, 0x00B8, 0x0105, 0x015F, 0x00BB, 0x013D, 0x02DD, 0x013E, 0x017C,
        0x0154, 0x00C1, 0x00C2, 0x0102, 0x00C4, 0x0139, 0x0106, 0x00C7, 0x010C, 0x00C9, 0x0118, 0x00CB, 0x011A, 0x00CD, 0x00CE, 0x010E,
        0x0110, 0x0143, 0x0147, 0x00D3, 0x00D4, 0x0150, 0x00D6, 0x00D7, 0x0158, 0x016E, 0x00DA, 0x0170, 0x00DC, 0x00DD, 0x0162, 0x00DF,
        0x0155, 0x00E1, 0x00E2, 0x0103, 0x00E4, 0x013A, 0x0107, 0x00E7, 0x010D, 0x00E9, 0x0119, 0x00EB, 0x011B, 0x00ED, 0x00EE, 0x010F,
        0x0111, 0x0144, 0x0148, 0x00F3, 0x00F4, 0x0151, 0x00F6, 0x00F7, 0x0159, 0x016F, 0x00FA, 0x0171, 0x00FC, 0x00FD, 0x0163, 0x02D9,
    ];
    $out = '';
    $length = strlen($bytes);
    for ($i = 0; $i < $length; $i++) {
        $byte = ord($bytes[$i]);
        $out .= $byte < 0x80 ? $bytes[$i] : ($upper[$byte - 0x80] ? mb_chr($upper[$byte - 0x80], 'UTF-8') : '?');
    }
    return $out;
}

/** @return array<int,array<int,string>> */
function parse_csv(string $text): array
{
    $first = strtok($text, "\n") ?: '';
    $delimiter = ';';
    $best = -1;
    foreach ([';', "\t", ','] as $candidate) {
        if (substr_count($first, $candidate) > $best) {
            $best = substr_count($first, $candidate);
            $delimiter = $candidate;
        }
    }
    $handle = fopen('php://temp', 'r+');
    fwrite($handle, $text);
    rewind($handle);
    $rows = [];
    while (($row = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
        $rows[] = array_map(static fn($c) => trim((string) $c), $row);
    }
    fclose($handle);
    return $rows;
}

/** Datum iz Excel serijskog broja (sistem 1900). */
function excel_date(float $serial): string
{
    return gmdate('Y-m-d', (int) round(($serial - 25569) * 86400));
}

/** @return array<int,array<int,string>> Prvi radni list .xlsx datoteke. */
function parse_xlsx(string $path): array
{
    if (!class_exists('ZipArchive')) {
        throw invalid(__('Server nema PHP proširenje „zip“, potrebno za .xlsx. Sačuvajte datoteku kao CSV.', 'crm-platforma'));
    }
    $zip = new \ZipArchive();
    if ($zip->open($path) !== true) {
        throw invalid(__('Datoteka nije ispravan .xlsx dokument.', 'crm-platforma'));
    }
    $read = static function (string $name) use ($zip): ?\SimpleXMLElement {
        $xml = $zip->getFromName($name);
        if ($xml === false || strlen($xml) > 50 * IMPORT_MAX_BYTES) {
            return null;
        }
        $previous = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET);
        libxml_use_internal_errors($previous);
        return $doc ?: null;
    };
    $workbook = $read('xl/workbook.xml');
    $rels = $read('xl/_rels/workbook.xml.rels');
    if (!$workbook || !$rels) {
        $zip->close();
        throw invalid(__('Datoteka nije ispravan .xlsx dokument.', 'crm-platforma'));
    }
    $sheet_rid = (string) $workbook->sheets->sheet[0]->attributes('r', true)->id;
    $target = 'worksheets/sheet1.xml';
    foreach ($rels->Relationship as $rel) {
        if ((string) $rel['Id'] === $sheet_rid) {
            $target = ltrim(preg_replace('#^/?xl/#', '', (string) $rel['Target']), '/');
        }
    }
    $strings = [];
    if ($shared = $read('xl/sharedStrings.xml')) {
        foreach ($shared->si as $si) {
            $text = isset($si->t) ? (string) $si->t : '';
            foreach ($si->r as $run) {
                $text .= (string) $run->t;
            }
            $strings[] = $text;
        }
    }
    // Stilovi sa datumskim formatom, da se datumi ne prikažu kao brojevi.
    $date_styles = [];
    if ($styles = $read('xl/styles.xml')) {
        $custom = [];
        foreach ($styles->numFmts->numFmt ?? [] as $fmt) {
            $custom[(int) $fmt['numFmtId']] = (string) $fmt['formatCode'];
        }
        foreach ($styles->cellXfs->xf ?? [] as $i => $xf) {
            $id = (int) $xf['numFmtId'];
            $code = $custom[$id] ?? '';
            $date_styles[] = ($id >= 14 && $id <= 22) || ($id >= 45 && $id <= 47) || ($code !== '' && preg_match('/[dy]/i', preg_replace('/"[^"]*"|\[[^\]]*\]/', '', $code)));
        }
    }
    $sheet = $read('xl/' . $target);
    $zip->close();
    if (!$sheet) {
        throw invalid(__('Dokument nema nijedan radni list.', 'crm-platforma'));
    }
    $rows = [];
    foreach ($sheet->sheetData->row as $row) {
        $values = [];
        foreach ($row->c as $cell) {
            preg_match('/^([A-Z]+)/', (string) $cell['r'], $m);
            $col = 0;
            foreach (str_split($m[1] ?? 'A') as $ch) {
                $col = $col * 26 + (ord($ch) - 64);
            }
            $type = (string) $cell['t'];
            $raw = (string) $cell->v;
            $value = match ($type) {
                's' => $strings[(int) $raw] ?? '',
                'inlineStr' => (string) $cell->is->t . implode('', array_map(static fn($r) => (string) $r->t, iterator_to_array($cell->is->r ?? [], false))),
                'b' => $raw === '1' ? 'DA' : 'NE',
                default => $raw,
            };
            if (($type === '' || $type === 'n') && $raw !== '' && is_numeric($raw)) {
                $value = !empty($date_styles[(int) $cell['s']]) ? excel_date((float) $raw)
                    : (floor((float) $raw) == (float) $raw && abs((float) $raw) < 1e15 ? number_format((float) $raw, 0, '', '') : $raw);
            }
            $values[$col - 1] = trim($value);
        }
        if ($values) {
            $max = max(array_keys($values));
            $rows[] = array_map(static fn($i) => $values[$i] ?? '', range(0, $max));
        }
    }
    return $rows;
}

/** @return array{columns: array<int,string>, rows: array<int,array<int,string>>} */
function parse_import_file(string $name, string $path, int $size): array
{
    if ($size <= 0) {
        throw invalid(__('Datoteka je prazna.', 'crm-platforma'));
    }
    if ($size > IMPORT_MAX_BYTES) {
        throw invalid(__('Datoteka je veća od 5 MB.', 'crm-platforma'));
    }
    $head = (string) file_get_contents($path, false, null, 0, 4);
    if (str_starts_with($head, "PK\x03\x04")) {
        $table = parse_xlsx($path);
    } elseif (preg_match('/\.(csv|txt)$/i', $name)) {
        $table = parse_csv(decode_text((string) file_get_contents($path)));
    } else {
        throw invalid(__('Podržane su .xlsx i .csv datoteke.', 'crm-platforma'));
    }
    $table = array_values(array_filter($table, static fn($r) => implode('', $r) !== ''));
    if (count($table) < 2) {
        throw invalid(__('Datoteka mora imati zaglavlje i bar jedan red podataka.', 'crm-platforma'));
    }
    $header = array_shift($table);
    if (count($table) > IMPORT_MAX_ROWS) {
        throw invalid(sprintf(__('Datoteka ima više od %d redova. Podelite je na manje delove.', 'crm-platforma'), IMPORT_MAX_ROWS));
    }
    $columns = array_map(static fn($c, $i) => $c !== '' ? $c : 'Kolona ' . ($i + 1), $header, array_keys($header));
    $rows = array_map(static fn($r) => array_map(static fn($i) => $r[$i] ?? '', array_keys($columns)), $table);
    return ['columns' => $columns, 'rows' => $rows];
}

// ---------- Privremeno čuvanje pročitanih redova do potvrde

function import_key(int $user_id, string $id): string
{
    return 'crm_import_' . $user_id . '_' . $id;
}

function store_import(Ctx $ctx, array $parsed): string
{
    $id = strtolower(wp_generate_password(16, false));
    set_transient(import_key($ctx->user_id, $id), $parsed, HOUR_IN_SECONDS);
    return $id;
}

function load_import(Ctx $ctx, string $id): array
{
    $data = preg_match('/^[a-z0-9]{16}$/', $id) ? get_transient(import_key($ctx->user_id, $id)) : false;
    if (!is_array($data)) {
        throw invalid(__('Učitana datoteka je istekla. Izaberite je ponovo.', 'crm-platforma'));
    }
    return $data;
}

function discard_import(Ctx $ctx, string $id): void
{
    if (preg_match('/^[a-z0-9]{16}$/', $id)) {
        delete_transient(import_key($ctx->user_id, $id));
    }
}

// ---------- Provera redova

const TYPE_WORDS = [
    'person' => ['fizicko lice', 'fizicko', 'lice'],
    'farm' => ['poljoprivredno gazdinstvo', 'gazdinstvo', 'rpg', 'pg'],
    'entrepreneur' => ['preduzetnik', 'pr', 'radnja'],
    'company' => ['privredno drustvo', 'firma', 'doo', 'd.o.o.', 'pravno lice', 'preduzece'],
];

function import_date(string $value): ?string
{
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return $value;
    }
    if (preg_match('/^(\d{1,2})[.\/](\d{1,2})[.\/](\d{4})\.?$/', $value, $m)) {
        return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    }
    return null;
}

/** @return array{input: ?array, name: string, errors: array<int,string>} */
function prepare_row(array $mapping, array $row, array $activities, array $productions): array
{
    $get = static fn(string $field) => isset($mapping[$field]) ? trim((string) ($row[$mapping[$field]] ?? '')) : '';
    $errors = [];
    $form = [
        'first_name' => $get('first_name'), 'last_name' => $get('last_name'), 'company_name' => $get('company_name'),
        'phone' => $get('phone'), 'email' => $get('email'), 'address' => $get('address'), 'city' => $get('city'),
        'municipality' => $get('municipality'), 'note' => $get('note'), 'status' => 'potential',
    ];
    foreach (['registration_number', 'tax_number', 'bpg'] as $key) {
        $form[$key] = preg_replace('/[\s.\-\/]/', '', $get($key));
    }
    $type_text = fold($get('type'));
    if ($type_text !== '') {
        $form['type'] = in_array($type_text, CLIENT_TYPES, true) ? $type_text : null;
        foreach (TYPE_WORDS as $type => $words) {
            if (!$form['type'] && in_array($type_text, $words, true)) {
                $form['type'] = $type;
            }
        }
        if (!$form['type']) {
            $errors[] = sprintf('Nepoznat tip klijenta „%s“.', $get('type'));
            $form['type'] = 'person';
        }
    } else {
        $form['type'] = $form['company_name'] !== '' ? ($form['first_name'] !== '' && $form['last_name'] !== '' ? 'entrepreneur' : 'company')
            : ($form['bpg'] !== '' ? 'farm' : 'person');
    }
    $status_text = fold($get('status'));
    if ($status_text !== '') {
        $status = null;
        foreach (client_status_labels() as $key => $label) {
            if ($status_text === $key || $status_text === fold($label)) {
                $status = $key;
            }
        }
        if ($status) {
            $form['status'] = $status;
        } else {
            $errors[] = sprintf('Nepoznat status „%s“.', $get('status'));
        }
    }
    if (($activity = $get('activity')) !== '') {
        if (isset($activities[fold($activity)])) {
            $form['activity_id'] = $activities[fold($activity)];
        } else {
            $errors[] = sprintf('Delatnost „%s“ ne postoji u šifarniku.', $activity);
        }
    }
    if (($date = $get('first_contact_date')) !== '') {
        $parsed = import_date($date);
        if ($parsed) {
            $form['first_contact_date'] = $parsed;
        } else {
            $errors[] = sprintf('Datum „%s“ nije prepoznat (očekuje se DD.MM.GGGG ili GGGG-MM-DD).', $date);
        }
    }
    $form['production_ids'] = [];
    foreach (preg_split('/[,;]/', $get('productions'), -1, PREG_SPLIT_NO_EMPTY) as $name) {
        $name = trim($name);
        if ($name === '') {
            continue;
        }
        if (isset($productions[fold($name)])) {
            $form['production_ids'][] = $productions[fold($name)];
        } else {
            $errors[] = sprintf('Vrsta proizvodnje „%s“ ne postoji u šifarniku.', $name);
        }
    }
    $form['agricultural'] = $form['type'] === 'farm' || $form['bpg'] !== '' || $form['production_ids'];
    $name = $form['company_name'] ?: trim($form['first_name'] . ' ' . $form['last_name']) ?: '(bez naziva)';
    try {
        $input = validate_client($form);
    } catch (AppError $e) {
        $errors = array_merge($errors, array_values($e->details['fields'] ?? []));
        $input = null;
    }
    return ['input' => $errors ? null : $input, 'name' => $name, 'errors' => array_values(array_unique($errors))];
}

function check_mapping(array $mapping, int $columns): array
{
    $clean = [];
    foreach ($mapping as $field => $index) {
        if ($index === '' || $index === null) {
            continue;
        }
        if (!isset(import_fields()[$field]) || !is_numeric($index) || (int) $index < 0 || (int) $index >= $columns) {
            throw invalid(__('Neispravno mapiranje kolona.', 'crm-platforma'));
        }
        $clean[$field] = (int) $index;
    }
    if (!isset($clean['company_name']) && (!isset($clean['first_name']) || !isset($clean['last_name']))) {
        throw invalid(__('Mapirajte bar „Naziv firme“ ili „Ime“ i „Prezime“.', 'crm-platforma'));
    }
    return $clean;
}

/**
 * Provera svih redova i duplikata — u bazi i unutar same datoteke.
 *
 * @return array<int,array{line: int, name: string, status: string, messages: array<int,string>, input: ?array}>
 */
function analyze_import(array $mapping, array $rows): array
{
    $activities = [];
    foreach (rows('SELECT id, name FROM ' . table('activities') . ' WHERE active = 1') as $a) {
        $activities[fold($a['name'])] = (int) $a['id'];
    }
    $productions = [];
    foreach (rows('SELECT id, name FROM ' . table('productions') . ' WHERE active = 1') as $p) {
        $productions[fold($p['name'])] = (int) $p['id'];
    }
    $seen = [];
    $results = [];
    foreach ($rows as $i => $row) {
        $line = $i + 2;
        $prepared = prepare_row($mapping, $row, $activities, $productions);
        if (!$prepared['input']) {
            $results[] = ['line' => $line, 'name' => $prepared['name'], 'status' => 'error', 'messages' => $prepared['errors'], 'input' => null];
            continue;
        }
        $input = $prepared['input'];
        $status = 'ok';
        $messages = [];
        foreach (['registration_number', 'tax_number', 'bpg'] as $key) {
            if (!$input[$key]) {
                continue;
            }
            if (isset($seen["$key:{$input[$key]}"])) {
                $status = 'error';
                $messages[] = sprintf('%s %s se ponavlja u datoteci (red %d).', duplicate_field_labels()[$key], $input[$key], $seen["$key:{$input[$key]}"]);
            } else {
                $seen["$key:{$input[$key]}"] = $line;
            }
        }
        foreach (find_duplicates($input) as $m) {
            $label = duplicate_field_labels()[$m['field']];
            if ($m['blocking']) {
                $status = 'error';
                $messages[] = sprintf('%s: klijent već postoji („%s“).', $label, $m['display_name']);
            } else {
                $status = $status === 'ok' ? 'warning' : $status;
                $messages[] = sprintf('Moguć duplikat (%s): „%s“.', mb_strtolower($label), $m['display_name']);
            }
        }
        $results[] = ['line' => $line, 'name' => $prepared['name'], 'status' => $status, 'messages' => array_values(array_unique($messages)), 'input' => $input];
    }
    return $results;
}

/** Pregled pre uvoza: ništa se ne upisuje. */
function preview_import(Ctx $ctx, array $mapping, array $parsed): array
{
    require_perm($ctx, 'create');
    $results = analyze_import(check_mapping($mapping, count($parsed['columns'])), $parsed['rows']);
    $count = static fn($s) => count(array_filter($results, static fn($r) => $r['status'] === $s));
    return ['rows' => array_map(static fn($r) => array_diff_key($r, ['input' => 1]), $results), 'ok' => $count('ok'), 'warnings' => $count('warning'), 'errors' => $count('error')];
}

/**
 * Uvoz ispravnih redova. Redovi sa greškom se preskaču; redovi sa mogućim
 * duplikatom uvoze se samo uz izričitu potvrdu.
 *
 * @return array{imported: int, rejected: array<int,array<string,mixed>>}
 */
function commit_import(Ctx $ctx, array $mapping, array $parsed, bool $include_warnings): array
{
    require_perm($ctx, 'create');
    $mapping = check_mapping($mapping, count($parsed['columns']));
    return tx(static function () use ($ctx, $mapping, $parsed, $include_warnings) {
        $imported = 0;
        $rejected = [];
        foreach (analyze_import($mapping, $parsed['rows']) as $r) {
            $input = $r['input'];
            unset($r['input']);
            if ($r['status'] === 'error' || !$input) {
                $rejected[] = $r;
                continue;
            }
            if ($r['status'] === 'warning' && !$include_warnings) {
                $r['messages'][] = 'Preskočeno: moguć duplikat nije potvrđen.';
                $rejected[] = $r;
                continue;
            }
            try {
                tx(static fn() => insert_client($ctx, $input, true, 'import'));
                $imported++;
            } catch (AppError $e) {
                $r['status'] = 'error';
                $r['messages'] = [$e->getMessage()];
                $rejected[] = $r;
            }
        }
        audit($ctx->user_id, 'import.completed', 'import', null, null, "Uvoz klijenata: uvezeno $imported, odbijeno " . count($rejected),
            ['imported' => $imported, 'rejected' => count($rejected), 'total' => count($parsed['rows'])]);
        return ['imported' => $imported, 'rejected' => $rejected];
    });
}
