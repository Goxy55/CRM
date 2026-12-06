<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/** @var Ctx $ctx @var array $f @var array $result @var string $error @var array $lookups */
$filtered = (bool) array_filter(array_intersect_key($f, array_flip(CLIENT_FILTERS)));
echo page_header(__('Klijenti', 'crm-platforma'), sprintf($filtered ? __('%d pronađeno', 'crm-platforma') : __('%d ukupno', 'crm-platforma'), $result['total']),
    $ctx->can('create') ? '<a class="' . btn('secondary') . '" href="' . esc_url(url('klijenti/uvoz')) . '">' . e(__('Uvoz iz Excela', 'crm-platforma')) . '</a>'
        . '<a class="' . btn('primary') . '" href="' . esc_url(url('klijenti/novi')) . '">+ ' . e(__('Novi klijent', 'crm-platforma')) . '</a>' : '');
$members = array_column($lookups['members'], 'name', 'id');
?>
<section class="<?php echo CARD; ?> mb-4 p-4">
  <form method="get" action="<?php echo esc_url(url('klijenti')); ?>" role="search" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
    <?php echo view('partials/get-route', ['route' => 'klijenti']); ?>
    <?php echo field(__('Pretraga', 'crm-platforma'), 'q', input('q', $f['q'], ['type' => 'search', 'placeholder' => __('Ime, naziv, MB, PIB, BPG, telefon, email…', 'crm-platforma')]), [], '', false, 'sm:col-span-2'); ?>
    <?php echo field(__('Tip klijenta', 'crm-platforma'), 'type', select('type', client_type_labels(), $f['type'], [], __('Svi tipovi', 'crm-platforma'))); ?>
    <?php echo field(__('Status', 'crm-platforma'), 'status', select('status', client_status_labels(), $f['status'], [], __('Svi osim arhiviranih', 'crm-platforma'))); ?>
    <?php echo field(__('Delatnost', 'crm-platforma'), 'activity_id', select('activity_id', array_column($lookups['activities'], 'name', 'id'), $f['activity_id'], [], __('Sve delatnosti', 'crm-platforma'))); ?>
    <?php echo field(__('Vrsta proizvodnje', 'crm-platforma'), 'production_id', select('production_id', array_column($lookups['productions'], 'name', 'id'), $f['production_id'], [], __('Sve vrste', 'crm-platforma'))); ?>
    <?php echo field(__('Opština', 'crm-platforma'), 'municipality', input('municipality', $f['municipality'])); ?>
    <?php echo field(__('Odgovorna osoba', 'crm-platforma'), 'responsible_user_id', select('responsible_user_id', $members, $f['responsible_user_id'], [], __('Svi', 'crm-platforma'))); ?>
    <?php if ($ctx->can('sensitive') && jmbg_enabled()) {
        echo field(__('JMBG (tačna vrednost)', 'crm-platforma'), 'jmbg', input('jmbg', '', ['inputmode' => 'numeric', 'autocomplete' => 'off']), [], __('Pretraga se evidentira.', 'crm-platforma'));
    } ?>
    <div class="flex items-end gap-2 sm:col-span-2 lg:col-span-4">
      <button type="submit" class="<?php echo btn('primary'); ?>"><?php echo e(__('Pretraži', 'crm-platforma')); ?></button>
      <?php if ($filtered) : ?><a class="<?php echo btn('ghost'); ?>" href="<?php echo esc_url(url('klijenti')); ?>"><?php echo e(__('Poništi filtere', 'crm-platforma')); ?></a><?php endif; ?>
    </div>
  </form>
</section>
<?php if ($error) : ?><div class="mb-4"><?php echo alert('error', '', e($error)); ?></div><?php endif; ?>
<section class="<?php echo CARD; ?>">
  <?php if ($result['rows']) {
      echo data_table(__('Klijenti', 'crm-platforma'), [
          ['display_name', __('Klijent', 'crm-platforma'), 'link:klijenti/{id}'], ['type', __('Tip', 'crm-platforma'), 'client_type'],
          ['activity_name', __('Delatnost', 'crm-platforma'), 'text'], ['municipality', __('Opština', 'crm-platforma'), 'text'],
          ['phone', __('Telefon', 'crm-platforma'), 'text'], ['status', __('Status', 'crm-platforma'), 'client_status'],
          ['responsible_name', __('Odgovorna osoba', 'crm-platforma'), 'text'], ['updated_at', __('Poslednja izmena', 'crm-platforma'), 'datetime'],
      ], $result['rows']);
      $query = array_filter(array_diff_key($f, ['jmbg' => 1, 'page' => 1]));
      echo pagination($result['page'], $result['per_page'], $result['total'], static fn($p) => url('klijenti', $query + ['page' => $p]));
  } else {
      echo empty_state($filtered ? __('Nema klijenata koji odgovaraju pretrazi', 'crm-platforma') : __('Još nema klijenata', 'crm-platforma'),
          $filtered ? __('Promenite ili poništite filtere.', 'crm-platforma') : __('Dodajte prvog klijenta ili uvezite postojeću evidenciju iz Excela.', 'crm-platforma'),
          !$filtered && $ctx->can('create') ? '<a class="' . btn('primary') . '" href="' . esc_url(url('klijenti/novi')) . '">' . e(__('Novi klijent', 'crm-platforma')) . '</a>' : '');
  } ?>
</section>
