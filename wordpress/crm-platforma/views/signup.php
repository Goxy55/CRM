<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/** @var bool $valid @var array $values @var string $error @var array $errors */
if (!$valid) : ?>
  <div class="space-y-4">
    <?php echo alert('error', __('Link nije važeći', 'crm-platforma'), e(__('Link za prijavu je isključen ili zamenjen novim. Zatražite važeći link od administratora.', 'crm-platforma'))); ?>
    <a class="block text-center text-sm text-brand-700 hover:underline" href="<?php echo esc_url(url('prijava')); ?>"><?php echo e(__('Na prijavu', 'crm-platforma')); ?></a>
  </div>
<?php return; endif; ?>
<form method="post" class="space-y-4" novalidate>
  <?php echo form_fields('signup'); ?>
  <div>
    <h1 class="text-lg font-semibold"><?php echo e(__('Zahtev za pristup', 'crm-platforma')); ?></h1>
    <p class="mt-1 text-sm text-slate-600"><?php echo e(sprintf(__('CRM firme „%s“. Pristup dobijate kada administrator odobri zahtev.', 'crm-platforma'), get_settings()['name'])); ?></p>
  </div>
  <?php if ($error) : echo alert('error', '', e($error)); endif; ?>
  <div class="grid grid-cols-2 gap-3">
    <?php echo field(__('Ime', 'crm-platforma'), 'first_name', input('first_name', $values['first_name'], ['autocomplete' => 'given-name', 'required' => true], $errors), $errors); ?>
    <?php echo field(__('Prezime', 'crm-platforma'), 'last_name', input('last_name', $values['last_name'], ['autocomplete' => 'family-name', 'required' => true], $errors), $errors); ?>
  </div>
  <?php echo field(__('Email adresa', 'crm-platforma'), 'email', input('email', $values['email'], ['type' => 'email', 'autocomplete' => 'username', 'required' => true], $errors), $errors); ?>
  <?php echo field(__('Lozinka', 'crm-platforma'), 'password', input('password', '', ['type' => 'password', 'autocomplete' => 'new-password', 'minlength' => 12, 'required' => true], $errors), $errors, __('Najmanje 12 znakova.', 'crm-platforma')); ?>
  <?php echo field(__('Ponovite lozinku', 'crm-platforma'), 'confirm', input('confirm', '', ['type' => 'password', 'autocomplete' => 'new-password', 'required' => true])); ?>
  <button type="submit" class="<?php echo btn('primary', 'w-full'); ?>"><?php echo e(__('Pošalji zahtev', 'crm-platforma')); ?></button>
  <p class="text-center text-sm text-slate-600"><?php echo e(__('Već imate nalog?', 'crm-platforma')); ?>
    <a class="text-brand-700 hover:underline" href="<?php echo esc_url(url('prijava')); ?>"><?php echo e(__('Prijavite se', 'crm-platforma')); ?></a></p>
</form>
