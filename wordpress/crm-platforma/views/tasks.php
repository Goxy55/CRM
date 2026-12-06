<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/** @var Ctx $ctx @var array $f @var array $rows @var array $lookups */
$filtered = $f['status'] !== '' || $f['assignee_id'] !== '' || $f['q'] !== '';
echo page_header(__('Zadaci', 'crm-platforma'), $ctx->sees_all() ? __('Zadaci celog tima.', 'crm-platforma') : __('Zadaci koji su vam dodeljeni i koje ste sami napravili.', 'crm-platforma'),
    '<a class="' . btn('primary') . '" href="' . esc_url(url('zadaci/novi')) . '">+ ' . e(__('Novi zadatak', 'crm-platforma')) . '</a>');
?>
<section class="<?php echo CARD; ?> mb-4 p-4">
  <form method="get" action="<?php echo esc_url(url('zadaci')); ?>" role="search" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
    <?php echo view('partials/get-route', ['route' => 'zadaci']); ?>
    <?php echo field(__('Pretraga', 'crm-platforma'), 'q', input('q', $f['q'], ['type' => 'search', 'placeholder' => __('Naziv zadatka ili klijent', 'crm-platforma')])); ?>
    <?php echo field(__('Status', 'crm-platforma'), 'status', select('status', ['' => __('Otvoreni i u toku', 'crm-platforma'), 'all' => __('Svi', 'crm-platforma')] + task_status_labels(), $f['status'])); ?>
    <?php if ($ctx->sees_all()) : echo field(__('Izvršilac', 'crm-platforma'), 'assignee_id', select('assignee_id', array_column($lookups['members'], 'name', 'id'), $f['assignee_id'], [], __('Svi', 'crm-platforma'))); endif; ?>
    <div class="flex items-end gap-2">
      <button type="submit" class="<?php echo btn('primary'); ?>"><?php echo e(__('Filtriraj', 'crm-platforma')); ?></button>
      <?php if ($filtered) : ?><a class="<?php echo btn('ghost'); ?>" href="<?php echo esc_url(url('zadaci')); ?>"><?php echo e(__('Poništi', 'crm-platforma')); ?></a><?php endif; ?>
    </div>
  </form>
</section>
<section class="<?php echo CARD; ?>">
  <?php echo $rows ? view('partials/task-table', ['ctx' => $ctx, 'rows' => $rows])
      : empty_state($filtered ? __('Nema zadataka za izabrane filtere', 'crm-platforma') : __('Nema otvorenih zadataka', 'crm-platforma')); ?>
</section>
