<?php
/**
 * Provera i normalizacija formulara: prazno postaje null, a polja koja ne
 * pripadaju izabranom tipu klijenta se odbacuju.
 */

namespace CrmPlatforma;

defined('ABSPATH') || exit;

function text_field(array $in, string $key, int $max, array &$errors): string
{
    $value = isset($in[$key]) && is_scalar($in[$key]) ? trim((string) $in[$key]) : '';
    if (mb_strlen($value) > $max) {
        $errors[$key] = sprintf(__('Najviše %d znakova.', 'crm-platforma'), $max);
    }
    return $value;
}

function nil(string $value): ?string
{
    return $value === '' ? null : $value;
}

function valid_date(string $value): bool
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
        return false;
    }
    return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}

function id_field(array $in, string $key, array &$errors): ?int
{
    $raw = isset($in[$key]) && is_scalar($in[$key]) ? trim((string) $in[$key]) : '';
    if ($raw === '') {
        return null;
    }
    $id = positive_int($raw);
    if ($id === null) {
        $errors[$key] = __('Neispravan izbor.', 'crm-platforma');
    }
    return $id;
}

/**
 * @param array<string,mixed> $in Polja formulara klijenta.
 * @return array<string,mixed> Normalizovan zapis.
 */
function validate_client(array $in): array
{
    $e = [];
    $type = in_array($in['type'] ?? '', CLIENT_TYPES, true) ? $in['type'] : null;
    if (!$type) {
        $e['type'] = __('Izaberite tip klijenta.', 'crm-platforma');
        $type = 'person';
    }
    $status = in_array($in['status'] ?? 'potential', CLIENT_STATUSES, true) ? ($in['status'] ?? 'potential') : null;
    if (!$status) {
        $e['status'] = __('Nepoznat status.', 'crm-platforma');
        $status = 'potential';
    }
    $first = text_field($in, 'first_name', 80, $e);
    $last = text_field($in, 'last_name', 80, $e);
    $company = text_field($in, 'company_name', 200, $e);
    $jmbg = preg_replace('/\s+/', '', text_field($in, 'jmbg', 20, $e));
    $remove_jmbg = !empty($in['remove_jmbg']);
    $ids = [];
    foreach (['registration_number' => 8, 'tax_number' => 9, 'bpg' => 12] as $key => $len) {
        $ids[$key] = preg_replace('/[\s.\-\/]/', '', text_field($in, $key, 20, $e));
        if ($ids[$key] !== '' && !preg_match("/^\\d{{$len}}$/", $ids[$key])) {
            $e[$key] = sprintf(__('%s ima tačno %d cifara.', 'crm-platforma'), duplicate_field_labels()[$key], $len);
        }
    }
    $phone = text_field($in, 'phone', 40, $e);
    $email = strtolower(text_field($in, 'email', 200, $e));
    if ($email !== '' && !is_email($email)) {
        $e['email'] = __('Neispravna email adresa.', 'crm-platforma');
    }
    $address = text_field($in, 'address', 200, $e);
    $city = text_field($in, 'city', 100, $e);
    $municipality = text_field($in, 'municipality', 100, $e);
    $note = text_field($in, 'note', 4000, $e);
    $date = text_field($in, 'first_contact_date', 10, $e);
    if ($date !== '' && !valid_date($date)) {
        $e['first_contact_date'] = __('Neispravan datum.', 'crm-platforma');
    }
    $activity = id_field($in, 'activity_id', $e);
    $responsible = id_field($in, 'responsible_user_id', $e);
    $linked = id_field($in, 'linked_person_id', $e);
    $productions = [];
    foreach ((array) ($in['production_ids'] ?? []) as $raw) {
        $id = positive_int(is_scalar($raw) ? (string) $raw : '');
        if ($id) {
            $productions[$id] = $id;
        }
    }
    $productions = array_values($productions);
    $primary = id_field($in, 'primary_production_id', $e);

    $business = has_business($type);
    if ($business && $company === '') {
        $e['company_name'] = __('Unesite naziv.', 'crm-platforma');
    }
    if (!$business) {
        if ($first === '') {
            $e['first_name'] = __('Unesite ime.', 'crm-platforma');
        }
        if ($last === '') {
            $e['last_name'] = __('Unesite prezime.', 'crm-platforma');
        }
    }
    if ($type === 'entrepreneur' && ($first === '') !== ($last === '')) {
        $e[$first === '' ? 'first_name' : 'last_name'] = __('Unesite i ime i prezime, ili ostavite oba prazna.', 'crm-platforma');
    }
    if ($jmbg !== '' && !is_valid_jmbg($jmbg)) {
        $e['jmbg'] = __('JMBG nije ispravan.', 'crm-platforma');
    }
    if ($primary && !in_array($primary, $productions, true)) {
        $e['primary_production_id'] = __('Primarna proizvodnja mora biti među izabranim.', 'crm-platforma');
    }
    if (count($productions) > 50) {
        $e['production_ids'] = __('Previše vrsta proizvodnje.', 'crm-platforma');
    }
    if ($e) {
        throw invalid(__('Proverite označena polja.', 'crm-platforma'), $e);
    }

    $person = has_person_name($type) && $first !== '' && $last !== '';
    $agricultural = $type === 'farm' || !empty($in['agricultural']);
    $productions = $agricultural ? $productions : [];
    return [
        'type' => $type,
        'status' => $status,
        'first_name' => $person ? $first : null,
        'last_name' => $person ? $last : null,
        'company_name' => $business ? $company : null,
        'display_name' => $business ? $company : trim("$first $last"),
        // null = bez promene; '' = ukloni; tekst = nova vrednost.
        'jmbg' => !$person || $remove_jmbg ? '' : ($jmbg !== '' ? $jmbg : null),
        'registration_number' => $business ? nil($ids['registration_number']) : null,
        'tax_number' => $business ? nil($ids['tax_number']) : null,
        'bpg' => $agricultural ? nil($ids['bpg']) : null,
        'phone' => nil($phone),
        'phone_digits' => nil(preg_replace('/\D/', '', $phone)),
        'email' => nil($email),
        'address' => nil($address),
        'city' => nil($city),
        'municipality' => nil($municipality),
        'activity_id' => $activity,
        'responsible_user_id' => $responsible,
        'linked_person_id' => in_array($type, ['farm', 'entrepreneur'], true) ? $linked : null,
        'first_contact_date' => nil($date),
        'note' => nil($note),
        'production_ids' => $productions,
        'primary_production_id' => $primary && in_array($primary, $productions, true) ? $primary : null,
    ];
}

