<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/** @var Ctx $ctx @var int $step @var string $error @var array $fields @var ?string $import_id @var ?array $parsed @var ?array $mapping @var ?array $analysis @var ?array $report */
$import_id = $import_id ?? '';
$mapping = $mapping ?? [];
echo page_header(__('Uvoz klijenata', 'crm-platforma'), __('Uvezite postojeću evidenciju iz Excela ili CSV datoteke.', 'crm-platforma'));
$steps = [__('Datoteka', 'crm-platforma'), __('Mapiranje kolona', 'crm-platforma'), __('Pregled', 'crm-platforma'), __('Izveštaj', 'crm-platforma')];
$status = ['ok' => ['green', __('Spreman', 'crm-platforma')], 'warning' => ['amber', __('Moguć duplikat', 'crm-platforma')], 'error' => ['red', __('Odbijen', 'crm-platforma')]];
$result_table = static function (array $rows) use ($status): string {
    $html = '<div class="overflow-x-auto"><table class="w-full min-w-max border-collapse text-left text-sm"><thead><tr><th class="' . TH . '">' . e(__('Red', 'crm-platforma'))
        . '</th><th class="' . TH . '">' . e(__('Klijent', 'crm-platforma')) . '</th><th class="' . TH . '">' . e(__('Ishod', 'crm-platforma')) . '</th><th class="' . TH . '">' . e(__('Objašnjenje', 'crm-platforma')) . '</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $html .= '<tr><td class="' . TD . ' tabular-nums">' . (int) $r['line'] . '</td><td class="' . TD . '">' . e($r['name']) . '</td><td class="' . TD . '">'
            . badge($status[$r['status']][1], $status[$r['status']][0]) . '</td><td class="' . TD . ' max-w-xl whitespace-normal">' . e(implode(' ', $r['messages']) ?: '—') . '</td></tr>';
    }
    return $html . '</tbody></table></div>';
};
$mapping_fields = static function () use ($import_id, $mapping): string {
    $html = '<input type="hidden" name="import_id" value="' . a($import_id) . '">';
    foreach ((array) $mapping as $f => $i) {
        $html .= '<input type="hidden" name="map[' . a($f) . ']" value="' . a($i) . '">';
    }
    return $html;
};
?>
<ol class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="<?php echo a(__('Koraci uvoza', 'crm-platforma')); ?>">
  <?php foreach ($steps as $i => $label) : ?>
    <li<?php echo $step === $i + 1 ? ' aria-current="step"' : ''; ?> class="rounded-full px-3 py-1 <?php echo $step === $i + 1 ? 'bg-brand-600 text-white' : ($step > $i + 1 ? 'bg-brand-100 text-brand-800' : 'bg-slate-200 text-slate-600'); ?>"><?php echo ($i + 1) . '. ' . e($label); ?></li>
  <?php endforeach; ?>
</ol>
<?php if ($error) : ?><div class="mb-4"><?php echo alert('error', '', e($error)); ?></div><?php endif; ?>

<?php if ($step === 1) : ?>
  <section class="<?php echo CARD; ?>">
    <?php echo card_header(__('Izaberite datoteku', 'crm-platforma'), __('Excel (.xlsx) ili CSV, do 5 MB i 2000 redova. Prvi red mora sadržati nazive kolona.', 'crm-platforma')); ?>
    <form method="post" enctype="multipart/form-data" class="space-y-3 p-4">
      <?php echo form_fields('upload'); ?>
      <?php echo field(__('Datoteka', 'crm-platforma'), 'file', '<input id="file" name="file" type="file" accept=".xlsx,.csv" required class="' . CONTROL . ' py-1.5">'); ?>
      <p class="text-xs text-slate-500"><?php echo e(__('Datoteka se ne čuva na serveru; pročitani redovi čekaju potvrdu najviše sat vremena. JMBG se ne uvozi.', 'crm-platforma')); ?></p>
      <button type="submit" class="<?php echo btn('primary'); ?>"><?php echo e(__('Nastavi', 'crm-platforma')); ?></button>
    </form>
  </section>

