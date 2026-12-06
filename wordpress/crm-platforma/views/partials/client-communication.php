<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/**
 * Kartica klijenta za zaposlene: poruke, zahtevi za dokumentaciju, dokumenti i pristup portalu.
 *
 * @var Ctx $ctx @var array $c @var array $messages @var array $requests @var array $documents @var array $accounts
 * @var array $invitations @var array $projects @var ?array $invite @var array $errors
 */
$id = (int) $c['id'];
$here = url("klijenti/$id", ['tab' => 'komunikacija']);
$has_portal = (bool) array_filter($accounts, static fn($m) => $m['status'] === 'active');
?>
<div class="space-y-4">
  <?php if (!$has_portal) : ?>
    <?php echo alert('info', __('Klijent još nema pristup portalu', 'crm-platforma'), e(__('Poruke i zahtevi se čuvaju i ovde, ali ih klijent vidi tek kada ga pozovete na portal (dole).', 'crm-platforma'))); ?>
  <?php endif; ?>

  <section class="<?php echo CARD; ?>" data-requests>
    <?php echo card_header(__('Zahtevi za dokumentaciju', 'crm-platforma'), __('Klijent dostavlja fajlove na portalu; vi ih prihvatate ili tražite dopunu.', 'crm-platforma')); ?>
    <?php if ($requests) : ?>
      <ul class="divide-y divide-slate-200">
        <?php foreach ($requests as $r) : ?>
          <li class="space-y-2 p-4" data-request-item="<?php echo a($r['title']); ?>">
            <div class="flex flex-wrap items-center gap-2"><span class="font-medium"><?php echo e($r['title']); ?></span><?php echo request_status_badge($r['status']); ?>
              <?php if ($r['due_date']) : ?><span class="text-xs text-slate-500"><?php echo e(sprintf(__('rok %s', 'crm-platforma'), format_date($r['due_date']))); ?></span><?php endif; ?>
              <?php if ($r['collaboration_title']) : ?><span class="text-xs text-slate-500">· <?php echo e($r['collaboration_title']); ?></span><?php endif; ?></div>
            <?php if ($r['description']) : ?><p class="text-sm whitespace-pre-wrap text-slate-700"><?php echo e($r['description']); ?></p><?php endif; ?>
            <?php if ($r['review_note']) : ?><p class="text-sm text-slate-600"><span class="font-medium"><?php echo e(__('Napomena:', 'crm-platforma')); ?></span> <?php echo e($r['review_note']); ?></p><?php endif; ?>
            <?php foreach ($r['documents'] as $d) : ?><p class="text-sm"><?php echo document_link($d); ?> <span class="text-xs text-slate-500"><?php echo e(format_datetime($d['created_at'])); ?></span></p><?php endforeach; ?>
            <?php if ($r['status'] === 'submitted') : ?>
              <form method="post" action="<?php echo esc_url($here); ?>" class="flex flex-wrap items-end gap-2">
                <?php echo form_fields('review'); ?><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                <?php echo field(__('Napomena klijentu (obavezna za dopunu)', 'crm-platforma'), 'note-' . (int) $r['id'], input('review_note', '', ['id' => 'note-' . (int) $r['id'], 'class' => 'sm:min-w-80'])); ?>
                <button type="submit" name="decision" value="accept" class="<?php echo btn('primary'); ?>"><?php echo e(__('Prihvati', 'crm-platforma')); ?></button>
                <button type="submit" name="decision" value="reject" class="<?php echo btn('secondary'); ?>"><?php echo e(__('Traži dopunu', 'crm-platforma')); ?></button>
              </form>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <details class="border-t border-slate-200 p-4" <?php echo isset($errors['title']) ? 'open' : ''; ?>>
      <summary class="cursor-pointer text-sm font-medium text-brand-700"><?php echo e(__('+ Zatraži dokumentaciju', 'crm-platforma')); ?></summary>
      <form method="post" action="<?php echo esc_url($here); ?>" class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2" novalidate>
        <?php echo form_fields('request'); ?>
        <?php echo field(__('Šta je potrebno', 'crm-platforma'), 'request-title', input('title', '', ['id' => 'request-title', 'required' => true, 'placeholder' => __('npr. Izvod iz APR-a, lična karta, ugovor o zakupu', 'crm-platforma')]), $errors, '', true, 'sm:col-span-2'); ?>
        <?php echo field(__('Objašnjenje za klijenta', 'crm-platforma'), 'request-description', textarea('description', '', ['id' => 'request-description', 'rows' => 2]), [], '', false, 'sm:col-span-2'); ?>
        <?php echo field(__('Rok', 'crm-platforma'), 'request-due', input('due_date', '', ['id' => 'request-due', 'type' => 'date']), $errors); ?>
        <?php if ($projects) : echo field(__('Projekat', 'crm-platforma'), 'request-project', select('collaboration_id', array_column($projects, 'title', 'id'), '', ['id' => 'request-project'], '—')); endif; ?>
        <div class="sm:col-span-2"><button type="submit" class="<?php echo btn('primary'); ?>"><?php echo e(__('Pošalji zahtev', 'crm-platforma')); ?></button></div>
      </form>
    </details>
  </section>

  <section class="<?php echo CARD; ?>">
    <?php echo card_header(__('Poruke', 'crm-platforma'), __('Prepiska sa klijentom preko portala. Klijent dobija obaveštenje emailom, bez sadržaja poruke.', 'crm-platforma'));
    echo view('partials/messages', ['ctx' => $ctx, 'messages' => $messages, 'projects' => $projects, 'action' => $here, 'errors' => isset($errors['body']) ? $errors : []]); ?>
  </section>

  <section class="<?php echo CARD; ?>" data-documents>
    <?php echo card_header(__('Dokumenti', 'crm-platforma'), __('Svi fajlovi klijenta. Fajlovi su zaštićeni i otvaraju se samo uz prijavu.', 'crm-platforma')); ?>
    <?php if ($documents) : ?>
      <div class="overflow-x-auto"><table class="w-full min-w-max border-collapse text-left text-sm">
        <thead><tr><?php foreach ([__('Dokument', 'crm-platforma'), __('Dostavio/la', 'crm-platforma'), __('Uz', 'crm-platforma'), __('Vidljiv klijentu', 'crm-platforma'), __('Datum', 'crm-platforma')] as $h) : ?><th class="<?php echo TH; ?>"><?php echo e($h); ?></th><?php endforeach; ?></tr></thead>
        <tbody><?php foreach ($documents as $d) : ?><tr>
          <td class="<?php echo TD; ?>"><?php echo document_link($d); ?></td>
          <td class="<?php echo TD; ?>"><?php echo e($d['uploader_name'] . ' (' . ($d['uploader_side'] === 'client' ? __('klijent', 'crm-platforma') : __('firma', 'crm-platforma')) . ')'); ?></td>
          <td class="<?php echo TD; ?>"><?php echo e($d['request_title'] ?: ($d['message_id'] ? __('poruku', 'crm-platforma') : '—')); ?></td>
          <td class="<?php echo TD; ?>"><?php echo e($d['uploader_side'] === 'client' || $d['visible_to_client'] ? __('da', 'crm-platforma') : __('ne (interni)', 'crm-platforma')); ?></td>
          <td class="<?php echo TD; ?> whitespace-nowrap"><?php echo e(format_datetime($d['created_at'])); ?></td>
        </tr><?php endforeach; ?></tbody>
      </table></div>
    <?php endif; ?>
    <form method="post" action="<?php echo esc_url($here); ?>" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3 border-t border-slate-200 p-4">
      <?php echo form_fields('upload'); ?>
      <?php echo field(__('Dodaj dokument', 'crm-platforma'), 'staff-file', file_input('file', 'staff-file', true), [], __('Do 10 MB.', 'crm-platforma')); ?>
      <?php echo checkbox('visible_to_client', __('Vidljiv klijentu na portalu', 'crm-platforma'), false, ['id' => 'staff-visible']); ?>
      <button type="submit" class="<?php echo btn('secondary'); ?>"><?php echo e(__('Otpremi', 'crm-platforma')); ?></button>
    </form>
  </section>

  <section class="<?php echo CARD; ?>" data-portal-access>
    <?php echo card_header(__('Pristup portalu', 'crm-platforma'), __('Osobe klijenta koje vide njegove projekte, zahteve i poruke — ništa drugo.', 'crm-platforma')); ?>
    <?php if ($accounts) : ?>
      <ul class="divide-y divide-slate-200">
        <?php foreach ($accounts as $m) : ?>
          <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3" data-portal-account="<?php echo a($m['email']); ?>">
            <div><p class="font-medium"><?php echo e($m['name']); ?> <?php echo badge($m['status'] === 'active' ? __('Aktivan', 'crm-platforma') : __('Isključen', 'crm-platforma'), $m['status'] === 'active' ? 'green' : 'slate'); ?></p>
              <p class="text-xs text-slate-500"><?php echo e($m['email'] . ' · ' . __('poslednja prijava', 'crm-platforma') . ' ' . format_datetime($m['last_login'])); ?></p></div>
            <form method="post" action="<?php echo esc_url($here); ?>"><?php echo form_fields('client_account'); ?>
              <input type="hidden" name="user_id" value="<?php echo (int) $m['user_id']; ?>"><input type="hidden" name="active" value="<?php echo $m['status'] === 'active' ? '' : '1'; ?>">
              <button type="submit" class="<?php echo btn($m['status'] === 'active' ? 'small-danger' : 'small'); ?>"<?php echo $m['status'] === 'active' ? ' data-confirm="' . a(__('Isključiti pristup portalu?', 'crm-platforma')) . '"' : ''; ?>>
                <?php echo e($m['status'] === 'active' ? __('Isključi pristup', 'crm-platforma') : __('Uključi pristup', 'crm-platforma')); ?></button></form>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <?php foreach ($invitations as $i) : ?>
      <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 px-4 py-3 text-sm">
        <span><?php echo e($i['first_name'] . ' ' . $i['last_name'] . ' · ' . $i['email']); ?> — <?php echo $i['expired'] ? badge(__('Pozivnica je istekla', 'crm-platforma'), 'red') : e(sprintf(__('pozivnica važi do %s', 'crm-platforma'), format_datetime($i['expires_at']))); ?></span>
        <form method="post" action="<?php echo esc_url($here); ?>"><?php echo form_fields('revoke_invitation'); ?><input type="hidden" name="id" value="<?php echo (int) $i['id']; ?>"><button class="<?php echo btn('small-danger'); ?>"><?php echo e(__('Povuci', 'crm-platforma')); ?></button></form>
      </div>
    <?php endforeach; ?>
    <form method="post" action="<?php echo esc_url($here); ?>" class="space-y-3 border-t border-slate-200 p-4" novalidate>
      <?php echo form_fields('invite_client'); ?>
      <?php if ($invite) : echo alert($invite['mailed'] ? 'success' : 'warning', $invite['mailed'] ? __('Pozivnica je poslata emailom', 'crm-platforma') : __('Pozivnica je kreirana, ali email nije poslat', 'crm-platforma'),
          '<p>' . e(__('Link možete i sami proslediti klijentu (važi 7 dana, jednokratan):', 'crm-platforma')) . '</p><p class="mt-1 font-mono text-xs break-all select-all" data-invite-link>' . e($invite['link']) . '</p>'); endif; ?>
      <p class="text-sm font-medium text-slate-700"><?php echo e(__('Pozovi osobu klijenta na portal', 'crm-platforma')); ?></p>
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <?php echo field(__('Ime', 'crm-platforma'), 'portal-first', input('first_name', $c['first_name'] ?? '', ['id' => 'portal-first', 'required' => true]), [], '', true); ?>
        <?php echo field(__('Prezime', 'crm-platforma'), 'portal-last', input('last_name', $c['last_name'] ?? '', ['id' => 'portal-last', 'required' => true]), [], '', true); ?>
        <?php echo field(__('Email', 'crm-platforma'), 'portal-email', input('email', $c['email'] ?? '', ['id' => 'portal-email', 'type' => 'email', 'required' => true]), [], '', true); ?>
      </div>
      <button type="submit" class="<?php echo btn('secondary'); ?>"><?php echo e(__('Pošalji pozivnicu za portal', 'crm-platforma')); ?></button>
    </form>
  </section>
</div>
