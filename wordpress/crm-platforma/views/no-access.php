<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/** @var string $email @var bool $pending @var bool $wp_admin */
?>
<div class="space-y-4">
  <?php if ($pending) :
      echo alert('info', __('Zahtev čeka odobrenje', 'crm-platforma'), e(__('Vaš zahtev za pristup još nije odobren. Kada ga administrator odobri, osvežite ovu stranicu.', 'crm-platforma')));
  else :
      echo alert('warning', __('Nemate aktivan pristup', 'crm-platforma'), e(sprintf(__('Nalog %s trenutno nema pristup CRM-u. Obratite se administratoru.', 'crm-platforma'), $email)));
  endif; ?>
  <?php if ($wp_admin) : ?>
    <p class="text-sm text-slate-600"><?php echo e(__('Kao administrator sajta možete sebi dodeliti ulogu u WordPress administraciji.', 'crm-platforma')); ?>
      <a class="text-brand-700 hover:underline" href="<?php echo esc_url(admin_url('options-general.php?page=crm-platforma')); ?>"><?php echo e(__('Podešavanja → CRM platforma', 'crm-platforma')); ?></a></p>
  <?php endif; ?>
  <form method="post" action="<?php echo esc_url(url('odjava')); ?>"><?php echo form_fields('logout'); ?>
    <button type="submit" class="<?php echo btn('secondary', 'w-full'); ?>"><?php echo e(__('Odjavi se', 'crm-platforma')); ?></button></form>
</div>
