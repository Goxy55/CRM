<?php
/**
 * Šifarnici ugrađeni u model i njihovi nazivi za prikaz.
 */

namespace CrmPlatforma;

defined('ABSPATH') || exit;

const CLIENT_TYPES = ['person', 'farm', 'entrepreneur', 'company'];
const CLIENT_STATUSES = ['potential', 'contacted', 'negotiation', 'active', 'inactive', 'archived'];
const COLLABORATION_STATUSES = ['planned', 'negotiation', 'contracted', 'in_progress', 'completed', 'cancelled'];
/** Projekti koji se broje kao aktivni. */
const ACTIVE_COLLABORATION_STATUSES = ['contracted', 'in_progress'];
const CURRENCIES = ['RSD', 'EUR', 'USD', 'CHF'];
/** Dodatne dozvole po osobi; ostalo određuje uloga. */
const PERMISSIONS = ['can_export', 'can_view_sensitive'];
/** Uloge zaposlenih koje master dodeljuje (master je administrator sajta, klijent se poziva sa profila klijenta). */
const STAFF_ROLES = ['supervisor', 'user'];
const TASK_STATUSES = ['open', 'in_progress', 'done', 'cancelled'];
const TASK_PRIORITIES = ['low', 'normal', 'high'];
const REQUEST_STATUSES = ['requested', 'submitted', 'accepted', 'rejected'];

/** @return array<string,string> */
function client_type_labels(): array
{
    return [
        'person' => __('Fizičko lice', 'crm-platforma'),
        'farm' => __('Poljoprivredno gazdinstvo', 'crm-platforma'),
        'entrepreneur' => __('Preduzetnik', 'crm-platforma'),
        'company' => __('Privredno društvo', 'crm-platforma'),
    ];
}

/** @return array<string,string> */
function client_status_labels(): array
{
    return [
        'potential' => __('Potencijalni', 'crm-platforma'),
        'contacted' => __('Kontaktiran', 'crm-platforma'),
        'negotiation' => __('Pregovori', 'crm-platforma'),
        'active' => __('Aktivan', 'crm-platforma'),
        'inactive' => __('Neaktivan', 'crm-platforma'),
        'archived' => __('Arhiviran', 'crm-platforma'),
    ];
}

/** @return array<string,string> */
function collaboration_status_labels(): array
{
    return [
        'planned' => __('Planirano', 'crm-platforma'),
        'negotiation' => __('Pregovori', 'crm-platforma'),
        'contracted' => __('Ugovoreno', 'crm-platforma'),
        'in_progress' => __('U toku', 'crm-platforma'),
        'completed' => __('Završeno', 'crm-platforma'),
        'cancelled' => __('Otkazano', 'crm-platforma'),
    ];
}

/** @return array<string,string> */
function role_labels(): array
{
    return [
        'master' => __('Master (administrator sajta)', 'crm-platforma'),
        'supervisor' => __('Supervizor', 'crm-platforma'),
        'user' => __('Korisnik', 'crm-platforma'),
        'client' => __('Klijent', 'crm-platforma'),
    ];
}

/** @return array<string,string> */
function task_status_labels(): array
{
    return [
        'open' => __('Otvoren', 'crm-platforma'), 'in_progress' => __('U toku', 'crm-platforma'),
        'done' => __('Završen', 'crm-platforma'), 'cancelled' => __('Otkazan', 'crm-platforma'),
    ];
}

/** @return array<string,string> */
function task_priority_labels(): array
{
    return ['low' => __('Nizak', 'crm-platforma'), 'normal' => __('Normalan', 'crm-platforma'), 'high' => __('Visok', 'crm-platforma')];
}

/** @return array<string,string> */
function request_status_labels(): array
{
    return [
        'requested' => __('Traženo', 'crm-platforma'), 'submitted' => __('Dostavljeno', 'crm-platforma'),
        'accepted' => __('Prihvaćeno', 'crm-platforma'), 'rejected' => __('Vraćeno na dopunu', 'crm-platforma'),
    ];
}

/** @return array<string,string> */
function permission_labels(): array
{
    return [
        'can_export' => __('Izvoz izveštaja', 'crm-platforma'),
        'can_view_sensitive' => __('Osetljivi podaci (JMBG)', 'crm-platforma'),
    ];
}

/** @return array<string,string> */
function duplicate_field_labels(): array
{
    return [
        'registration_number' => __('Matični broj', 'crm-platforma'),
        'tax_number' => __('PIB', 'crm-platforma'),
        'bpg' => __('BPG', 'crm-platforma'),
        'jmbg' => __('JMBG', 'crm-platforma'),
        'email' => __('Email', 'crm-platforma'),
        'phone' => __('Telefon', 'crm-platforma'),
    ];
}

function has_person_name(string $type): bool
{
    return $type !== 'company';
}

function has_business(string $type): bool
{
    return $type === 'entrepreneur' || $type === 'company';
}

/** JMBG: 13 cifara i kontrolna cifra po modulu 11. */
function is_valid_jmbg(string $value): bool
{
    if (!preg_match('/^\d{13}$/', $value)) {
        return false;
    }
    $d = array_map('intval', str_split($value));
    $sum = 0;
    for ($i = 0; $i < 6; $i++) {
        $sum += (7 - $i) * ($d[$i] + $d[$i + 6]);
    }
    $control = 11 - ($sum % 11);
    if ($control > 9) {
        $control = 0;
    }
    return $control === $d[12];
}

/** Početne vrednosti šifarnika pri prvoj aktivaciji; administrator ih kasnije menja. */
const DEFAULT_ACTIVITIES = [
    'Poljoprivreda', 'Proizvodnja', 'Trgovina', 'Usluge', 'Građevinarstvo', 'Ugostiteljstvo i turizam', 'Transport',
    'Informacione tehnologije', 'Ostalo',
];
const DEFAULT_PRODUCTIONS = [
    'Ratarstvo', 'Povrtarstvo', 'Voćarstvo', 'Vinogradarstvo', 'Stočarstvo', 'Pčelarstvo', 'Mešovita proizvodnja', 'Ostalo',
];
