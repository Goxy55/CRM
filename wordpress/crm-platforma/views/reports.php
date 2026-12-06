<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/** @var Ctx $ctx @var string $key @var array $q @var ?array $report @var string $error @var array $lookups */
echo page_header(__('Izveštaji', 'crm-platforma'), $ctx->sees_all() ? __('Pregledi iz evidencije klijenata i projekata.', 'crm-platforma') : __('Pregledi za vaše klijente i projekte.', 'crm-platforma'));
$keep = array_filter($q);
?>
<nav aria-label="<?php echo a(__('Vrsta izveštaja', 'crm-platforma')); ?>" class="mb-4 flex flex-wrap gap-1.5">
  <?php foreach (report_titles() as $k => $title) : ?>
    <a href="<?php echo esc_url(url('izvestaji', ['report' => $k] + $keep)); ?>"<?php echo $k === $key ? ' aria-current="page"' : ''; ?>
      class="rounded-full border px-3 py-1.5 text-sm <?php echo $k === $key ? 'border-brand-600 bg-brand-600 text-white' : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'; ?>"><?php echo e($title); ?></a>
  <?php endforeach; ?>
</nav>
<section class="<?php echo CARD; ?> mb-4 p-4">
  <form method="get" action="<?php echo esc_url(url('izvestaji')); ?>" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
    <?php echo view('partials/get-route', ['route' => 'izvestaji']); ?>
    <input type="hidden" name="report" value="<?php echo a($key); ?>">
    <?php echo field(__('Period od', 'crm-platforma'), 'from', input('from', $q['from'], ['type' => 'date'])); ?>
    <?php echo field(__('Period do', 'crm-platforma'), 'to', input('to', $q['to'], ['type' => 'date'])); ?>
    <?php echo field(__('Status klijenta', 'crm-platforma'), 'status', select('status', client_status_labels(), $q['status'], $key === 'active_clients' ? ['disabled' => true] : [], __('Svi osim arhiviranih', 'crm-platforma'))); ?>
    <?php echo field(__('Delatnost', 'crm-platforma'), 'activity_id', select('activity_id', array_column($lookups['activities'], 'name', 'id'), $q['activity_id'], [], __('Sve delatnosti', 'crm-platforma'))); ?>
    <?php if ($ctx->sees_all()) : echo field(__('Odgovorna osoba', 'crm-platforma'), 'responsible_user_id', select('responsible_user_id', array_column($lookups['members'], 'name', 'id'), $q['responsible_user_id'], [], __('Svi', 'crm-platforma'))); endif; ?>
    <div class="flex gap-2 sm:col-span-2 lg:col-span-5">
      <button type="submit" class="<?php echo btn('primary'); ?>"><?php echo e(__('Primeni', 'crm-platforma')); ?></button>
      <a class="<?php echo btn('ghost'); ?>" href="<?php echo esc_url(url('izvestaji', ['report' => $key])); ?>"><?php echo e(__('Poništi filtere', 'crm-platforma')); ?></a>
    </div>
    <p class="text-xs text-slate-500 sm:col-span-2 lg:col-span-5"><?php echo e($key === 'revenue' ? __('Period se odnosi na datum početka projekta.', 'crm-platforma') : __('Period se odnosi na datum prvog kontakta, a ako on nije unet, na datum unosa klijenta.', 'crm-platforma')); ?></p>
  </form>
</section>
<?php if ($error) : echo alert('error', '', e($error)); endif;
if (!$report) {
    return;
}
$export = static fn(string $format) => url('izvestaji/izvoz', ['report' => $key, 'format' => $format, '_wpnonce' => wp_create_nonce('crm_export')] + $keep);
$actions = $ctx->can('export')
    ? '<div class="flex gap-2"><a class="' . btn('secondary') . '" href="' . esc_url($export('xlsx')) . '">' . e(__('Excel', 'crm-platforma')) . '</a><a class="' . btn('secondary') . '" href="' . esc_url($export('pdf')) . '">' . e(__('PDF', 'crm-platforma')) . '</a></div>'
    : '<span class="text-xs text-slate-500">' . e(__('Izvoz zahteva dozvolu mastera.', 'crm-platforma')) . '</span>';
?>
<section class="<?php echo CARD; ?>">
  <?php echo card_header($report['title'], describe_filters($report['filters']), $actions);
  if (!$report['rows']) {
      echo empty_state(__('Nema podataka za izabrane filtere', 'crm-platforma'), __('Promenite period ili filtere.', 'crm-platforma'));
      echo '</section>';
      return;
  }
  if ($report['chart'] && count($report['rows']) <= 25) :
      $max = max(array_column($report['rows'], 'clients')) ?: 1; ?>
    <figure class="border-b border-slate-200 px-4 py-4 sm:px-5" role="img" aria-label="<?php echo a(sprintf(__('Grafikon: %s', 'crm-platforma'), $report['title'])); ?>">
      <div class="space-y-1.5">
        <?php foreach ($report['rows'] as $r) : ?>
          <div class="grid grid-cols-[minmax(0,10rem)_1fr_auto] items-center gap-3 text-xs sm:text-sm">
            <span class="truncate text-right text-slate-700"><?php echo e($r['label']); ?></span>
            <span class="h-5 rounded-r bg-slate-100"><span class="block h-5 rounded-r bg-brand-600" style="width: <?php echo round($r['clients'] / $max * 100, 1); ?>%"></span></span>
            <span class="w-8 text-right tabular-nums text-slate-700"><?php echo (int) $r['clients']; ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </figure>
  <?php endif; ?>
  <div class="overflow-x-auto"><table class="w-full min-w-max border-collapse text-left text-sm">
    <thead><tr><?php foreach ($report['columns'] as $c) : ?><th class="<?php echo TH . (!empty($c['numeric']) ? ' text-right' : ''); ?>"><?php echo e($c['label']); ?></th><?php endforeach; ?></tr></thead>
    <tbody><?php foreach ($report['rows'] as $r) : ?><tr><?php foreach ($report['columns'] as $c) : ?>
      <td class="<?php echo TD . (!empty($c['numeric']) ? ' text-right tabular-nums' : ''); ?>"><?php echo e(($r[$c['key']] ?? '') === '' || ($r[$c['key']] ?? null) === null ? '—' : $r[$c['key']]); ?></td>
    <?php endforeach; ?></tr><?php endforeach; ?></tbody>
    <?php if ($report['total']) : ?><tfoot><tr class="bg-slate-50 font-semibold"><?php foreach ($report['columns'] as $c) : ?>
      <td class="<?php echo TD . (!empty($c['numeric']) ? ' text-right tabular-nums' : ''); ?>"><?php echo e($report['total'][$c['key']] ?? ''); ?></td>
    <?php endforeach; ?></tr></tfoot><?php endif; ?>
  </table></div>
  <?php if ($report['note']) : ?><p class="px-4 py-3 text-xs text-slate-500 sm:px-5"><?php echo e($report['note']); ?></p><?php endif; ?>
</section>
