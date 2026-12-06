<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/** @var ?array $inv @var string $error @var array $errors */
if (!$inv) : ?>
  <div class="space-y-4">
    <?php echo alert('error', __('Pozivnica nije važeća', 'crm-platforma'), e(__('Pozivnica je istekla, povučena ili već iskorišćena. Zatražite novu od administratora.', 'crm-platforma'))); ?>
    <a class="block text-center text-sm text-brand-700 hover:underline" href="<?php echo esc_url(url('prijava')); ?>"><?php echo e(__('Na prijavu', 'crm-platforma')); ?></a>
  </div>
<?php return; endif; ?>
<form method="post" class="space-y-4" novalidate>
  <?php echo form_fields('accept'); ?>
  <div>
    <h1 class="text-lg font-semibold"><?php echo e(sprintf(__('Dobro došli, %s', 'crm-platforma'), $inv['first_name'])); ?></h1>
    <p class="mt-1 text-sm text-slate-600"><?php echo e(sprintf(__('Pozvani ste da koristite CRM firme „%s“.', 'crm-platforma'), get_settings()['name'])); ?></p>
  </div>
  <?php if ($error) : echo alert('error', '', e($error)); endif; ?>
  <?php if ($inv['has_account']) : ?>
    <p class="text-sm text-slate-600"><?php echo e(sprintf(__('Već imate nalog sa adresom %s na ovom sajtu. Prihvatanjem dobijate pristup CRM-u; lozinka ostaje ista.', 'crm-platforma'), $inv['email'])); ?></p>
    <button type="submit" class="<?php echo btn('primary', 'w-full'); ?>"><?php echo e(__('Prihvati pozivnicu', 'crm-platforma')); ?></button>
  <?php else : ?>
    <?php echo field(__('Email adresa', 'crm-platforma'), 'email', input('email', $inv['email'], ['readonly' => true, 'disabled' => true])); ?>
    <?php echo field(__('Nova lozinka', 'crm-platforma'), 'password', input('password', '', ['type' => 'password', 'autocomplete' => 'new-password', 'minlength' => 12, 'required' => true], $errors), $errors, __('Najmanje 12 znakova.', 'crm-platforma')); ?>
    <?php echo field(__('Ponovite lozinku', 'crm-platforma'), 'confirm', input('confirm', '', ['type' => 'password', 'autocomplete' => 'new-password', 'required' => true])); ?>
    <button type="submit" class="<?php echo btn('primary', 'w-full'); ?>"><?php echo e(__('Aktiviraj nalog', 'crm-platforma')); ?></button>
  <?php endif; ?>
</form>
