<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/** @var Ctx $ctx @var string $tab @var ?string $notice @var array $errors @var int $request_count */
echo page_header(__('Administracija', 'crm-platforma'), get_settings()['name']);
echo tabs([
    ['korisnici', $request_count ? sprintf(__('Korisnici (%d)', 'crm-platforma'), $request_count) : __('Korisnici', 'crm-platforma'), url('administracija')],
    ['usluge', __('Katalog usluga', 'crm-platforma'), url('administracija', ['tab' => 'usluge'])],
    ['sifarnici', __('Šifarnici', 'crm-platforma'), url('administracija', ['tab' => 'sifarnici'])],
    ['aktivnosti', __('Evidencija aktivnosti', 'crm-platforma'), url('administracija', ['tab' => 'aktivnosti'])],
], $tab);
if ($notice) : ?><div class="mb-4"><?php echo alert('error', '', e($notice)); ?></div><?php endif;
$default_access = ['role' => 'user', 'can_export' => 0, 'can_view_sensitive' => 0];

if ($tab === 'korisnici') : ?>
  <div class="space-y-4">
    <?php if ($requests) : ?>
      <section class="<?php echo CARD; ?>">
        <?php echo card_header(sprintf(__('Zahtevi za pristup (%d)', 'crm-platforma'), count($requests)), __('Osobe koje su se prijavile preko linka. Do odobrenja nemaju pristup nijednom podatku.', 'crm-platforma')); ?>
        <ul class="divide-y divide-slate-200">
          <?php foreach ($requests as $r) : ?>
            <li class="space-y-3 p-4" data-request="<?php echo a($r['email']); ?>">
              <div><p class="font-medium"><?php echo e($r['name']); ?></p><p class="text-sm text-slate-600"><?php echo e($r['email'] . ' · ' . __('zahtev poslat', 'crm-platforma') . ' ' . format_datetime($r['created_at'])); ?></p></div>
              <form method="post" class="space-y-3">
                <?php echo form_fields('approve'); ?><input type="hidden" name="user_id" value="<?php echo (int) $r['user_id']; ?>">
                <?php echo view('partials/access-fields', ['prefix' => 'req-' . $r['user_id'], 'value' => $default_access]); ?>
                <div class="flex flex-wrap gap-2">
                  <button type="submit" class="<?php echo btn('primary'); ?>"><?php echo e(__('Odobri', 'crm-platforma')); ?></button>
                  <button type="submit" name="crm_action" value="reject" class="<?php echo btn('danger'); ?>" data-confirm="<?php echo a(sprintf(__('Odbiti zahtev: %s?', 'crm-platforma'), $r['name'])); ?>"><?php echo e(__('Odbij', 'crm-platforma')); ?></button>
                </div>
              </form>
            </li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endif; ?>

    <section class="<?php echo CARD; ?>">
      <?php echo card_header(__('Link za prijavu', 'crm-platforma'), __('Ko ima ovaj link može da napravi nalog i zatraži pristup. Pristup dobija tek kada ga odobrite.', 'crm-platforma')); ?>
      <div class="space-y-3 p-4">
        <?php if ($signup_link) : ?>
          <p class="rounded-md border border-slate-200 bg-slate-50 px-3 py-2 font-mono text-xs break-all select-all" data-signup-link><?php echo e($signup_link); ?></p>
          <div class="flex flex-wrap gap-2">
            <button type="button" class="<?php echo btn('secondary'); ?>" data-copy="<?php echo a($signup_link); ?>"><?php echo e(__('Kopiraj link', 'crm-platforma')); ?></button>
            <form method="post" data-confirm="<?php echo a(__('Napraviti novi link? Prethodni link odmah prestaje da važi.', 'crm-platforma')); ?>"><?php echo form_fields('signup_link'); ?><input type="hidden" name="mode" value="regenerate">
              <button type="submit" class="<?php echo btn('secondary'); ?>"><?php echo e(__('Novi link', 'crm-platforma')); ?></button></form>
            <form method="post"><?php echo form_fields('signup_link'); ?><input type="hidden" name="mode" value="disable">
              <button type="submit" class="<?php echo btn('danger'); ?>"><?php echo e(__('Isključi link za prijavu', 'crm-platforma')); ?></button></form>
          </div>
        <?php else : ?>
          <p class="text-sm text-slate-600"><?php echo e(__('Link je isključen. Novi korisnici mogu da dobiju pristup samo pozivnicom.', 'crm-platforma')); ?></p>
          <form method="post"><?php echo form_fields('signup_link'); ?><input type="hidden" name="mode" value="enable">
            <button type="submit" class="<?php echo btn('primary'); ?>"><?php echo e(__('Uključi link za prijavu', 'crm-platforma')); ?></button></form>
        <?php endif; ?>
      </div>
    </section>

    <section class="<?php echo CARD; ?>">
      <?php echo card_header(__('Zaposleni', 'crm-platforma'), __('Master je svaki administrator sajta. Supervizor vidi sve i dodeljuje zadatke; korisnik vidi samo svoje klijente, projekte i zadatke.', 'crm-platforma')); ?>
      <div class="overflow-x-auto"><table class="w-full min-w-max border-collapse text-left text-sm">
        <thead><tr><?php foreach ([__('Korisnik', 'crm-platforma'), __('Uloga', 'crm-platforma'), __('Dozvole', 'crm-platforma'), __('Status', 'crm-platforma'), __('Poslednja prijava', 'crm-platforma'), __('Akcije', 'crm-platforma')] as $h) : ?><th class="<?php echo TH; ?>"><?php echo e($h); ?></th><?php endforeach; ?></tr></thead>
        <tbody>
          <?php foreach ($members as $m) :
              $granted = array_filter(permission_labels(), static fn($label, $p) => ($m['role'] === 'master' && $p === 'can_export') || $m[$p], ARRAY_FILTER_USE_BOTH); ?>
            <tr data-member="<?php echo a($m['email']); ?>">
              <td class="<?php echo TD; ?>"><div class="font-medium"><?php echo e($m['name'] . ((int) $m['user_id'] === $ctx->user_id ? ' ' . __('(vi)', 'crm-platforma') : '')); ?></div><div class="text-xs text-slate-500"><?php echo e($m['email']); ?></div></td>
              <td class="<?php echo TD; ?>"><?php echo e(role_labels()[$m['role']]); ?></td>
              <td class="<?php echo TD; ?> max-w-xs whitespace-normal"><span class="flex flex-wrap gap-1"><?php echo implode('', array_map(static fn($l) => badge($l), $granted)); ?></span></td>
              <td class="<?php echo TD; ?>"><?php echo badge($m['status'] === 'active' ? __('Aktivan', 'crm-platforma') : __('Deaktiviran', 'crm-platforma'), $m['status'] === 'active' ? 'green' : 'slate'); ?></td>
              <td class="<?php echo TD; ?> whitespace-nowrap"><?php echo e(format_datetime($m['last_login'])); ?></td>
              <td class="<?php echo TD; ?>">
                <details class="group">
                  <summary class="<?php echo btn('small'); ?> list-none"><?php echo e(__('Izmeni pristup', 'crm-platforma')); ?></summary>
                  <form method="post" class="mt-3 w-[min(36rem,80vw)] space-y-3 rounded-md border border-slate-200 bg-slate-50 p-3"
                    data-confirm-select="status" data-confirm-value="inactive" data-confirm="<?php echo a(__('Deaktivirati korisnika? Izgubiće pristup CRM-u.', 'crm-platforma')); ?>">
                    <?php echo form_fields('update_member'); ?><input type="hidden" name="user_id" value="<?php echo (int) $m['user_id']; ?>">
                    <?php echo view('partials/access-fields', ['prefix' => 'm-' . $m['user_id'], 'value' => $m]); ?>
                    <?php if ($m['role'] !== 'master') : echo field(__('Status naloga', 'crm-platforma'), 'm-status-' . $m['user_id'], select('status', ['active' => __('Aktivan', 'crm-platforma'), 'inactive' => __('Deaktiviran', 'crm-platforma')], $m['status'], ['id' => 'm-status-' . $m['user_id'], 'class' => 'sm:max-w-48'])); endif; ?>
                    <button type="submit" class="<?php echo btn('primary'); ?>"><?php echo e(__('Sačuvaj', 'crm-platforma')); ?></button>
                  </form>
                </details>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </section>

    <section class="<?php echo CARD; ?>">
      <?php echo card_header(__('Pozovi zaposlenog', 'crm-platforma'), __('Dobija link na kojem sam postavlja lozinku. Klijente pozivate sa kartice klijenta (Komunikacija).', 'crm-platforma')); ?>
      <form method="post" class="space-y-3 p-4" novalidate>
        <?php echo form_fields('invite'); ?>
        <?php if ($invite) : echo alert($invite['mailed'] ? 'success' : 'warning', $invite['mailed'] ? __('Pozivnica je poslata emailom', 'crm-platforma') : __('Pozivnica je kreirana, ali email nije poslat', 'crm-platforma'),
            '<p>' . e($invite['mailed'] ? __('Link možete i sami proslediti:', 'crm-platforma') : __('Prosledite korisniku ovaj link bezbednim kanalom:', 'crm-platforma')) . '</p><p class="mt-1 font-mono text-xs break-all select-all" data-invite-link>' . e($invite['link']) . '</p><p class="mt-1 text-xs">' . e(__('Link važi 7 dana i može se iskoristiti jednom.', 'crm-platforma')) . '</p>'); endif; ?>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
          <?php echo field(__('Ime', 'crm-platforma'), 'invite-first', input('first_name', '', ['id' => 'invite-first', 'required' => true]), [], '', true); ?>
          <?php echo field(__('Prezime', 'crm-platforma'), 'invite-last', input('last_name', '', ['id' => 'invite-last', 'required' => true]), [], '', true); ?>
          <?php echo field(__('Email', 'crm-platforma'), 'invite-email', input('email', '', ['id' => 'invite-email', 'type' => 'email', 'required' => true]), [], '', true); ?>
        </div>
        <?php echo view('partials/access-fields', ['prefix' => 'invite', 'value' => $default_access]); ?>
        <button type="submit" class="<?php echo btn('primary'); ?>"><?php echo e(__('Pošalji pozivnicu', 'crm-platforma')); ?></button>
      </form>
      <?php if ($invitations) : ?>
        <div class="overflow-x-auto border-t border-slate-200"><table class="w-full min-w-max border-collapse text-left text-sm">
          <thead><tr><th class="<?php echo TH; ?>"><?php echo e(__('Pozivnice na čekanju', 'crm-platforma')); ?></th><th class="<?php echo TH; ?>"><?php echo e(__('Uloga', 'crm-platforma')); ?></th><th class="<?php echo TH; ?>"><?php echo e(__('Važi do', 'crm-platforma')); ?></th><th class="<?php echo TH; ?>"><?php echo e(__('Akcije', 'crm-platforma')); ?></th></tr></thead>
          <tbody><?php foreach ($invitations as $i) : ?><tr>
            <td class="<?php echo TD; ?>"><?php echo e($i['first_name'] . ' ' . $i['last_name']); ?> <span class="text-slate-500">· <?php echo e($i['email']); ?></span></td>
            <td class="<?php echo TD; ?>"><?php echo e(role_labels()[$i['role']]); ?></td>
            <td class="<?php echo TD; ?>"><?php echo $i['expired'] ? badge(__('Istekla', 'crm-platforma'), 'red') : e(format_datetime($i['expires_at'])); ?></td>
            <td class="<?php echo TD; ?>"><form method="post"><?php echo form_fields('revoke_invitation'); ?><input type="hidden" name="id" value="<?php echo (int) $i['id']; ?>"><button class="<?php echo btn('small-danger'); ?>"><?php echo e(__('Povuci', 'crm-platforma')); ?></button></form></td>
          </tr><?php endforeach; ?></tbody>
        </table></div>
      <?php endif; ?>
    </section>
    <section class="<?php echo CARD; ?>" data-client-accounts>
      <?php echo card_header(__('Nalozi klijenata na portalu', 'crm-platforma'), __('Pristup se uključuje i isključuje na kartici klijenta, u odeljku Komunikacija.', 'crm-platforma'));
      if ($client_accounts) : ?>
        <div class="overflow-x-auto"><table class="w-full min-w-max border-collapse text-left text-sm">
          <thead><tr><?php foreach ([__('Osoba', 'crm-platforma'), __('Klijent', 'crm-platforma'), __('Status', 'crm-platforma'), __('Poslednja prijava', 'crm-platforma')] as $h) : ?><th class="<?php echo TH; ?>"><?php echo e($h); ?></th><?php endforeach; ?></tr></thead>
          <tbody><?php foreach ($client_accounts as $m) : ?><tr>
            <td class="<?php echo TD; ?>"><div class="font-medium"><?php echo e($m['name']); ?></div><div class="text-xs text-slate-500"><?php echo e($m['email']); ?></div></td>
            <td class="<?php echo TD; ?>"><a class="text-brand-700 hover:underline" href="<?php echo esc_url(url('klijenti/' . (int) $m['client_id'], ['tab' => 'komunikacija'])); ?>"><?php echo e($m['client_name']); ?></a></td>
            <td class="<?php echo TD; ?>"><?php echo badge($m['status'] === 'active' ? __('Aktivan', 'crm-platforma') : __('Isključen', 'crm-platforma'), $m['status'] === 'active' ? 'green' : 'slate'); ?></td>
            <td class="<?php echo TD; ?> whitespace-nowrap"><?php echo e(format_datetime($m['last_login'])); ?></td>
          </tr><?php endforeach; ?></tbody>
        </table></div>
      <?php else : echo empty_state(__('Nijedan klijent još nema pristup portalu', 'crm-platforma')); endif; ?>
    </section>
  </div>

