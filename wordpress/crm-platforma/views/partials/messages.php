<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/**
 * Prepiska klijenta i firme sa formom za novu poruku.
 *
 * @var Ctx $ctx @var array $messages @var array $projects @var string $action URL forme @var string $body @var array $errors
 */
$mine = $ctx->is_client() ? 'client' : 'staff';
$body ??= '';
$errors ??= [];
?>
<ol class="space-y-3 p-4 sm:p-5" data-messages>
  <?php if (!$messages) : ?><li class="text-sm text-slate-500"><?php echo e(__('Još nema poruka.', 'crm-platforma')); ?></li><?php endif; ?>
  <?php foreach ($messages as $m) : $own = $m['author_side'] === $mine; ?>
    <li class="flex <?php echo $own ? 'justify-end' : 'justify-start'; ?>" data-message>
      <div class="max-w-[85%] rounded-lg px-3.5 py-2.5 text-sm <?php echo $own ? 'bg-brand-50 ring-1 ring-brand-100' : 'bg-slate-100'; ?>">
        <p class="text-xs text-slate-500"><span class="font-medium text-slate-700"><?php echo e($m['author_name'] ?: '—'); ?></span>
          · <?php echo e($m['author_side'] === 'client' ? __('klijent', 'crm-platforma') : __('firma', 'crm-platforma')); ?> · <?php echo e(format_datetime($m['created_at'])); ?>
          <?php if ($m['collaboration_title']) : ?> · <?php echo e($m['collaboration_title']); ?><?php endif; ?></p>
        <p class="mt-1 whitespace-pre-wrap text-slate-900"><?php echo e($m['body']); ?></p>
        <?php foreach ($m['attachments'] as $d) : ?><p class="mt-1.5"><?php echo document_link($d); ?></p><?php endforeach; ?>
      </div>
    </li>
  <?php endforeach; ?>
</ol>
<form method="post" action="<?php echo esc_url($action); ?>" enctype="multipart/form-data" class="space-y-3 border-t border-slate-200 p-4 sm:p-5" novalidate>
  <?php echo form_fields('message'); ?>
  <?php echo field(__('Nova poruka', 'crm-platforma'), 'message-body', textarea('body', $body, ['id' => 'message-body', 'rows' => 3, 'required' => true, 'maxlength' => 5000]), $errors); ?>
  <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
    <?php echo field(__('Prilog (nije obavezno)', 'crm-platforma'), 'message-file', file_input('file', 'message-file'), [], __('Do 10 MB: PDF, slike, Word, Excel, TXT, CSV, ZIP.', 'crm-platforma')); ?>
    <?php if ($projects) : echo field(__('Odnosi se na projekat', 'crm-platforma'), 'message-project', select('collaboration_id', array_column($projects, 'title', 'id'), '', ['id' => 'message-project'], '—')); endif; ?>
  </div>
  <button type="submit" class="<?php echo btn('primary'); ?>"><?php echo e(__('Pošalji', 'crm-platforma')); ?></button>
</form>