<?php elseif ($step === 2) : ?>
  <section class="<?php echo CARD; ?>">
    <?php echo card_header(__('Povežite kolone sa poljima', 'crm-platforma'), sprintf(__('Pronađeno %d redova i %d kolona. Proverite predloženo mapiranje.', 'crm-platforma'), count($parsed['rows']), count($parsed['columns']))); ?>
    <form method="post">
      <?php echo form_fields('preview'); ?>
      <input type="hidden" name="import_id" value="<?php echo a($import_id); ?>">
      <div class="grid grid-cols-1 gap-3 p-4 sm:grid-cols-2 lg:grid-cols-3">
        <?php foreach ($fields as $key => $def) {
            $chosen = $mapping[$key] ?? '';
            $sample = $chosen !== '' ? ($parsed['rows'][0][(int) $chosen] ?? '') : null;
            echo field($def['label'], "map-$key", select("map[$key]", $parsed['columns'], (string) $chosen, ['id' => "map-$key"], __('Ne uvozi', 'crm-platforma')), [],
                $sample !== null ? sprintf(__('Primer: %s', 'crm-platforma'), $sample !== '' ? $sample : __('(prazno)', 'crm-platforma')) : '');
        } ?>
      </div>
      <div class="flex gap-2 border-t border-slate-200 p-4">
        <button type="submit" class="<?php echo btn('primary'); ?>"><?php echo e(__('Proveri podatke', 'crm-platforma')); ?></button>
        <a class="<?php echo btn('secondary'); ?>" href="<?php echo esc_url(url('klijenti/uvoz')); ?>"><?php echo e(__('Druga datoteka', 'crm-platforma')); ?></a>
      </div>
    </form>
  </section>

<?php elseif ($step === 3) :
    $will = $analysis['ok']; ?>
  <section class="<?php echo CARD; ?>">
    <?php echo card_header(__('Pregled pre uvoza', 'crm-platforma'), __('Ništa još nije upisano.', 'crm-platforma')); ?>
    <div class="grid grid-cols-3 gap-3 p-4 text-center">
      <?php foreach ([[__('Spremno', 'crm-platforma'), $analysis['ok'], 'text-emerald-700'], [__('Mogući duplikati', 'crm-platforma'), $analysis['warnings'], 'text-amber-700'], [__('Odbijeno', 'crm-platforma'), $analysis['errors'], 'text-red-700']] as [$label, $n, $color]) : ?>
        <div class="rounded-md border border-slate-200 px-2 py-3"><p class="text-2xl font-semibold tabular-nums <?php echo $color; ?>"><?php echo (int) $n; ?></p><p class="text-xs text-slate-600"><?php echo e($label); ?></p></div>
      <?php endforeach; ?>
    </div>
    <?php echo $result_table($analysis['rows']); ?>
    <form method="post" class="space-y-3 border-t border-slate-200 p-4" data-confirm="<?php echo a(__('Uvesti klijente u CRM?', 'crm-platforma')); ?>">
      <?php echo form_fields('commit') . $mapping_fields(); ?>
      <?php if ($analysis['warnings']) : echo checkbox('include_warnings', __('Uvezi i redove sa mogućim duplikatom (isti email ili telefon kao postojeći klijent)', 'crm-platforma'), false); endif; ?>
      <div class="flex flex-wrap gap-2">
        <button type="submit" class="<?php echo btn('primary'); ?>"<?php echo $analysis['ok'] + $analysis['warnings'] === 0 ? ' disabled' : ''; ?>><?php echo e(__('Uvezi klijente', 'crm-platforma')); ?></button>
        <button type="submit" formnovalidate name="crm_action" value="remap" class="<?php echo btn('secondary'); ?>" data-no-confirm><?php echo e(__('Nazad na mapiranje', 'crm-platforma')); ?></button>
      </div>
    </form>
  </section>

<?php else : ?>
  <section class="<?php echo CARD; ?>">
    <?php echo card_header(__('Uvoz je završen', 'crm-platforma')); ?>
    <div class="p-4"><?php echo alert($report['imported'] ? 'success' : 'warning', sprintf(__('Uvezeno klijenata: %d', 'crm-platforma'), $report['imported']),
        e($report['rejected'] ? sprintf(__('Odbijeno redova: %d. Razlozi su navedeni ispod.', 'crm-platforma'), count($report['rejected'])) : __('Svi redovi su uvezeni.', 'crm-platforma'))); ?></div>
    <?php if ($report['rejected']) : echo $result_table($report['rejected']); endif; ?>
    <div class="flex gap-2 border-t border-slate-200 p-4">
      <a class="<?php echo btn('primary'); ?>" href="<?php echo esc_url(url('klijenti')); ?>"><?php echo e(__('Na listu klijenata', 'crm-platforma')); ?></a>
      <a class="<?php echo btn('secondary'); ?>" href="<?php echo esc_url(url('klijenti/uvoz')); ?>"><?php echo e(__('Novi uvoz', 'crm-platforma')); ?></a>
    </div>
  </section>
<?php endif;
