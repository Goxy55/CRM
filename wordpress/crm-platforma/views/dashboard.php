<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/** @var Ctx $ctx @var ?array $data @var int $requests */
echo page_header(__('Početna', 'crm-platforma'), sprintf(__('Dobro došli, %s.', 'crm-platforma'), $ctx->name));
if (!$data) {
    echo alert('warning', __('Nemate dozvolu za pregled podataka', 'crm-platforma'), e(__('Obratite se administratoru.', 'crm-platforma')));
    return;
}
if ($requests) : ?>
  <div class="mb-4"><?php echo alert('info', $requests === 1 ? __('Jedan zahtev za pristup čeka odobrenje', 'crm-platforma') : sprintf(__('Zahteva za pristup koji čekaju odobrenje: %d', 'crm-platforma'), $requests),
      '<a class="mt-2 ' . btn('secondary') . '" href="' . esc_url(url('administracija')) . '">' . e(__('Pregledaj zahteve', 'crm-platforma')) . '</a>'); ?></div>
<?php endif; ?>
<div class="mb-5 flex flex-col gap-3 lg:flex-row lg:items-center">
  <form action="<?php echo esc_url(url('klijenti')); ?>" method="get" role="search" class="flex flex-1 gap-2">
    <?php if (get_option('permalink_structure') === '') : ?><input type="hidden" name="crm_app" value="1"><input type="hidden" name="crm_route" value="klijenti"><?php endif; ?>
    <label for="q" class="sr-only"><?php echo e(__('Pretraga klijenata', 'crm-platforma')); ?></label>
    <?php echo input('q', '', ['type' => 'search', 'placeholder' => __('Ime, naziv, MB, PIB, BPG, telefon, email, delatnost…', 'crm-platforma'), 'class' => 'flex-1']); ?>
    <button type="submit" class="<?php echo btn('secondary'); ?>"><?php echo e(__('Pretraži', 'crm-platforma')); ?></button>
  </form>
  <?php if ($ctx->can('create')) : ?>
    <div class="flex gap-2">
      <a class="<?php echo btn('primary'); ?>" href="<?php echo esc_url(url('klijenti/novi')); ?>">+ <?php echo e(__('Novi klijent', 'crm-platforma')); ?></a>
      <a class="<?php echo btn('secondary'); ?>" href="<?php echo esc_url(url('saradnje/nova')); ?>">+ <?php echo e(__('Nova saradnja', 'crm-platforma')); ?></a>
    </div>
  <?php endif; ?>
</div>
<div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
  <?php foreach ([
      [__('Ukupno klijenata', 'crm-platforma'), $data['kpis']['total'], __('bez arhiviranih', 'crm-platforma')],
      [__('Aktivni klijenti', 'crm-platforma'), $data['kpis']['active'], __('status „Aktivan“', 'crm-platforma')],
      [__('Novi klijenti ovog meseca', 'crm-platforma'), $data['kpis']['new_this_month'], __('po datumu unosa', 'crm-platforma')],
      [__('Aktivne saradnje', 'crm-platforma'), $data['kpis']['active_collaborations'], __('ugovorene i u toku', 'crm-platforma')],
  ] as [$label, $value, $hint]) : ?>
    <section class="<?php echo CARD; ?> px-4 py-3.5" data-kpi="<?php echo a($label); ?>">
      <p class="text-xs font-medium text-slate-500 sm:text-sm"><?php echo e($label); ?></p>
      <p class="mt-1 text-2xl font-semibold tabular-nums text-slate-900 sm:text-3xl" data-kpi-value><?php echo (int) $value; ?></p>
      <p class="mt-0.5 text-xs text-slate-400"><?php echo e($hint); ?></p>
    </section>
  <?php endforeach; ?>
</div>
<section class="<?php echo CARD; ?>">
  <?php echo card_header(__('Poslednje izmene', 'crm-platforma'), __('Klijenti sa najskorijim promenama podataka ili saradnji.', 'crm-platforma'));
  if ($data['recent']) {
      echo data_table(__('Poslednje izmene', 'crm-platforma'), [
          ['display_name', __('Klijent', 'crm-platforma'), 'link:klijenti/{id}'], ['activity_name', __('Delatnost', 'crm-platforma'), 'text'],
          ['status', __('Status', 'crm-platforma'), 'client_status'], ['responsible_name', __('Odgovorna osoba', 'crm-platforma'), 'text'],
          ['updated_at', __('Poslednja izmena', 'crm-platforma'), 'datetime'], ['id', __('Otvori', 'crm-platforma'), 'action'],
      ], $data['recent']);
  } else {
      echo empty_state(__('Još nema klijenata', 'crm-platforma'), __('Dodajte prvog klijenta ili uvezite postojeću evidenciju iz Excela.', 'crm-platforma'),
          $ctx->can('create') ? '<a class="' . btn('primary') . '" href="' . esc_url(url('klijenti/novi')) . '">' . e(__('Novi klijent', 'crm-platforma')) . '</a>' : '');
  } ?>
</section>
