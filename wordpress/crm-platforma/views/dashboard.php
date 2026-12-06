<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/** @var Ctx $ctx @var ?array $data @var int $requests */
$scope_note = $ctx->sees_all() ? __('Pregled cele firme.', 'crm-platforma') : __('Pregled vaših klijenata, projekata i zadataka.', 'crm-platforma');
echo page_header(__('Početna', 'crm-platforma'), sprintf(__('Dobro došli, %s.', 'crm-platforma'), $ctx->name) . ' ' . $scope_note);
if (!$data) {
    echo alert('warning', __('Nemate dozvolu za pregled podataka', 'crm-platforma'), e(__('Obratite se administratoru.', 'crm-platforma')));
    return;
}
$k = $data['kpis'];
if ($requests) : ?>
  <div class="mb-4"><?php echo alert('info', $requests === 1 ? __('Jedan zahtev za pristup čeka odobrenje', 'crm-platforma') : sprintf(__('Zahteva za pristup koji čekaju odobrenje: %d', 'crm-platforma'), $requests),
      '<a class="mt-2 ' . btn('secondary') . '" href="' . esc_url(url('administracija')) . '">' . e(__('Pregledaj zahteve', 'crm-platforma')) . '</a>'); ?></div>
<?php endif; ?>
<div class="mb-5 flex flex-col gap-3 lg:flex-row lg:items-center">
  <form action="<?php echo esc_url(url('klijenti')); ?>" method="get" role="search" class="flex flex-1 gap-2">
    <?php echo view('partials/get-route', ['route' => 'klijenti']); ?>
    <label for="q" class="sr-only"><?php echo e(__('Pretraga klijenata', 'crm-platforma')); ?></label>
    <?php echo input('q', '', ['type' => 'search', 'placeholder' => __('Ime, naziv, MB, PIB, BPG, telefon, email, delatnost…', 'crm-platforma'), 'class' => 'flex-1']); ?>
    <button type="submit" class="<?php echo btn('secondary'); ?>"><?php echo e(__('Pretraži', 'crm-platforma')); ?></button>
  </form>
  <?php if ($ctx->can('create')) : ?>
    <div class="flex flex-wrap gap-2">
      <a class="<?php echo btn('primary'); ?>" href="<?php echo esc_url(url('klijenti/novi')); ?>">+ <?php echo e(__('Novi klijent', 'crm-platforma')); ?></a>
      <a class="<?php echo btn('secondary'); ?>" href="<?php echo esc_url(url('projekti/novi')); ?>">+ <?php echo e(__('Novi projekat', 'crm-platforma')); ?></a>
      <a class="<?php echo btn('secondary'); ?>" href="<?php echo esc_url(url('zadaci/novi')); ?>">+ <?php echo e(__('Novi zadatak', 'crm-platforma')); ?></a>
    </div>
  <?php endif; ?>
</div>
<?php
$tile = static function (string $label, int $value, string $hint, string $href = '', string $tone = '') {
    $inner = '<p class="text-xs font-medium text-slate-500 sm:text-sm">' . e($label) . '</p>'
        . '<p class="mt-1 text-2xl font-semibold tabular-nums sm:text-3xl ' . ($tone === 'warn' && $value ? 'text-amber-700' : 'text-slate-900') . '" data-kpi-value>' . $value . '</p>'
        . '<p class="mt-0.5 text-xs text-slate-400">' . e($hint) . '</p>';
    return '<section class="' . CARD . ' px-4 py-3.5" data-kpi="' . a($label) . '">' . ($href !== '' ? '<a class="block hover:opacity-80" href="' . esc_url($href) . '">' . $inner . '</a>' : $inner) . '</section>';
};
?>
<div class="mb-3 grid grid-cols-2 gap-3 lg:grid-cols-4">
  <?php
  echo $tile(__('Ukupno klijenata', 'crm-platforma'), $k['total'], __('bez arhiviranih', 'crm-platforma'), url('klijenti'));
  echo $tile(__('Aktivni klijenti', 'crm-platforma'), $k['active'], __('status „Aktivan“', 'crm-platforma'), url('klijenti', ['status' => 'active']));
  echo $tile(__('Novi klijenti ovog meseca', 'crm-platforma'), $k['new_this_month'], __('po datumu unosa', 'crm-platforma'));
  echo $tile(__('Aktivni projekti', 'crm-platforma'), $k['active_collaborations'], __('ugovoreni i u toku', 'crm-platforma'), url('projekti'));
  ?>
