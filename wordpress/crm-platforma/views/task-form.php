<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/** @var Ctx $ctx @var ?array $task @var array $v @var array $errors @var string $error @var bool $editable @var array $clients @var array $projects @var array $lookups */
$val = static fn(string $key) => $v[$key] ?? '';
$ro = $editable ? [] : ['disabled' => true];
if ($task) {
    $status = '<form method="post">' . form_fields('status') . '<label for="quick-status" class="sr-only">' . e(__('Promena statusa', 'crm-platforma')) . '</label>'
        . select('status', task_status_labels(), $task['status'], ['id' => 'quick-status', 'class' => '!w-auto min-w-36', 'data-autosubmit' => true])
        . '<noscript><button class="' . btn('small') . ' mt-1">' . e(__('Promeni', 'crm-platforma')) . '</button></noscript></form>';
    echo page_header($task['title'], sprintf(__('Dodelio/la %1$s · %2$s', 'crm-platforma'), $task['creator_name'], format_datetime($task['created_at']))
        . ($task['completed_at'] ? ' · ' . sprintf(__('završen %s', 'crm-platforma'), format_datetime($task['completed_at'])) : ''), $status);
} else {
    echo page_header(__('Novi zadatak', 'crm-platforma'), $ctx->sees_all() ? __('Zadatak možete dodeliti bilo kom zaposlenom; dobiće obaveštenje emailom.', 'crm-platforma') : __('Zadatak se dodeljuje vama.', 'crm-platforma'));
}
if ($task && !$editable) {
    echo '<div class="mb-4">' . alert('info', '', e(__('Zadatak menja onaj ko ga je dodelio; vi menjate njegov status.', 'crm-platforma'))) . '</div>';
}
$project_options = [];
foreach ($projects as $p) {
    $project_options[$p['id']] = $p['title'] . ' — ' . $p['client_name'];
}
?>
<form method="post" class="space-y-5" novalidate>
  <?php echo form_fields('save'); ?>
  <?php if ($error) : echo alert('error', '', e($error)); endif; ?>
  <section class="<?php echo CARD; ?>">
    <div class="grid grid-cols-1 gap-4 p-4 sm:grid-cols-2 sm:p-5">
      <?php echo field(__('Zadatak', 'crm-platforma'), 'title', input('title', $val('title'), $ro + ['required' => true], $errors), $errors, '', true, 'sm:col-span-2'); ?>
      <?php echo field(__('Opis', 'crm-platforma'), 'description', textarea('description', $val('description'), ['rows' => 3] + $ro), $errors, '', false, 'sm:col-span-2'); ?>
      <?php if ($ctx->sees_all()) :
          echo field(__('Izvršilac', 'crm-platforma'), 'assignee_id', select('assignee_id', options_of($lookups['members'], $val('assignee_id')), $val('assignee_id'), $ro, __('Izaberite', 'crm-platforma')), $errors, '', true);
      else : ?>
        <div><p class="mb-1 text-sm font-medium text-slate-700"><?php echo e(__('Izvršilac', 'crm-platforma')); ?></p><p class="text-sm text-slate-600"><?php echo e($task ? $task['assignee_name'] : $ctx->name); ?></p></div>
      <?php endif; ?>
      <?php echo field(__('Rok', 'crm-platforma'), 'due_date', input('due_date', $val('due_date'), ['type' => 'date'] + $ro, $errors), $errors); ?>
      <?php echo field(__('Klijent', 'crm-platforma'), 'client_id', select('client_id', array_column($clients, 'name', 'id') + ($task && $task['client_id'] ? [$task['client_id'] => $task['client_name']] : []), $val('client_id'), $ro, '—'), $errors); ?>
      <?php echo field(__('Projekat', 'crm-platforma'), 'collaboration_id', select('collaboration_id', $project_options + ($task && $task['collaboration_id'] ? [$task['collaboration_id'] => $task['collaboration_title']] : []), $val('collaboration_id'), $ro, '—'), $errors, __('Ako izaberete projekat, klijent se postavlja prema projektu.', 'crm-platforma')); ?>
      <?php echo field(__('Prioritet', 'crm-platforma'), 'priority', select('priority', task_priority_labels(), $val('priority') ?: 'normal', $ro), $errors); ?>
      <?php if ($task) : echo field(__('Status', 'crm-platforma'), 'status', select('status', task_status_labels(), $val('status'), $ro), $errors); endif; ?>
    </div>
  </section>
  <div class="flex flex-wrap gap-2">
    <?php if ($editable) : ?><button type="submit" class="<?php echo btn('primary'); ?>"><?php echo e(__('Sačuvaj', 'crm-platforma')); ?></button><?php endif; ?>
    <a class="<?php echo btn('secondary'); ?>" href="<?php echo esc_url(url('zadaci')); ?>"><?php echo e($editable ? __('Otkaži', 'crm-platforma') : __('Nazad', 'crm-platforma')); ?></a>
  </div>
</form>
