<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/** Tabela zadataka sa brzom promenom statusa. @var Ctx $ctx @var array $rows @var bool $show_client */
$show_client ??= true;
?>
<div class="overflow-x-auto"><table class="crm-sortable w-full min-w-max border-collapse text-left text-sm" data-tasks>
  <caption class="sr-only"><?php echo e(__('Zadaci', 'crm-platforma')); ?></caption>
  <thead><tr>
    <?php foreach (array_filter([__('Zadatak', 'crm-platforma'), $show_client ? __('Klijent / projekat', 'crm-platforma') : null, __('Izvršilac', 'crm-platforma'),
        __('Rok', 'crm-platforma'), __('Prioritet', 'crm-platforma'), __('Status', 'crm-platforma')]) as $i => $h) : ?>
      <th scope="col" aria-sort="none" class="<?php echo TH; ?>"><button type="button" data-sort-col="<?php echo $i; ?>" class="inline-flex cursor-pointer items-center gap-1 uppercase hover:text-slate-900"><?php echo e($h); ?><span aria-hidden="true" class="text-slate-400">↕</span></button></th>
    <?php endforeach; ?>
  </tr></thead>
  <tbody>
    <?php foreach ($rows as $t) : ?>
      <tr class="hover:bg-slate-50" data-task="<?php echo a($t['title']); ?>">
        <td class="<?php echo TD; ?> max-w-sm whitespace-normal"><a class="font-medium text-brand-700 hover:underline" href="<?php echo esc_url(url('zadaci/' . (int) $t['id'])); ?>"><?php echo e($t['title']); ?></a></td>
        <?php if ($show_client) : ?>
          <td class="<?php echo TD; ?> max-w-xs whitespace-normal" data-sort="<?php echo a($t['client_name']); ?>">
            <?php echo $t['client_id'] ? '<a class="hover:underline" href="' . esc_url(url('klijenti/' . (int) $t['client_id'])) . '">' . e($t['client_name']) . '</a>' : '—'; ?>
            <?php if ($t['collaboration_title']) : ?><div class="text-xs text-slate-500"><?php echo e($t['collaboration_title']); ?></div><?php endif; ?>
          </td>
        <?php endif; ?>
        <td class="<?php echo TD; ?>"><?php echo e($t['assignee_name']); ?></td>
        <td class="<?php echo TD; ?> whitespace-nowrap" data-sort="<?php echo a($t['due_date'] ?? ''); ?>"><?php echo e(format_date($t['due_date'])); ?><?php echo $t['overdue'] ? ' ' . badge(__('kasni', 'crm-platforma'), 'red') : ''; ?></td>
        <td class="<?php echo TD; ?>" data-sort="<?php echo a(['high' => 1, 'normal' => 2, 'low' => 3][$t['priority']] ?? 2); ?>"><?php echo $t['priority'] === 'high' ? badge(task_priority_labels()['high'], 'red') : e(task_priority_labels()[$t['priority']]); ?></td>
        <td class="<?php echo TD; ?>" data-sort="<?php echo a($t['status']); ?>">
          <form method="post" action="<?php echo esc_url(url('zadaci')); ?>">
            <?php echo form_fields('task_status'); ?><input type="hidden" name="id" value="<?php echo (int) $t['id']; ?>">
            <label class="sr-only" for="task-status-<?php echo (int) $t['id']; ?>"><?php echo e(sprintf(__('Status zadatka %s', 'crm-platforma'), $t['title'])); ?></label>
            <?php echo select('status', task_status_labels(), $t['status'], ['id' => 'task-status-' . (int) $t['id'], 'class' => '!w-auto !min-h-8 py-1 text-xs', 'data-autosubmit' => true]); ?>
            <noscript><button class="<?php echo btn('small'); ?> mt-1"><?php echo e(__('Promeni', 'crm-platforma')); ?></button></noscript>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table></div>
