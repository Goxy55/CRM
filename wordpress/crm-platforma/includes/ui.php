<?php
/**
 * Pomoćne funkcije za prikaz. Sav tekst iz baze i od korisnika prolazi kroz
 * esc_html / esc_attr; klase su iste kao u veb verziji (Tailwind).
 */

namespace CrmPlatforma;

defined('ABSPATH') || exit;

function e(mixed $text): string
{
    return esc_html((string) ($text ?? ''));
}

function a(mixed $text): string
{
    return esc_attr((string) ($text ?? ''));
}

function format_date(?string $ymd): string
{
    if (!$ymd) {
        return '—';
    }
    [$y, $m, $d] = array_pad(explode('-', substr($ymd, 0, 10)), 3, '');
    return "$d.$m.$y.";
}

function format_datetime(?string $mysql): string
{
    if (!$mysql) {
        return '—';
    }
    return format_date($mysql) . ' ' . substr($mysql, 11, 5);
}

/** Iznos iz baze (tekst DECIMAL) u obliku 1.234.567,89, bez prolaska kroz float. */
function format_money(?string $value, string $currency): string
{
    if ($value === null || $value === '') {
        return '—';
    }
    [$int, $dec] = array_pad(explode('.', $value, 2), 2, '');
    $int = ltrim($int, '0') ?: '0';
    $grouped = strrev(implode('.', str_split(strrev($int), 3)));
    return $grouped . ',' . str_pad(substr($dec, 0, 2), 2, '0') . ' ' . $currency;
}

/** Iznos bez valute (1.234,50), za tabele izveštaja; prazno ostaje prazno. */
function format_amount(?string $value): string
{
    return $value === null || $value === '' ? '' : trim(substr(format_money($value, ''), 0, -1));
}

function btn(string $variant = 'primary', string $extra = ''): string
{
    $base = 'inline-flex items-center justify-center gap-2 rounded-md px-3.5 py-2 text-sm font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-60 min-h-10 cursor-pointer';
    $variants = [
        'primary' => 'bg-brand-600 text-white hover:bg-brand-700',
        'secondary' => 'border border-slate-300 bg-white text-slate-800 hover:bg-slate-50',
        'ghost' => 'text-slate-700 hover:bg-slate-100',
        'danger' => 'border border-red-300 bg-white text-red-700 hover:bg-red-50',
        'small' => 'border border-slate-300 bg-white text-slate-800 hover:bg-slate-50 !min-h-8 !px-2 !py-1 text-xs',
        'small-danger' => 'border border-red-300 bg-white text-red-700 hover:bg-red-50 !min-h-8 !px-2 !py-1 text-xs',
    ];
    return trim($base . ' ' . $variants[$variant] . ' ' . $extra);
}

const CONTROL = 'block w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 disabled:bg-slate-100 aria-[invalid=true]:border-red-500 min-h-10';

/** Atributi kao HTML; true = samo ime atributa, false/null = izostavljen. */
function attrs(array $attrs): string
{
    $html = '';
    foreach ($attrs as $name => $value) {
        if ($value === false || $value === null) {
            continue;
        }
        $html .= $value === true ? ' ' . $name : ' ' . $name . '="' . a($value) . '"';
    }
    return $html;
}

function input(string $name, mixed $value = '', array $attrs = [], array $errors = []): string
{
    $id = $attrs['id'] ?? $name;
    $invalid = isset($errors[$name]);
    return '<input' . attrs(['id' => $id, 'name' => $name, 'value' => (string) ($value ?? ''), 'class' => CONTROL . ' ' . ($attrs['class'] ?? ''),
        'aria-invalid' => $invalid ? 'true' : null, 'aria-describedby' => $invalid ? "$id-error" : null] + $attrs) . '>';
}

function textarea(string $name, mixed $value = '', array $attrs = []): string
{
    return '<textarea' . attrs(['id' => $attrs['id'] ?? $name, 'name' => $name, 'rows' => 3, 'class' => CONTROL] + $attrs) . '>' . e($value) . '</textarea>';
}