<?php elseif ($tab === 'usluge') : ?>
  <section class="<?php echo CARD; ?>">
    <?php echo card_header(__('Katalog usluga', 'crm-platforma'), __('Usluge se ne brišu: deaktivirana usluga ostaje na postojećim projektima, ali se ne nudi za nove.', 'crm-platforma')); ?>
    <details class="border-b border-slate-200 px-4 py-3" <?php echo $errors ? 'open' : ''; ?>>
      <summary class="<?php echo btn('primary'); ?> list-none"><?php echo e(__('Dodaj uslugu', 'crm-platforma')); ?></summary>
      <form method="post" class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
        <?php echo form_fields('save_service'); ?>
        <?php echo field(__('Naziv usluge', 'crm-platforma'), 'service-name', input('name', '', ['id' => 'service-name', 'required' => true]), [], '', true); ?>
        <?php echo field(__('Kategorija', 'crm-platforma'), 'service-category', input('category', '', ['id' => 'service-category'])); ?>
        <?php echo field(__('Opis', 'crm-platforma'), 'service-description', textarea('description', '', ['id' => 'service-description', 'rows' => 2]), [], '', false, 'sm:col-span-2'); ?>
        <div class="sm:col-span-2"><button type="submit" class="<?php echo btn('primary'); ?>"><?php echo e(__('Sačuvaj', 'crm-platforma')); ?></button></div>
      </form>
    </details>
    <?php if ($services) : ?>
      <div class="overflow-x-auto"><table class="w-full min-w-max border-collapse text-left text-sm">
        <thead><tr><th class="<?php echo TH; ?>"><?php echo e(__('Usluga', 'crm-platforma')); ?></th><th class="<?php echo TH; ?>"><?php echo e(__('Kategorija', 'crm-platforma')); ?></th><th class="<?php echo TH; ?> text-right"><?php echo e(__('Projekata', 'crm-platforma')); ?></th><th class="<?php echo TH; ?>"><?php echo e(__('Status', 'crm-platforma')); ?></th><th class="<?php echo TH; ?>"><?php echo e(__('Akcije', 'crm-platforma')); ?></th></tr></thead>
        <tbody><?php foreach ($services as $s) : ?>
          <tr data-service="<?php echo a($s['name']); ?>">
            <td class="<?php echo TD; ?> max-w-md whitespace-normal"><div class="font-medium"><?php echo e($s['name']); ?></div><?php if ($s['description']) : ?><div class="text-xs text-slate-500"><?php echo e($s['description']); ?></div><?php endif; ?></td>
            <td class="<?php echo TD; ?>"><?php echo e($s['category'] ?: '—'); ?></td>
            <td class="<?php echo TD; ?> text-right tabular-nums"><?php echo (int) $s['collaborations']; ?></td>
            <td class="<?php echo TD; ?>"><?php echo badge($s['active'] ? __('Aktivna', 'crm-platforma') : __('Deaktivirana', 'crm-platforma'), $s['active'] ? 'green' : 'slate'); ?></td>
            <td class="<?php echo TD; ?>"><div class="flex flex-wrap items-start gap-2">
              <details><summary class="<?php echo btn('small'); ?> list-none"><?php echo e(__('Izmeni', 'crm-platforma')); ?></summary>
                <form method="post" class="mt-2 w-[min(28rem,80vw)] space-y-2 rounded-md border border-slate-200 bg-slate-50 p-3">
                  <?php echo form_fields('save_service'); ?><input type="hidden" name="id" value="<?php echo (int) $s['id']; ?>">
                  <?php echo field(__('Naziv usluge', 'crm-platforma'), 'sn-' . $s['id'], input('name', $s['name'], ['id' => 'sn-' . $s['id'], 'required' => true])); ?>
                  <?php echo field(__('Kategorija', 'crm-platforma'), 'sc-' . $s['id'], input('category', $s['category'], ['id' => 'sc-' . $s['id']])); ?>
                  <?php echo field(__('Opis', 'crm-platforma'), 'sd-' . $s['id'], textarea('description', $s['description'], ['id' => 'sd-' . $s['id'], 'rows' => 2])); ?>
                  <button type="submit" class="<?php echo btn('primary'); ?>"><?php echo e(__('Sačuvaj', 'crm-platforma')); ?></button>
                </form></details>
              <form method="post"><?php echo form_fields('service_active'); ?><input type="hidden" name="id" value="<?php echo (int) $s['id']; ?>"><input type="hidden" name="active" value="<?php echo $s['active'] ? '' : '1'; ?>">
                <button type="submit" class="<?php echo btn($s['active'] ? 'small-danger' : 'small'); ?>"><?php echo e($s['active'] ? __('Deaktiviraj', 'crm-platforma') : __('Aktiviraj', 'crm-platforma')); ?></button></form>
            </div></td>
          </tr>
        <?php endforeach; ?></tbody>
      </table></div>
    <?php else : echo empty_state(__('Katalog je prazan', 'crm-platforma'), __('Dodajte usluge koje firma pruža; projekti se vezuju za njih.', 'crm-platforma')); endif; ?>
  </section>

