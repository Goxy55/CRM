<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/** @var Ctx $ctx @var array $people @var ?string $notice */
echo page_header(__('Tim', 'crm-platforma'), __('Pregled zaposlenih: klijenti, aktivni projekti, zadaci i ugovorene vrednosti.', 'crm-platforma'));
if ($notice) : ?><div class="mb-4"><?php echo alert('error', '', e($notice)); ?></div><?php endif;
$active = array_values(array_filter($people, static fn($p) => $p['status'] === 'active'));
?>
<section class="<?php echo CARD; ?> mb-4">
  <div class="overflow-x-auto"><table class="crm-sortable w-full min-w-max border-collapse text-left text-sm" data-team>
    <caption class="sr-only"><?php echo e(__('Tim', 'crm-platforma')); ?></caption>
    <thead><tr>
      <?php foreach ([[__('Zaposleni', 'crm-platforma'), false], [__('Klijenti', 'crm-platforma'), true], [__('Aktivni projekti', 'crm-platforma'), true],
          [__('Otvoreni zadaci', 'crm-platforma'), true], [__('Ugovoreno (aktivni)', 'crm-platforma'), true], [__('Ugovoreno (završeni)', 'crm-platforma'), true], [__('Akcije', 'crm-platforma'), false]] as $i => [$h, $num]) : ?>
        <th scope="col" aria-sort="none" class="<?php echo TH . ($num ? ' text-right' : ''); ?>"><?php echo $i < 6 ? '<button type="button" data-sort-col="' . $i . '" class="inline-flex cursor-pointer items-center gap-1 uppercase hover:text-slate-900">' . e($h) . '<span aria-hidden="true" class="text-slate-400">↕</span></button>' : e($h); ?></th>
      <?php endforeach; ?>
    </tr></thead>
    <tbody>
      <?php foreach ($people as $p) : $uid = (int) $p['user_id']; ?>
        <tr class="hover:bg-slate-50" data-person="<?php echo a($p['email']); ?>">
          <td class="<?php echo TD; ?>" data-sort="<?php echo a($p['name']); ?>"><div class="font-medium"><?php echo e($p['name']); ?><?php echo $p['status'] !== 'active' ? ' ' . badge(__('Deaktiviran', 'crm-platforma'), 'slate') : ''; ?></div>
            <div class="text-xs text-slate-500"><?php echo e(role_labels()[$p['role']]); ?></div></td>
          <td class="<?php echo TD; ?> text-right tabular-nums" data-sort="<?php echo $p['clients']; ?>"><a class="text-brand-700 hover:underline" href="<?php echo esc_url(url('klijenti', ['responsible_user_id' => $uid])); ?>"><?php echo $p['clients']; ?></a></td>
          <td class="<?php echo TD; ?> text-right tabular-nums" data-sort="<?php echo $p['active_projects']; ?>"><?php echo $p['active_projects']; ?></td>
          <td class="<?php echo TD; ?> text-right tabular-nums" data-sort="<?php echo $p['open_tasks']; ?>"><a class="text-brand-700 hover:underline" href="<?php echo esc_url(url('zadaci', ['assignee_id' => $uid])); ?>"><?php echo $p['open_tasks']; ?></a>
            <?php echo $p['overdue_tasks'] ? ' ' . badge(sprintf(__('%d kasni', 'crm-platforma'), $p['overdue_tasks']), 'red') : ''; ?></td>
          <td class="<?php echo TD; ?> text-right tabular-nums"><?php echo e($p['active_value'] ?: '—'); ?></td>
          <td class="<?php echo TD; ?> text-right tabular-nums"><?php echo e($p['done_value'] ?: '—'); ?></td>
          <td class="<?php echo TD; ?>"><?php if ($p['status'] === 'active') : ?><a class="<?php echo btn('small'); ?>" href="<?php echo esc_url(url('zadaci/novi', ['izvrsilac' => $uid])); ?>"><?php echo e(__('Dodeli zadatak', 'crm-platforma')); ?></a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="px-4 py-3 text-xs text-slate-500 sm:px-5"><?php echo e(__('Klijenti: bez arhiviranih. Projekat se računa osobi odgovornoj za projekat, a ako nije određena, vlasniku klijenta. Vrednosti su ugovorene, po valuti.', 'crm-platforma')); ?></p>
</section>
<section class="<?php echo CARD; ?>">
  <?php echo card_header(__('Prenos klijenata', 'crm-platforma'), __('Npr. kada zaposleni odlazi: svi njegovi klijenti dobijaju novog vlasnika. Pojedinačnog vlasnika menjate u izmeni klijenta.', 'crm-platforma')); ?>
  <form method="post" class="grid grid-cols-1 gap-3 p-4 sm:grid-cols-3" data-confirm="<?php echo a(__('Preneti sve klijente izabrane osobe?', 'crm-platforma')); ?>">
    <?php echo form_fields('reassign'); ?>
    <?php echo field(__('Sa osobe', 'crm-platforma'), 'from', select('from', array_column($people, 'name', 'user_id'), '', ['required' => true], __('Izaberite', 'crm-platforma'))); ?>
    <?php echo field(__('Na osobu', 'crm-platforma'), 'to', select('to', array_column($active, 'name', 'user_id'), '', ['required' => true], __('Izaberite', 'crm-platforma'))); ?>
    <div class="flex items-end"><?php echo checkbox('with_projects', __('Preneti i njihove otvorene projekte', 'crm-platforma'), true); ?></div>
    <div class="sm:col-span-3"><button type="submit" class="<?php echo btn('primary'); ?>"><?php echo e(__('Prenesi klijente', 'crm-platforma')); ?></button></div>
  </form>
</section>
