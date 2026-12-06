<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/** @var Ctx $ctx @var array $f @var array $rows @var array $lookups */
$filtered = (bool) array_filter($f);
echo page_header(__('Projekti', 'crm-platforma'), sprintf($filtered ? __('%d pronađeno', 'crm-platforma') : __('%d ukupno', 'crm-platforma'), count($rows)),
    $ctx->can('create') ? '<a class="' . btn('primary') . '" href="' . esc_url(url('projekti/novi')) . '">+ ' . e(__('Novi projekat', 'crm-platforma')) . '</a>' : '');
?>
<section class="<?php echo CARD; ?> mb-4 p-4">
  <form method="get" action="<?php echo esc_url(url('projekti')); ?>" role="search" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
    <?php echo view('partials/get-route', ['route' => 'projekti']); ?>
    <?php echo field(__('Pretraga', 'crm-platforma'), 'q', input('q', $f['q'], ['type' => 'search', 'placeholder' => __('Naziv projekta ili klijent', 'crm-platforma')])); ?>
    <?php echo field(__('Status', 'crm-platforma'), 'status', select('status', collaboration_status_labels(), $f['status'], [], __('Svi statusi', 'crm-platforma'))); ?>
    <?php echo field(__('Usluga', 'crm-platforma'), 'service_id', select('service_id', array_column($lookups['services'], 'name', 'id'), $f['service_id'], [], __('Sve usluge', 'crm-platforma'))); ?>
    <?php if ($ctx->sees_all()) : echo field(__('Odgovorna osoba', 'crm-platforma'), 'responsible_user_id', select('responsible_user_id', array_column($lookups['members'], 'name', 'id'), $f['responsible_user_id'], [], __('Svi', 'crm-platforma'))); endif; ?>
    <div class="flex gap-2 sm:col-span-2 lg:col-span-4">
      <button type="submit" class="<?php echo btn('primary'); ?>"><?php echo e(__('Filtriraj', 'crm-platforma')); ?></button>
      <?php if ($filtered) : ?><a class="<?php echo btn('ghost'); ?>" href="<?php echo esc_url(url('projekti')); ?>"><?php echo e(__('Poništi filtere', 'crm-platforma')); ?></a><?php endif; ?>
    </div>
  </form>
</section>
<section class="<?php echo CARD; ?>">
  <?php echo $rows ? data_table(__('Projekti', 'crm-platforma'), [
      ['title', __('Projekat', 'crm-platforma'), 'link:projekti/{id}'], ['client_name', __('Klijent', 'crm-platforma'), 'link:klijenti/{client_id}'],
      ['service_name', __('Usluga', 'crm-platforma'), 'text'], ['status', __('Status', 'crm-platforma'), 'collab_status'],
      ['start_date', __('Početak', 'crm-platforma'), 'date'], ['planned_end_date', __('Planirani završetak', 'crm-platforma'), 'date'],
      ['contract_value', __('Ugovorena vrednost', 'crm-platforma'), 'money'], ['responsible_name', __('Odgovorna osoba', 'crm-platforma'), 'text'],
  ], $rows) : empty_state($filtered ? __('Nema projekata koji odgovaraju filterima', 'crm-platforma') : __('Još nema projekata', 'crm-platforma'),
      $filtered ? '' : __('Projekat povezuje klijenta sa uslugom iz kataloga.', 'crm-platforma')); ?>
</section>
