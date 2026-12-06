<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/** @var string $error @var string $email @var string $next */
?>
<form method="post" class="space-y-4" novalidate>
  <?php echo form_fields('login'); ?>
  <input type="hidden" name="next" value="<?php echo a($next); ?>">
  <h1 class="text-lg font-semibold"><?php echo e(__('Prijava', 'crm-platforma')); ?></h1>
  <?php if ($error) : echo alert('error', '', e($error)); endif; ?>
  <?php echo field(__('Email adresa', 'crm-platforma'), 'email', input('email', $email, ['type' => 'email', 'autocomplete' => 'username', 'required' => true])); ?>
  <?php echo field(__('Lozinka', 'crm-platforma'), 'password', input('password', '', ['type' => 'password', 'autocomplete' => 'current-password', 'required' => true])); ?>
  <button type="submit" class="<?php echo btn('primary', 'w-full'); ?>"><?php echo e(__('Prijavi se', 'crm-platforma')); ?></button>
  <p class="text-center text-sm"><a class="text-brand-700 hover:underline" href="<?php echo esc_url(wp_lostpassword_url(url('prijava'))); ?>"><?php echo e(__('Zaboravili ste lozinku?', 'crm-platforma')); ?></a></p>
</form>