/** @param array<int|string,string> $options vrednost => naziv */
function select(string $name, array $options, mixed $selected = '', array $attrs = [], ?string $empty = null): string
{
    $html = '<select' . attrs(['id' => $attrs['id'] ?? $name, 'name' => $name, 'class' => CONTROL . ' ' . ($attrs['class'] ?? '')] + $attrs) . '>';
    if ($empty !== null) {
        $html .= '<option value="">' . e($empty) . '</option>';
    }
    foreach ($options as $value => $label) {
        $html .= '<option value="' . a($value) . '"' . ((string) $value === (string) ($selected ?? '') ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return $html . '</select>';
}

function field(string $label, string $for, string $control, array $errors = [], string $hint = '', bool $required = false, string $class = ''): string
{
    $error = $errors[$for] ?? '';
    return '<div class="' . a($class) . '"><label for="' . a($for) . '" class="mb-1 block text-sm font-medium text-slate-700">' . e($label)
        . ($required ? '<span aria-hidden="true" class="text-red-600"> *</span>' : '') . '</label>' . $control
        . ($hint && !$error ? '<p class="mt-1 text-xs text-slate-500">' . e($hint) . '</p>' : '')
        . ($error ? '<p id="' . a($for) . '-error" role="alert" class="mt-1 text-xs text-red-700">' . e($error) . '</p>' : '') . '</div>';
}

function checkbox(string $name, string $label, bool $checked, array $attrs = []): string
{
    return '<label class="flex min-h-9 items-center gap-2 text-sm text-slate-800"><input type="checkbox"'
        . attrs(['name' => $name, 'value' => $attrs['value'] ?? '1', 'checked' => $checked, 'class' => 'h-4 w-4'] + $attrs) . '> ' . e($label) . '</label>';
}

function badge(string $text, string $tone = 'neutral'): string
{
    $tones = [
        'neutral' => 'bg-slate-100 text-slate-700 ring-slate-200', 'slate' => 'bg-slate-100 text-slate-500 ring-slate-200',
        'blue' => 'bg-blue-50 text-blue-800 ring-blue-200', 'green' => 'bg-emerald-50 text-emerald-800 ring-emerald-200',
        'amber' => 'bg-amber-50 text-amber-800 ring-amber-200', 'red' => 'bg-red-50 text-red-800 ring-red-200',
    ];
    return '<span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap ring-1 ring-inset ' . $tones[$tone] . '">' . e($text) . '</span>';
}

function client_status_badge(string $status): string
{
    $tones = ['potential' => 'neutral', 'contacted' => 'blue', 'negotiation' => 'amber', 'active' => 'green', 'inactive' => 'slate', 'archived' => 'slate'];
    return badge(client_status_labels()[$status] ?? $status, $tones[$status] ?? 'neutral');
}

function collaboration_status_badge(string $status): string
{
    $tones = ['planned' => 'neutral', 'negotiation' => 'amber', 'contracted' => 'blue', 'in_progress' => 'green', 'completed' => 'slate', 'cancelled' => 'red'];
    return badge(collaboration_status_labels()[$status] ?? $status, $tones[$status] ?? 'neutral');
}

function task_status_badge(string $status): string
{
    $tones = ['open' => 'blue', 'in_progress' => 'amber', 'done' => 'green', 'cancelled' => 'slate'];
    return badge(task_status_labels()[$status] ?? $status, $tones[$status] ?? 'neutral');
}

function request_status_badge(string $status): string
{
    $tones = ['requested' => 'amber', 'submitted' => 'blue', 'accepted' => 'green', 'rejected' => 'red'];
    return badge(request_status_labels()[$status] ?? $status, $tones[$status] ?? 'neutral');
}

/** Link za preuzimanje dokumenta (provera prava je na serveru). */
function document_link(array $d): string
{
    return '<a class="inline-flex items-center gap-1 font-medium text-brand-700 hover:underline" href="' . esc_url(url('dokument/' . (int) $d['id'])) . '" data-document>'
        . '<svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6"/></svg>'
        . e($d['original_name']) . '</a> <span class="text-xs text-slate-500">' . e(size_format((int) $d['size'], 1)) . '</span>';
}

/** Polje za izbor fajla sa ograničenjima koje server proverava. */
function file_input(string $name, string $id, bool $required = false): string
{
    return '<input id="' . a($id) . '" name="' . a($name) . '" type="file"' . ($required ? ' required' : '')
        . ' accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.odt,.ods,.txt,.csv,.zip" class="' . CONTROL . ' py-1.5">';
}

function alert(string $tone, string $title, string $body_html = ''): string
{
    $styles = [
        'info' => 'border-blue-200 bg-blue-50 text-blue-900', 'error' => 'border-red-200 bg-red-50 text-red-900',
        'warning' => 'border-amber-200 bg-amber-50 text-amber-900', 'success' => 'border-emerald-200 bg-emerald-50 text-emerald-900',
    ];
    return '<div role="' . ($tone === 'error' ? 'alert' : 'status') . '" class="rounded-md border px-4 py-3 text-sm ' . $styles[$tone] . '">'
        . ($title !== '' ? '<p class="font-medium">' . e($title) . '</p>' : '')
        . ($body_html !== '' ? '<div class="' . ($title !== '' ? 'mt-1' : '') . '">' . $body_html . '</div>' : '') . '</div>';
}

function page_header(string $title, string $description = '', string $actions_html = ''): string
{
    return '<div class="mb-5 flex flex-wrap items-start justify-between gap-3"><div><h1 class="text-xl font-semibold text-slate-900 sm:text-2xl">'
        . e($title) . '</h1>' . ($description !== '' ? '<p class="mt-1 text-sm text-slate-600">' . e($description) . '</p>' : '') . '</div>'
        . ($actions_html !== '' ? '<div class="flex flex-wrap items-center gap-2">' . $actions_html . '</div>' : '') . '</div>';
}

function card_header(string $title, string $description = '', string $action_html = ''): string
{
    return '<div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-200 px-4 py-3 sm:px-5"><div><h2 class="text-base font-semibold text-slate-900">'
        . e($title) . '</h2>' . ($description !== '' ? '<p class="mt-0.5 text-sm text-slate-500">' . e($description) . '</p>' : '') . '</div>' . $action_html . '</div>';
}

const CARD = 'rounded-lg border border-slate-200 bg-white shadow-xs';
const TH = 'border-b border-slate-200 bg-slate-50 px-4 py-2.5 text-xs font-semibold tracking-wide text-slate-600 uppercase';
const TD = 'border-b border-slate-100 px-4 py-2.5 align-top text-slate-800';

function empty_state(string $title, string $description = '', string $action_html = ''): string
{
    return '<div class="px-4 py-10 text-center"><p class="text-sm font-medium text-slate-900">' . e($title) . '</p>'
        . ($description !== '' ? '<p class="mx-auto mt-1 max-w-md text-sm text-slate-500">' . e($description) . '</p>' : '')
        . ($action_html !== '' ? '<div class="mt-4 flex justify-center">' . $action_html . '</div>' : '') . '</div>';
}

/** Kolone: [ključ, naziv, vrsta]; vrsta: text|date|datetime|money|client_status|collab_status|client_type|link:{putanja sa {id}}|number. */
function data_table(string $caption, array $columns, array $rows): string
{
    $html = '<div class="overflow-x-auto"><table class="crm-sortable w-full min-w-max border-collapse text-left text-sm"><caption class="sr-only">' . e($caption) . '</caption><thead><tr>';
    foreach ($columns as $i => [$key, $label, $kind]) {
        $numeric = in_array($kind, ['money', 'number'], true);
        $sortable = $kind !== 'action';
        $html .= '<th scope="col" aria-sort="none" class="' . TH . ($numeric ? ' text-right' : '') . '">' . ($sortable
            ? '<button type="button" data-sort-col="' . $i . '" class="inline-flex cursor-pointer items-center gap-1 uppercase hover:text-slate-900">' . e($label) . '<span aria-hidden="true" class="text-slate-400">↕</span></button>'
            : e($label)) . '</th>';
    }
    $html .= '</tr></thead><tbody>';
    foreach ($rows as $row) {
        $html .= '<tr class="hover:bg-slate-50">';
        foreach ($columns as [$key, $label, $kind]) {
            $value = $row[$key] ?? null;
            $sort = is_scalar($value) ? (string) $value : '';
            $cell = match (true) {
                $kind === 'date' => e(format_date($value)),
                $kind === 'datetime' => e(format_datetime($value)),
                $kind === 'money' => e(format_money($value, (string) ($row['currency'] ?? ''))),
                $kind === 'client_status' => client_status_badge((string) $value),
                $kind === 'collab_status' => collaboration_status_badge((string) $value),
                $kind === 'client_type' => e(client_type_labels()[$value] ?? $value),
                str_starts_with($kind, 'link:'), $kind === 'action' => '<a class="font-medium text-brand-700 hover:underline" href="'
                    . esc_url(url(preg_replace_callback('/\{(\w+)\}/', static fn($m) => (string) ($row[$m[1]] ?? ''), substr($kind === 'action' ? 'link:klijenti/{id}' : $kind, 5))))
                    . '">' . e($kind === 'action' ? $label : ($value ?? '—')) . '</a>',
                default => $value === null || $value === '' ? '—' : e($value),
            };
            $numeric = in_array($kind, ['money', 'number'], true);
            $html .= '<td data-sort="' . a($sort) . '" class="' . TD . ($numeric ? ' text-right tabular-nums' : '') . '">' . $cell . '</td>';
        }
        $html .= '</tr>';
    }
    return $html . '</tbody></table></div>';
}

function pagination(int $page, int $per_page, int $total, callable $href): string
{
    $pages = max((int) ceil($total / $per_page), 1);
    if ($pages <= 1) {
        return '';
    }
    $html = '<div class="flex items-center justify-between gap-3 px-4 py-3 text-sm text-slate-600"><span>' . e(sprintf(__('Strana %d od %d · ukupno %d', 'crm-platforma'), $page, $pages, $total)) . '</span><div class="flex gap-2">';
    if ($page > 1) {
        $html .= '<a class="' . btn('secondary') . '" href="' . esc_url($href($page - 1)) . '">' . e(__('Prethodna', 'crm-platforma')) . '</a>';
    }
    if ($page < $pages) {
        $html .= '<a class="' . btn('secondary') . '" href="' . esc_url($href($page + 1)) . '">' . e(__('Sledeća', 'crm-platforma')) . '</a>';
    }
    return $html . '</div></div>';
}

function definition_list(array $items): string
{
    $html = '<dl class="grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-2 lg:grid-cols-3">';
    foreach ($items as [$term, $value_html]) {
        $html .= '<div><dt class="text-xs font-medium tracking-wide text-slate-500 uppercase">' . e($term) . '</dt><dd class="mt-0.5 text-sm break-words text-slate-900">'
            . ($value_html === '' || $value_html === null ? '—' : $value_html) . '</dd></div>';
    }
    return $html . '</dl>';
}

function tabs(array $tabs, string $active): string
{
    $html = '<nav aria-label="' . a(__('Odeljci', 'crm-platforma')) . '" class="mb-4 flex gap-1 overflow-x-auto border-b border-slate-200">';
    foreach ($tabs as [$key, $label, $href]) {
        $on = $key === $active;
        $html .= '<a href="' . esc_url($href) . '"' . ($on ? ' aria-current="page"' : '') . ' class="-mb-px border-b-2 px-3 py-2.5 text-sm font-medium whitespace-nowrap '
            . ($on ? 'border-brand-600 text-brand-700' : 'border-transparent text-slate-600 hover:text-slate-900') . '">' . e($label) . '</a>';
    }
    return $html . '</nav>';
}

/** Skriveni podaci obaveznih za svaki POST: zaštita od CSRF i naziv radnje. */
function form_fields(string $action): string
{
    return wp_nonce_field('crm_platforma', '_crm_nonce', false, false) . '<input type="hidden" name="crm_action" value="' . a($action) . '">';
}

/** Izbor iz liste [id, name, active]: neaktivne stavke se nude samo ako su već izabrane. */
function options_of(array $items, mixed $current = null): array
{
    $options = [];
    foreach ($items as $item) {
        if (!empty($item['active']) || (string) $item['id'] === (string) $current) {
            $options[$item['id']] = $item['name'] . (empty($item['active']) ? ' (' . __('neaktivno', 'crm-platforma') . ')' : '');
        }
    }
    return $options;
}

/** Ugrađuje šablon iz views/ sa zadatim promenljivama i vraća HTML. */
function view(string $name, array $vars = []): string
{
    extract($vars, EXTR_SKIP);
    ob_start();
    include CRM_PLATFORMA_DIR . "views/$name.php";
    return (string) ob_get_clean();
}