</div>
<div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
  <?php
  echo $tile(__('Moji otvoreni zadaci', 'crm-platforma'), $k['open_tasks'], __('otvoreni i u toku', 'crm-platforma'), url('zadaci', $ctx->sees_all() ? ['moji' => 1] : []));
  echo $tile(__('Zadaci kojima je istekao rok', 'crm-platforma'), $k['overdue_tasks'], __('dodeljeni vama', 'crm-platforma'), url('zadaci', $ctx->sees_all() ? ['moji' => 1] : []), 'warn');
  echo $tile(__('Nepročitane poruke klijenata', 'crm-platforma'), $k['unread_messages'], __('preko portala', 'crm-platforma'), '', 'warn');
  echo $tile(__('Dokumentacija za pregled', 'crm-platforma'), $k['submitted_documents'], __('klijent je dostavio', 'crm-platforma'), '', 'warn');
  ?>
</div>
<div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
  <section class="<?php echo CARD; ?> lg:col-span-2">
    <?php echo card_header(__('Poslednje izmene', 'crm-platforma'), __('Klijenti sa najskorijim promenama podataka ili projekata.', 'crm-platforma'));
    if ($data['recent']) {
        echo data_table(__('Poslednje izmene', 'crm-platforma'), [
            ['display_name', __('Klijent', 'crm-platforma'), 'link:klijenti/{id}'], ['status', __('Status', 'crm-platforma'), 'client_status'],
            ['responsible_name', __('Odgovorna osoba', 'crm-platforma'), 'text'], ['updated_at', __('Poslednja izmena', 'crm-platforma'), 'datetime'],
        ], $data['recent']);
    } else {
        echo empty_state(__('Još nema klijenata', 'crm-platforma'), __('Dodajte prvog klijenta ili uvezite postojeću evidenciju iz Excela.', 'crm-platforma'),
            $ctx->can('create') ? '<a class="' . btn('primary') . '" href="' . esc_url(url('klijenti/novi')) . '">' . e(__('Novi klijent', 'crm-platforma')) . '</a>' : '');
    } ?>
  </section>
  <section class="<?php echo CARD; ?>" data-revenue>
    <?php echo card_header(__('Prihodi', 'crm-platforma'), __('Ugovorene vrednosti aktivnih projekata.', 'crm-platforma')); ?>
    <div class="p-4 sm:p-5">
      <?php if ($data['revenue']) : ?>
        <ul class="space-y-2">
          <?php foreach ($data['revenue'] as $r) : ?>
            <li class="flex items-baseline justify-between gap-3"><span class="text-sm text-slate-600"><?php echo e(sprintf(_n('%d projekat', '%d projekata', (int) $r['projects'], 'crm-platforma'), (int) $r['projects'])); ?></span>
              <span class="text-lg font-semibold tabular-nums"><?php echo e(format_money($r['value'], $r['currency'])); ?></span></li>
          <?php endforeach; ?>
        </ul>
      <?php else : ?>
        <p class="text-sm text-slate-500"><?php echo e(__('Nema aktivnih projekata sa upisanom ugovorenom vrednošću.', 'crm-platforma')); ?></p>
      <?php endif; ?>
      <a class="mt-3 inline-block text-sm font-medium text-brand-700 hover:underline" href="<?php echo esc_url(url('izvestaji', ['report' => 'revenue'])); ?>"><?php echo e(__('Prihodi po odgovornoj osobi →', 'crm-platforma')); ?></a>
    </div>
  </section>
</div>
