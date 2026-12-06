<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/** Portal klijenta: zahtevi za dokumentaciju i dokumenti. @var Ctx $ctx @var ?string $notice @var array $requests @var array $documents */
echo page_header(__('Dokumentacija', 'crm-platforma'), __('Ovde dostavljate dokumenta koja firma traži. Fajlovi su zaštićeni i vidi ih samo firma.', 'crm-platforma'));
if ($notice) : ?><div class="mb-4"><?php echo alert('error', '', e($notice)); ?></div><?php endif; ?>
<div class="space-y-4">
  <section class="<?php echo CARD; ?>">
    <?php echo card_header(__('Zahtevi firme', 'crm-platforma')); ?>
    <?php if ($requests) : ?>
      <ul class="divide-y divide-slate-200">
        <?php foreach ($requests as $r) : $open = $r['status'] !== 'accepted'; ?>
          <li id="zahtev-<?php echo (int) $r['id']; ?>" class="space-y-2 p-4" data-request-item="<?php echo a($r['title']); ?>">
            <div class="flex flex-wrap items-center gap-2"><span class="font-medium"><?php echo e($r['title']); ?></span><?php echo request_status_badge($r['status']); ?>
              <?php if ($r['due_date']) : ?><span class="text-xs text-slate-500"><?php echo e(sprintf(__('rok %s', 'crm-platforma'), format_date($r['due_date']))); ?></span><?php endif; ?></div>
            <?php if ($r['description']) : ?><p class="text-sm whitespace-pre-wrap text-slate-700"><?php echo e($r['description']); ?></p><?php endif; ?>
            <?php if ($r['review_note']) : ?><p class="text-sm <?php echo $r['status'] === 'rejected' ? 'text-red-800' : 'text-slate-600'; ?>"><span class="font-medium"><?php echo e(__('Napomena firme:', 'crm-platforma')); ?></span> <?php echo e($r['review_note']); ?></p><?php endif; ?>
            <?php foreach ($r['documents'] as $d) : ?><p class="text-sm"><?php echo document_link($d); ?></p><?php endforeach; ?>
            <?php if ($open) : ?>
              <form method="post" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3">
                <?php echo form_fields('submit'); ?><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                <?php echo field($r['documents'] ? __('Dostavi još jedan fajl', 'crm-platforma') : __('Izaberite fajl', 'crm-platforma'), 'file-' . (int) $r['id'], file_input('file', 'file-' . (int) $r['id'], true), [], __('Do 10 MB: PDF, slike, Word, Excel, TXT, CSV, ZIP.', 'crm-platforma')); ?>
                <button type="submit" class="<?php echo btn('primary'); ?>"><?php echo e(__('Pošalji', 'crm-platforma')); ?></button>
              </form>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php else : echo empty_state(__('Firma još nije zatražila dokumentaciju', 'crm-platforma'), __('Dokument možete poslati i kao prilog poruci.', 'crm-platforma')); endif; ?>
  </section>
  <section class="<?php echo CARD; ?>" data-documents>
    <?php echo card_header(__('Svi dokumenti', 'crm-platforma'), __('Fajlovi koje ste poslali i koje vam je firma podelila.', 'crm-platforma'));
    if ($documents) : ?>
      <ul class="divide-y divide-slate-200">
        <?php foreach ($documents as $d) : ?>
          <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm"><span><?php echo document_link($d); ?></span>
            <span class="text-xs text-slate-500"><?php echo e(($d['uploader_side'] === 'client' ? __('poslali ste', 'crm-platforma') : __('od firme', 'crm-platforma')) . ' · ' . format_datetime($d['created_at'])); ?></span></li>
        <?php endforeach; ?>
      </ul>
    <?php else : echo empty_state(__('Još nema dokumenata', 'crm-platforma')); endif; ?>
  </section>
</div>
