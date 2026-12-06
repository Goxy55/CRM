<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/** Uloga i dozvole. Administrator uvek ima pregled, unos, izmenu i izvoz. @var string $prefix @var array $value */
?>
<div class="grid grid-cols-1 gap-3 sm:grid-cols-[12rem_1fr]" data-access>
  <?php echo field(__('Uloga', 'crm-platforma'), "$prefix-role", select('role', role_labels(), $value['role'] ?? 'user', ['id' => "$prefix-role", 'data-role' => true])); ?>
  <fieldset>
    <legend class="mb-1 text-sm font-medium text-slate-700"><?php echo e(__('Dozvole', 'crm-platforma')); ?></legend>
    <div class="flex flex-wrap gap-x-5 gap-y-1">
      <?php foreach (permission_labels() as $p => $label) {
          echo checkbox($p, $label, !empty($value[$p]), ['id' => "$prefix-$p", 'data-implied' => $p !== 'can_view_sensitive' ? '1' : null]);
      } ?>
    </div>
  </fieldset>
</div>
