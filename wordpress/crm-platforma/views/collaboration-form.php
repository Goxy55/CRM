<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/** @var Ctx $ctx @var ?array $k @var array $v @var array $errors @var string $error @var array $clients @var array $lookups @var bool $readonly @var array $tasks */
$val = static fn(string $key) => $v[$key] ?? '';
$ro = $readonly ? ['disabled' => true] : [];
$active_services = array_filter($lookups['services'], static fn($s) => $s['active']);
if ($k) {
    $status = $ctx->can('edit')
        ? '<form method="post">' . form_fields('status') . '<label for="quick-status" class="sr-only">' . e(__('Promena statusa', 'crm-platforma')) . '</label>'
            . select('status', collaboration_status_labels(), $k['status'], ['id' => 'quick-status', 'class' => '!w-auto min-w-36', 'data-autosubmit' => true,
                'data-confirm-value' => 'cancelled', 'data-confirm' => __('Označiti projekat kao otkazan?', 'crm-platforma')])
            . '<noscript><button class="' . btn('small') . ' mt-1">' . e(__('Promeni', 'crm-platforma')) . '</button></noscript></form>'
        : collaboration_status_badge($k['status']);
    echo page_header($k['title'], sprintf('%s · %s %s · %s %s', $k['client_name'], __('kreirano', 'crm-platforma'), format_datetime($k['created_at']),
        __('poslednja izmena', 'crm-platforma'), format_datetime($k['updated_at'])), $status);
} else {
    echo page_header(__('Novi projekat', 'crm-platforma'));
    if (!$active_services) {
        echo alert('warning', __('Katalog usluga je prazan', 'crm-platforma'), e($ctx->is_admin() ? __('Projekat se vezuje za uslugu iz kataloga. Dodajte prvu uslugu u administraciji.', 'crm-platforma')
            : __('Projekat se vezuje za uslugu iz kataloga. Zamolite mastera da doda usluge.', 'crm-platforma'))
            . ($ctx->is_admin() ? '<div class="mt-3"><a class="' . btn('primary') . '" href="' . esc_url(url('administracija', ['tab' => 'usluge'])) . '">' . e(__('Katalog usluga', 'crm-platforma')) . '</a></div>' : ''));
        return;
    }
    if (!$clients) {
        echo alert('warning', __('Još nema klijenata', 'crm-platforma'), '<div class="mt-3"><a class="' . btn('primary') . '" href="' . esc_url(url('klijenti/novi')) . '">' . e(__('Novi klijent', 'crm-platforma')) . '</a></div>');
        return;
    }
}
$currencies = array_unique(array_merge(CURRENCIES, [$val('currency') ?: 'RSD']));
?>
<form method="post" class="space-y-5" novalidate>
  <?php echo form_fields('save'); ?>
  <?php if ($error) : echo alert('error', '', e($error)); endif; ?>
  <section class="<?php echo CARD; ?>">
    <div class="grid grid-cols-1 gap-4 p-4 sm:grid-cols-2 sm:p-5">
      <?php echo field(__('Klijent', 'crm-platforma'), 'client_id', select('client_id', array_column($clients, 'name', 'id'), $val('client_id'), $k ? ['disabled' => true] : $ro, __('Izaberite klijenta', 'crm-platforma')), $errors, '', true); ?>
      <?php echo field(__('Vrsta usluge', 'crm-platforma'), 'service_id', select('service_id', options_of($lookups['services'], $val('service_id')), $val('service_id'), $ro, __('Izaberite uslugu', 'crm-platforma')), $errors, '', true); ?>
      <?php echo field(__('Naziv projekta', 'crm-platforma'), 'title', input('title', $val('title'), $ro, $errors), $errors, '', true, 'sm:col-span-2'); ?>
      <?php echo field(__('Kratak opis', 'crm-platforma'), 'description', textarea('description', $val('description'), ['rows' => 2] + $ro), $errors, '', false, 'sm:col-span-2'); ?>
      <?php echo field(__('Datum početka', 'crm-platforma'), 'start_date', input('start_date', $val('start_date'), ['type' => 'date'] + $ro, $errors), $errors); ?>
      <?php echo field(__('Planirani datum završetka', 'crm-platforma'), 'planned_end_date', input('planned_end_date', $val('planned_end_date'), ['type' => 'date'] + $ro, $errors), $errors); ?>
      <?php echo field(__('Status projekta', 'crm-platforma'), 'status', select('status', collaboration_status_labels(), $val('status'), $ro), $errors, '', true); ?>
      <?php echo field(__('Odgovorna osoba', 'crm-platforma'), 'responsible_user_id', select('responsible_user_id', options_of($lookups['members'], $val('responsible_user_id')), $val('responsible_user_id'), $ctx->sees_all() ? $ro : ['disabled' => true], __('Nije dodeljeno', 'crm-platforma')), $errors, $ctx->sees_all() ? '' : __('Projekat koji unesete vodite vi; odgovornu osobu menja supervizor.', 'crm-platforma')); ?>
      <?php echo field(__('Ugovorena vrednost', 'crm-platforma'), 'contract_value', input('contract_value', $val('contract_value'), ['inputmode' => 'decimal'] + $ro, $errors), $errors, __('Iznos sa najviše dve decimale, npr. 125000,50', 'crm-platforma')); ?>
      <?php echo field(__('Valuta', 'crm-platforma'), 'currency', select('currency', array_combine($currencies, $currencies), $val('currency'), $ro), $errors); ?>
      <?php echo field(__('Napomena', 'crm-platforma'), 'note', textarea('note', $val('note'), $ro), $errors, '', false, 'sm:col-span-2'); ?>
    </div>
  </section>
  <div class="flex flex-wrap gap-2">
    <?php if (!$readonly) : ?><button type="submit" class="<?php echo btn('primary'); ?>"><?php echo e(__('Sačuvaj', 'crm-platforma')); ?></button><?php endif; ?>
    <a class="<?php echo btn('secondary'); ?>" href="<?php echo esc_url($val('client_id') ? url('klijenti/' . (int) $val('client_id'), ['tab' => 'projekti']) : url('projekti')); ?>"><?php echo e($readonly ? __('Nazad', 'crm-platforma') : __('Otkaži', 'crm-platforma')); ?></a>
  </div>
</form>
<?php if ($k) : ?>
  <section class="<?php echo CARD; ?> mt-5">
    <?php echo card_header(__('Zadaci na projektu', 'crm-platforma'), '', '<a class="' . btn('secondary') . '" href="' . esc_url(url('zadaci/novi', ['projekat' => (int) $k['id'], 'klijent' => (int) $k['client_id']])) . '">+ ' . e(__('Novi zadatak', 'crm-platforma')) . '</a>');
    echo $tasks ? view('partials/task-table', ['ctx' => $ctx, 'rows' => $tasks, 'show_client' => false]) : empty_state(__('Nema zadataka na ovom projektu', 'crm-platforma')); ?>
  </section>
<?php endif;
