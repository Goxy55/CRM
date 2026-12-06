<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/**
 * Uloga zaposlenog i dodatne dozvole. Master je svaki administrator sajta i
 * ne bira se ovde; tada se prikazuje samo dozvola za JMBG.
 *
 * @var string $prefix @var array $value
 */
$master = ($value['role'] ?? '') === 'master';
$roles = array_intersect_key(role_labels(), array_flip(STAFF_ROLES));
?>
<div class="grid grid-cols-1 gap-3 sm:grid-cols-[14rem_1fr]" data-access>
  <?php if ($master) : ?>
    <div><p class="mb-1 text-sm font-medium text-slate-700"><?php echo e(__('Uloga', 'crm-platforma')); ?></p>
      <p class="text-sm text-slate-600"><?php echo e(__('Master — administrator sajta (menja se u WordPress-u).', 'crm-platforma')); ?></p></div>
  <?php else :
      echo field(__('Uloga', 'crm-platforma'), "$prefix-role", select('role', $roles, $value['role'] ?? 'user', ['id' => "$prefix-role"]),
          [], __('Supervizor vidi sve klijente i tim; korisnik samo svoje.', 'crm-platforma'));
  endif; ?>
  <fieldset>
    <legend class="mb-1 text-sm font-medium text-slate-700"><?php echo e(__('Dodatne dozvole', 'crm-platforma')); ?></legend>
    <div class="flex flex-wrap gap-x-5 gap-y-1">
      <?php foreach (permission_labels() as $p => $label) {
          if ($master && $p === 'can_export') {
              continue;
          }
          echo checkbox($p, $label, !empty($value[$p]), ['id' => "$prefix-$p"]);
      } ?>
    </div>
  </fieldset>
</div>
