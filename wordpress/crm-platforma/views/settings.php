<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/** @var Ctx $ctx @var array $settings @var ?string $notice @var array $errors @var ?array $client */
echo page_header(__('Podešavanja', 'crm-platforma'));
$granted = array_filter([
    $ctx->can('view') ? __('Pregled podataka', 'crm-platforma') : null, $ctx->can('create') ? __('Unos', 'crm-platforma') : null,
    $ctx->can('edit') ? __('Izmena', 'crm-platforma') : null, $ctx->can('export') ? __('Izvoz', 'crm-platforma') : null,
    $ctx->can('sensitive') ? __('Osetljivi podaci (JMBG)', 'crm-platforma') : null,
]);
?>
<div class="space-y-4">
  <?php if ($notice) : echo alert('error', '', e($notice)); endif; ?>
  <section class="<?php echo CARD; ?>"><?php echo card_header(__('Moj nalog', 'crm-platforma')); ?>
    <div class="p-4 sm:p-5"><?php echo definition_list([
        [__('Ime i prezime', 'crm-platforma'), e($ctx->name)], [__('Email', 'crm-platforma'), e($ctx->email)],
        [__('Uloga', 'crm-platforma'), e(role_labels()[$ctx->role])],
        $client ? [__('Klijent', 'crm-platforma'), e($client['display_name'])] : [__('Dozvole', 'crm-platforma'), e(implode(', ', $granted) ?: __('Nema', 'crm-platforma'))],
    ]); ?></div>
  </section>

  <?php if ($ctx->is_admin()) : ?>
    <section class="<?php echo CARD; ?>">
      <?php echo card_header(__('Firma', 'crm-platforma'), __('Naziv i logo se prikazuju u navigaciji i na izveštajima.', 'crm-platforma')); ?>
      <form method="post" class="grid grid-cols-1 gap-3 p-4 sm:grid-cols-2">
        <?php echo form_fields('organization'); ?>
        <?php echo field(__('Naziv firme', 'crm-platforma'), 'org-name', input('name', $settings['name'], ['id' => 'org-name', 'required' => true]), $errors, '', true); ?>
        <?php $currencies = array_unique(array_merge(CURRENCIES, [$settings['currency']]));
        echo field(__('Podrazumevana valuta', 'crm-platforma'), 'org-currency', select('currency', array_combine($currencies, $currencies), $settings['currency'], ['id' => 'org-currency']), $errors, __('Predlaže se pri unosu novog projekta.', 'crm-platforma')); ?>
        <div class="sm:col-span-2"><button type="submit" class="<?php echo btn('primary'); ?>"><?php echo e(__('Sačuvaj', 'crm-platforma')); ?></button></div>
      </form>
      <div class="flex flex-wrap items-end gap-3 border-t border-slate-200 p-4">
        <?php if ($settings['logo_url']) : ?><img src="<?php echo esc_url($settings['logo_url']); ?>" alt="<?php echo a(__('Trenutni logo', 'crm-platforma')); ?>" class="h-12 w-12 rounded border border-slate-200 object-contain"><?php endif; ?>
        <form method="post" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3">
          <?php echo form_fields('logo'); ?>
          <?php echo field(__('Logo', 'crm-platforma'), 'org-logo', '<input id="org-logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp" required class="' . CONTROL . ' py-1.5">', [], __('PNG, JPEG ili WebP, do 256 KB.', 'crm-platforma')); ?>
          <button type="submit" class="<?php echo btn('secondary'); ?>"><?php echo e(__('Postavi logo', 'crm-platforma')); ?></button>
        </form>
        <?php if ($settings['logo_url']) : ?><form method="post"><?php echo form_fields('remove_logo'); ?><button type="submit" class="<?php echo btn('danger'); ?>"><?php echo e(__('Ukloni logo', 'crm-platforma')); ?></button></form><?php endif; ?>
      </div>
      <?php if (!jmbg_enabled()) : ?>
        <div class="border-t border-slate-200 p-4 text-sm text-slate-600"><?php echo e(__('Unos JMBG-a je isključen dok administrator sajta ne podesi ključeve (WordPress administracija → Podešavanja → CRM platforma).', 'crm-platforma')); ?></div>
      <?php endif; ?>
    </section>
  <?php endif; ?>

  <section class="<?php echo CARD; ?>">
    <?php echo card_header(__('Promena lozinke', 'crm-platforma')); ?>
    <form method="post" class="grid grid-cols-1 gap-3 p-4 sm:grid-cols-3" novalidate>
      <?php echo form_fields('password'); ?>
      <?php echo field(__('Trenutna lozinka', 'crm-platforma'), 'current', input('current', '', ['type' => 'password', 'autocomplete' => 'current-password', 'required' => true], $errors), $errors); ?>
      <?php echo field(__('Nova lozinka', 'crm-platforma'), 'next', input('next', '', ['type' => 'password', 'autocomplete' => 'new-password', 'minlength' => 12, 'required' => true], $errors), $errors, __('Najmanje 12 znakova.', 'crm-platforma')); ?>
      <?php echo field(__('Ponovite novu lozinku', 'crm-platforma'), 'confirm', input('confirm', '', ['type' => 'password', 'autocomplete' => 'new-password', 'required' => true], $errors), $errors); ?>
      <div class="sm:col-span-3"><button type="submit" class="<?php echo btn('primary'); ?>"><?php echo e(__('Promeni lozinku', 'crm-platforma')); ?></button></div>
    </form>
  </section>
</div>
