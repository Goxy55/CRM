<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/** Portal klijenta: pregled. @var Ctx $ctx @var array $client @var array $projects @var array $requests @var array $counts */
echo page_header(sprintf(__('Dobro došli, %s', 'crm-platforma'), $ctx->name), $client['display_name']
    . ($client['responsible_name'] ? ' · ' . sprintf(__('vaš kontakt u firmi: %s', 'crm-platforma'), $client['responsible_name']) : ''));
?>
<div class="space-y-4">
  <?php if ($counts['unread']) : ?>
    <?php echo alert('info', sprintf(_n('Imate %d novu poruku', 'Imate %d novih poruka', $counts['unread'], 'crm-platforma'), $counts['unread']),
        '<a class="mt-2 ' . btn('secondary') . '" href="' . esc_url(url('poruke')) . '">' . e(__('Otvori poruke', 'crm-platforma')) . '</a>'); ?>
  <?php endif; ?>
  <section class="<?php echo CARD; ?>" data-portal-requests>
    <?php echo card_header(__('Potrebno je dostaviti', 'crm-platforma'), __('Dokumentacija koju firma traži od vas.', 'crm-platforma'),
        '<a class="' . btn('secondary') . '" href="' . esc_url(url('zahtevi')) . '">' . e(__('Sva dokumentacija', 'crm-platforma')) . '</a>'); ?>
    <?php if ($requests) : ?>
      <ul class="divide-y divide-slate-200">
        <?php foreach ($requests as $r) : ?>
          <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
            <div><p class="font-medium"><?php echo e($r['title']); ?> <?php echo request_status_badge($r['status']); ?></p>
              <?php if ($r['due_date']) : ?><p class="text-xs text-slate-500"><?php echo e(sprintf(__('rok %s', 'crm-platforma'), format_date($r['due_date']))); ?></p><?php endif; ?>
              <?php if ($r['status'] === 'rejected' && $r['review_note']) : ?><p class="text-sm text-red-800"><?php echo e($r['review_note']); ?></p><?php endif; ?></div>
            <a class="<?php echo btn('primary'); ?>" href="<?php echo esc_url(url('zahtevi') . '#zahtev-' . (int) $r['id']); ?>"><?php echo e(__('Dostavi', 'crm-platforma')); ?></a>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php else : echo empty_state(__('Trenutno ništa ne treba da dostavite', 'crm-platforma')); endif; ?>
  </section>
  <section class="<?php echo CARD; ?>" data-portal-projects>
    <?php echo card_header(__('Vaši projekti', 'crm-platforma'), __('Status poslova koje firma radi za vas.', 'crm-platforma'));
    echo $projects ? data_table(__('Vaši projekti', 'crm-platforma'), [
        ['title', __('Projekat', 'crm-platforma'), 'text'], ['service_name', __('Usluga', 'crm-platforma'), 'text'],
        ['status', __('Status', 'crm-platforma'), 'collab_status'], ['start_date', __('Početak', 'crm-platforma'), 'date'],
        ['planned_end_date', __('Planirani završetak', 'crm-platforma'), 'date'], ['updated_at', __('Poslednja promena', 'crm-platforma'), 'datetime'],
    ], $projects) : empty_state(__('Još nema projekata', 'crm-platforma')); ?>
  </section>
</div>