/** @return array<string,mixed> */
function validate_collaboration(array $in): array
{
    $e = [];
    $client = id_field($in, 'client_id', $e);
    if (!$client && !isset($e['client_id'])) {
        $e['client_id'] = __('Izaberite klijenta.', 'crm-platforma');
    }
    $service = id_field($in, 'service_id', $e);
    if (!$service && !isset($e['service_id'])) {
        $e['service_id'] = __('Izaberite uslugu.', 'crm-platforma');
    }
    $title = text_field($in, 'title', 200, $e);
    if ($title === '') {
        $e['title'] = __('Unesite naziv saradnje.', 'crm-platforma');
    }
    $description = text_field($in, 'description', 2000, $e);
    $start = text_field($in, 'start_date', 10, $e);
    $end = text_field($in, 'planned_end_date', 10, $e);
    foreach (['start_date' => $start, 'planned_end_date' => $end] as $key => $value) {
        if ($value !== '' && !valid_date($value)) {
            $e[$key] = __('Neispravan datum.', 'crm-platforma');
        }
    }
    if ($start !== '' && $end !== '' && !isset($e['start_date']) && !isset($e['planned_end_date']) && $end < $start) {
        $e['planned_end_date'] = __('Planirani završetak ne može biti pre početka.', 'crm-platforma');
    }
    $status = $in['status'] ?? 'planned';
    if (!in_array($status, COLLABORATION_STATUSES, true)) {
        $e['status'] = __('Nepoznat status.', 'crm-platforma');
    }
    $value = text_field($in, 'contract_value', 20, $e);
    if ($value !== '' && !preg_match('/^\d{1,12}([.,]\d{1,2})?$/', $value)) {
        $e['contract_value'] = __('Unesite iznos, najviše dve decimale.', 'crm-platforma');
    }
    $currency = strtoupper(text_field($in, 'currency', 3, $e));
    if (!preg_match('/^[A-Z]{3}$/', $currency)) {
        $e['currency'] = __('Valuta je troslovna oznaka (npr. RSD).', 'crm-platforma');
    }
    $responsible = id_field($in, 'responsible_user_id', $e);
    $note = text_field($in, 'note', 4000, $e);
    if ($e) {
        throw invalid(__('Proverite označena polja.', 'crm-platforma'), $e);
    }
    return [
        'client_id' => $client,
        'service_id' => $service,
        'title' => $title,
        'description' => nil($description),
        'start_date' => nil($start),
        'planned_end_date' => nil($end),
        'status' => $status,
        // Iznos ostaje tekst sve do baze (DECIMAL), bez prolaska kroz float.
        'contract_value' => $value === '' ? null : str_replace(',', '.', $value),
        'currency' => $currency,
        'responsible_user_id' => $responsible,
        'note' => nil($note),
    ];
}
