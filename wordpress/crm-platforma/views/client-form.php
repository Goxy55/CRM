<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/** @var Ctx $ctx @var ?int $id @var string $title @var array $v @var array $errors @var string $error @var ?array $duplicates
 *  @var array $lookups @var array $persons @var bool $has_jmbg */
$val = static fn(string $k) => $v[$k] ?? '';
$type = in_array($val('type'), CLIENT_TYPES, true) ? $val('type') : 'person';
$selected_productions = array_map('intval', (array) ($v['production_ids'] ?? []));
echo page_header($title);
?>
<form method="post" class="space-y-5" novalidate data-client-form>
  <?php echo form_fields('save'); ?>
  <?php if ($error) : echo alert('error', '', e($error)); endif; ?>
  <?php if ($duplicates) :
      $list = '<ul class="mt-1 list-disc space-y-0.5 pl-5">';
      foreach ($duplicates['matches'] as $m) {
          $list .= '<li>' . e(duplicate_field_labels()[$m['field']]) . ': <a class="font-medium underline" target="_blank" href="' . esc_url(url('klijenti/' . $m['client_id'])) . '">' . e($m['display_name']) . '</a></li>';
      }
      $list .= '</ul>';
      if ($duplicates['blocking']) {
          echo alert('error', __('Klijent sa istim identifikatorom već postoji', 'crm-platforma'), $list . '<p class="mt-2">' . e(__('Matični broj, PIB, BPG i JMBG moraju biti jedinstveni. Otvorite postojećeg klijenta ili ispravite unos.', 'crm-platforma')) . '</p>');
      } else {
          echo alert('warning', __('Mogući duplikati', 'crm-platforma'), $list . '<div class="mt-2 flex flex-wrap items-center gap-3"><p>' . e(__('Isti email ili telefon ne znači nužno da je reč o istom klijentu.', 'crm-platforma'))
              . '</p><button type="submit" name="confirm_duplicates" value="1" class="' . btn('secondary') . '">' . e(__('Ipak sačuvaj', 'crm-platforma')) . '</button></div>');
      }
  endif; ?>

  <section class="<?php echo CARD; ?>">
    <?php echo card_header(__('Osnovni podaci', 'crm-platforma')); ?>
    <div class="grid grid-cols-1 gap-4 p-4 sm:grid-cols-2 sm:p-5">
      <?php echo field(__('Tip klijenta', 'crm-platforma'), 'type', select('type', client_type_labels(), $type, ['data-client-type' => true]), $errors, '', true); ?>
      <?php echo field(__('Status klijenta', 'crm-platforma'), 'status', select('status', client_status_labels(), $val('status')), $errors, '', true); ?>
      <div data-show-for="entrepreneur company" class="sm:col-span-2">
        <?php echo field(__('Naziv firme / radnje', 'crm-platforma'), 'company_name', input('company_name', $val('company_name'), [], $errors), $errors, '', true); ?>
      </div>
      <div data-show-for="person farm entrepreneur"><?php echo field(__('Ime', 'crm-platforma'), 'first_name', input('first_name', $val('first_name'), ['autocomplete' => 'off'], $errors), $errors); ?></div>
      <div data-show-for="person farm entrepreneur"><?php echo field(__('Prezime', 'crm-platforma'), 'last_name', input('last_name', $val('last_name'), ['autocomplete' => 'off'], $errors), $errors); ?></div>
      <div data-show-for="entrepreneur company"><?php echo field(__('Matični broj', 'crm-platforma'), 'registration_number', input('registration_number', $val('registration_number'), ['inputmode' => 'numeric'], $errors), $errors, __('8 cifara', 'crm-platforma')); ?></div>
      <div data-show-for="entrepreneur company"><?php echo field(__('PIB', 'crm-platforma'), 'tax_number', input('tax_number', $val('tax_number'), ['inputmode' => 'numeric'], $errors), $errors, __('9 cifara', 'crm-platforma')); ?></div>
      <?php if ($ctx->can('sensitive') && jmbg_enabled()) : ?>
        <div data-show-for="person farm entrepreneur">
          <?php echo field(__('JMBG', 'crm-platforma'), 'jmbg', input('jmbg', '', ['inputmode' => 'numeric', 'autocomplete' => 'off'], $errors), $errors,
              $has_jmbg ? __('JMBG je upisan. Ostavite prazno da ostane isti, ili unesite novi.', 'crm-platforma') : __('Opciono. Samo uz pravni osnov obrade; čuva se šifrovano.', 'crm-platforma')); ?>
          <?php if ($has_jmbg) : echo checkbox('remove_jmbg', __('Ukloni upisani JMBG', 'crm-platforma'), !empty($v['remove_jmbg'])); endif; ?>
        </div>
      <?php endif; ?>
      <div data-show-for="farm entrepreneur">
        <?php echo field(__('Povezano fizičko lice', 'crm-platforma'), 'linked_person_id',
            select('linked_person_id', array_column(array_filter($persons, static fn($p) => $p['id'] !== $id), 'name', 'id'), $val('linked_person_id'), [], '—'),
            $errors, __('Klijent – fizičko lice koje stoji iza gazdinstva ili radnje.', 'crm-platforma')); ?>
      </div>
    </div>
  </section>

  <section class="<?php echo CARD; ?>">
    <?php echo card_header(__('Kontakt i adresa', 'crm-platforma')); ?>
    <div class="grid grid-cols-1 gap-4 p-4 sm:grid-cols-2 sm:p-5">
      <?php echo field(__('Telefon', 'crm-platforma'), 'phone', input('phone', $val('phone'), ['type' => 'tel'], $errors), $errors); ?>
      <?php echo field(__('Email', 'crm-platforma'), 'email', input('email', $val('email'), ['type' => 'email'], $errors), $errors); ?>
      <?php echo field(__('Adresa', 'crm-platforma'), 'address', input('address', $val('address'), [], $errors), $errors, '', false, 'sm:col-span-2'); ?>
      <?php echo field(__('Mesto', 'crm-platforma'), 'city', input('city', $val('city'), [], $errors), $errors); ?>
      <?php echo field(__('Opština', 'crm-platforma'), 'municipality', input('municipality', $val('municipality'), [], $errors), $errors); ?>
    </div>
  </section>

  <section class="<?php echo CARD; ?>">
    <?php echo card_header(__('Poslovni odnos', 'crm-platforma')); ?>
    <div class="grid grid-cols-1 gap-4 p-4 sm:grid-cols-2 sm:p-5">
      <?php echo field(__('Delatnost', 'crm-platforma'), 'activity_id', select('activity_id', options_of($lookups['activities'], $val('activity_id')), $val('activity_id'), [], '—'), $errors); ?>
      <?php if ($ctx->sees_all()) :
          echo field(__('Vlasnik klijenta (odgovorna osoba)', 'crm-platforma'), 'responsible_user_id', select('responsible_user_id', options_of($lookups['members'], $val('responsible_user_id')), $val('responsible_user_id'), [], __('Nije dodeljeno', 'crm-platforma')), $errors);
      else : ?>
        <div><p class="mb-1 text-sm font-medium text-slate-700"><?php echo e(__('Vlasnik klijenta (odgovorna osoba)', 'crm-platforma')); ?></p>
          <p class="text-sm text-slate-600"><?php echo e($id ? (user_name((int) $val('responsible_user_id')) ?: __('Nije dodeljeno', 'crm-platforma')) : $ctx->name); ?></p>
          <p class="mt-0.5 text-xs text-slate-500"><?php echo e(__('Vlasnika menja supervizor.', 'crm-platforma')); ?></p></div>
      <?php endif; ?>
      <?php echo field(__('Datum prvog kontakta', 'crm-platforma'), 'first_contact_date', input('first_contact_date', $val('first_contact_date'), ['type' => 'date'], $errors), $errors); ?>
      <?php echo field(__('Napomena', 'crm-platforma'), 'note', textarea('note', $val('note')), $errors, '', false, 'sm:col-span-2'); ?>
    </div>
  </section>

  <section class="<?php echo CARD; ?>">
    <?php echo card_header(__('Poljoprivreda', 'crm-platforma'), __('Popunjava se samo za klijente koji se bave poljoprivrednom proizvodnjom.', 'crm-platforma')); ?>
    <div class="space-y-4 p-4 sm:p-5">
      <div data-hide-for="farm"><?php echo checkbox('agricultural', __('Klijent se bavi poljoprivrednom proizvodnjom', 'crm-platforma'), !empty($v['agricultural']), ['data-agricultural' => true]); ?></div>
      <div data-agricultural-fields class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <?php echo field(__('Broj poljoprivrednog gazdinstva (BPG)', 'crm-platforma'), 'bpg', input('bpg', $val('bpg'), ['inputmode' => 'numeric'], $errors), $errors, __('12 cifara', 'crm-platforma')); ?>
        <?php echo field(__('Primarna proizvodnja', 'crm-platforma'), 'primary_production_id', select('primary_production_id', array_column($lookups['productions'], 'name', 'id'), $val('primary_production_id'), [], '—'), $errors); ?>
        <fieldset class="sm:col-span-2">
          <legend class="mb-1.5 text-sm font-medium text-slate-700"><?php echo e(__('Vrste proizvodnje', 'crm-platforma')); ?></legend>
          <div class="grid grid-cols-1 gap-x-4 gap-y-1 sm:grid-cols-2 lg:grid-cols-4">
            <?php foreach ($lookups['productions'] as $p) {
                $checked = in_array((int) $p['id'], $selected_productions, true);
                if ($p['active'] || $checked) {
                    echo checkbox('production_ids[]', $p['name'], $checked, ['value' => $p['id'], 'id' => 'production-' . $p['id']]);
                }
            } ?>
          </div>
        </fieldset>
      </div>
    </div>
  </section>

  <div class="flex flex-wrap gap-2">
    <button type="submit" class="<?php echo btn('primary'); ?>"><?php echo e(__('Sačuvaj', 'crm-platforma')); ?></button>
    <a class="<?php echo btn('secondary'); ?>" href="<?php echo esc_url($id ? url("klijenti/$id") : url('klijenti')); ?>"><?php echo e(__('Otkaži', 'crm-platforma')); ?></a>
  </div>
</form>
