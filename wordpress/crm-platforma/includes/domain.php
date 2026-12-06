<?php
/**
 * Šifarnici ugrađeni u model i njihovi nazivi za prikaz.
 */

namespace CrmPlatforma;

defined('ABSPATH') || exit;

const CLIENT_TYPES = ['person', 'farm', 'entrepreneur', 'company'];
const CLIENT_STATUSES = ['potential', 'contacted', 'negotiation', 'active', 'inactive', 'archived'];
const COLLABORATION_STATUSES = ['planned', 'negotiation', 'contracted', 'in_progress', 'completed', 'cancelled'];
/** Saradnje koje se broje kao aktivne. */
const ACTIVE_COLLABORATION_STATUSES = ['contracted', 'in_progress'];
const CURRENCIES = ['RSD', 'EUR', 'USD', 'CHF'];
const PERMISSIONS = ['can_view', 'can_create', 'can_edit', 'can_export', 'can_view_sensitive'];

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
    return ['admin' => __('Administrator', 'crm-platforma'), 'user' => __('Korisnik', 'crm-platforma')];
}

/** @return array<string,string> */
function permission_labels(): array
{
    return [
        'can_view' => __('Pregled podataka', 'crm-platforma'),
        'can_create' => __('Unos', 'crm-platforma'),
        'can_edit' => __('Izmena', 'crm-platforma'),
        'can_export' => __('Izvoz', 'crm-platforma'),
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