<?php elseif ($tab === 'sifarnici') : ?>
  <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
    <?php foreach ([['activity', __('Delatnosti', 'crm-platforma'), __('Nudi se pri unosu klijenta.', 'crm-platforma'), $activities],
        ['production', __('Vrste poljoprivredne proizvodnje', 'crm-platforma'), __('Klijent može imati više vrsta.', 'crm-platforma'), $productions]] as [$kind, $title, $desc, $items]) : ?>
      <section class="<?php echo CARD; ?>">
        <?php echo card_header($title, $desc); ?>
        <ul class="divide-y divide-slate-100">
          <?php foreach ($items as $item) : ?>
            <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2">
              <span class="text-sm"><?php echo e($item['name']); ?> <?php echo $item['active'] ? '' : badge(__('Deaktivirano', 'crm-platforma'), 'slate'); ?></span>
              <span class="flex flex-wrap items-start gap-2">
                <details><summary class="<?php echo btn('small'); ?> list-none"><?php echo e(__('Preimenuj', 'crm-platforma')); ?></summary>
                  <form method="post" class="mt-2 flex gap-2"><?php echo form_fields('save_lookup'); ?><input type="hidden" name="kind" value="<?php echo a($kind); ?>"><input type="hidden" name="id" value="<?php echo (int) $item['id']; ?>">
                    <label class="sr-only" for="l-<?php echo a($kind . $item['id']); ?>"><?php echo e(__('Naziv', 'crm-platforma')); ?></label><?php echo input('name', $item['name'], ['id' => 'l-' . $kind . $item['id'], 'required' => true]); ?>
                    <button class="<?php echo btn('primary'); ?>"><?php echo e(__('Sačuvaj', 'crm-platforma')); ?></button></form></details>
                <form method="post"><?php echo form_fields('lookup_active'); ?><input type="hidden" name="kind" value="<?php echo a($kind); ?>"><input type="hidden" name="id" value="<?php echo (int) $item['id']; ?>"><input type="hidden" name="active" value="<?php echo $item['active'] ? '0' : '1'; ?>">
                  <button class="<?php echo btn('small'); ?>"><?php echo e($item['active'] ? __('Deaktiviraj', 'crm-platforma') : __('Aktiviraj', 'crm-platforma')); ?></button></form>
              </span>
            </li>
          <?php endforeach; ?>
        </ul>
        <form method="post" class="flex gap-2 border-t border-slate-200 p-4"><?php echo form_fields('save_lookup'); ?><input type="hidden" name="kind" value="<?php echo a($kind); ?>">
          <label class="sr-only" for="new-<?php echo a($kind); ?>"><?php echo e(sprintf(__('Nova stavka: %s', 'crm-platforma'), $title)); ?></label>
          <?php echo input('name', '', ['id' => 'new-' . $kind, 'placeholder' => __('Nova stavka', 'crm-platforma'), 'required' => true]); ?>
          <button class="<?php echo btn('primary'); ?>"><?php echo e(__('Dodaj', 'crm-platforma')); ?></button></form>
      </section>
    <?php endforeach; ?>
  </div>

<?php else : ?>
  <section class="<?php echo CARD; ?>">
    <?php echo card_header(__('Evidencija aktivnosti', 'crm-platforma'), __('Izmene podataka, promene ovlašćenja, izvozi i pristup osetljivim podacima. Zapisi se ne mogu menjati.', 'crm-platforma'));
    if ($audit['rows']) : ?>
      <div class="overflow-x-auto"><table class="w-full min-w-max border-collapse text-left text-sm">
        <thead><tr><th class="<?php echo TH; ?>"><?php echo e(__('Datum i vreme', 'crm-platforma')); ?></th><th class="<?php echo TH; ?>"><?php echo e(__('Korisnik', 'crm-platforma')); ?></th><th class="<?php echo TH; ?>"><?php echo e(__('Aktivnost', 'crm-platforma')); ?></th><th class="<?php echo TH; ?>"><?php echo e(__('Klijent', 'crm-platforma')); ?></th></tr></thead>
        <tbody><?php foreach ($audit['rows'] as $r) : ?><tr>
          <td class="<?php echo TD; ?> whitespace-nowrap"><?php echo e(format_datetime($r['created_at'])); ?></td>
          <td class="<?php echo TD; ?> whitespace-nowrap"><?php echo e($r['user_name'] ?: '—'); ?></td>
          <td class="<?php echo TD; ?> max-w-xl whitespace-normal"><?php echo e($r['summary']); ?></td>
          <td class="<?php echo TD; ?>"><?php echo $r['client_id'] && $r['client_name'] ? '<a class="text-brand-700 hover:underline" href="' . esc_url(url('klijenti/' . $r['client_id'])) . '">' . e($r['client_name']) . '</a>' : '—'; ?></td>
        </tr><?php endforeach; ?></tbody>
      </table></div>
      <?php echo pagination($page, 50, $audit['total'], static fn($p) => url('administracija', ['tab' => 'aktivnosti', 'page' => $p]));
    else : echo empty_state(__('Nema zabeleženih aktivnosti', 'crm-platforma')); endif; ?>
  </section>
<?php endif;
