<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/** @var Ctx $ctx @var array $c @var string $tab @var ?string $revealed @var ?string $notice @var array $errors @var array $counts */
$id = (int) $c['id'];
$base = url("klijenti/$id");
$status_control = $ctx->can('edit')
    ? '<form method="post" data-status-form>' . form_fields('status') . '<label for="status" class="sr-only">' . e(__('Promena statusa', 'crm-platforma')) . '</label>'
        . select('status', client_status_labels(), $c['status'], ['class' => '!w-auto min-w-36', 'data-autosubmit' => true, 'data-confirm-value' => 'archived',
            'data-confirm' => __('Arhivirati klijenta? Neće se prikazivati u listama i izveštajima.', 'crm-platforma')])
        . '<noscript><button class="' . btn('small') . ' mt-1">' . e(__('Promeni', 'crm-platforma')) . '</button></noscript></form>'
    : client_status_badge($c['status']);
echo page_header($c['display_name'], client_type_labels()[$c['type']],
    $status_control . ($ctx->can('edit') ? '<a class="' . btn('secondary') . '" href="' . esc_url(url("klijenti/$id/izmena")) . '">' . e(__('Izmeni', 'crm-platforma')) . '</a>' : ''));
$pending = $counts['unread'] + $counts['submitted'];
echo tabs([
    ['osnovni', __('Osnovni podaci', 'crm-platforma'), $base],
    ['projekti', __('Projekti', 'crm-platforma'), url("klijenti/$id", ['tab' => 'projekti'])],
    ['zadaci', __('Zadaci', 'crm-platforma'), url("klijenti/$id", ['tab' => 'zadaci'])],
    ['komunikacija', __('Komunikacija i dokumenti', 'crm-platforma') . ($pending ? " ($pending)" : ''), url("klijenti/$id", ['tab' => 'komunikacija'])],
    ['aktivnosti', __('Aktivnosti', 'crm-platforma'), url("klijenti/$id", ['tab' => 'aktivnosti'])],
], $tab);
if ($notice) {
    echo '<div class="mb-4">' . alert('error', '', e($notice)) . '</div>';
}

if ($tab === 'osnovni') :
    $identity = [[__('Tip klijenta', 'crm-platforma'), e(client_type_labels()[$c['type']])]];
    if ($c['company_name'] !== null) {
        array_push($identity, [__('Naziv', 'crm-platforma'), e($c['company_name'])], [__('Matični broj', 'crm-platforma'), e($c['registration_number'])], [__('PIB', 'crm-platforma'), e($c['tax_number'])]);
    }
    if ($c['first_name'] !== null) {
        $identity[] = [__('Ime i prezime', 'crm-platforma'), e($c['first_name'] . ' ' . $c['last_name'])];
        if ($revealed !== null) {
            $jmbg = '<span class="font-mono">' . e($revealed) . '</span> <a class="text-xs text-brand-700 underline" href="' . esc_url($base) . '">' . e(__('Sakrij', 'crm-platforma')) . '</a>';
        } elseif ($c['has_jmbg']) {
            $jmbg = '<span class="inline-flex flex-wrap items-center gap-2"><span class="font-mono tracking-wider" aria-label="' . a(__('JMBG je sakriven', 'crm-platforma')) . '">•••••••••••••</span>'
                . ($ctx->can('sensitive') && jmbg_enabled() ? '<form method="post" class="inline">' . form_fields('reveal_jmbg') . '<button class="' . btn('small') . '">' . e(__('Prikaži', 'crm-platforma')) . '</button></form>' : '') . '</span>';
        } else {
            $jmbg = e(__('Nije upisan', 'crm-platforma'));
        }
        $identity[] = [__('JMBG', 'crm-platforma'), $jmbg];
    }
    if ($c['linked_person_id']) {
        $identity[] = [__('Povezano fizičko lice', 'crm-platforma'), '<a class="text-brand-700 hover:underline" href="' . esc_url(url('klijenti/' . $c['linked_person_id'])) . '">' . e($c['linked_person_name']) . '</a>'];
    } ?>
  <div class="space-y-4">
    <section class="<?php echo CARD; ?>"><?php echo card_header(__('Identitet', 'crm-platforma')); ?>
      <div class="p-4 sm:p-5"><?php echo definition_list($identity); ?>
        <?php if ($c['linked_clients']) : ?>
          <div class="mt-4 border-t border-slate-100 pt-3">
            <p class="text-xs font-medium tracking-wide text-slate-500 uppercase"><?php echo e(__('Povezana gazdinstva i radnje', 'crm-platforma')); ?></p>
            <ul class="mt-1 space-y-0.5 text-sm"><?php foreach ($c['linked_clients'] as $l) : ?>
              <li><a class="text-brand-700 hover:underline" href="<?php echo esc_url(url('klijenti/' . $l['id'])); ?>"><?php echo e($l['display_name']); ?></a> <span class="text-slate-500">(<?php echo e(client_type_labels()[$l['type']]); ?>)</span></li>
            <?php endforeach; ?></ul>
          </div>
        <?php endif; ?>
      </div>
    </section>
    <section class="<?php echo CARD; ?>"><?php echo card_header(__('Kontakt i poslovni odnos', 'crm-platforma')); ?>
      <div class="p-4 sm:p-5"><?php echo definition_list([
          [__('Telefon', 'crm-platforma'), e($c['phone'])], [__('Email', 'crm-platforma'), e($c['email'])], [__('Adresa', 'crm-platforma'), e($c['address'])],
          [__('Mesto', 'crm-platforma'), e($c['city'])], [__('Opština', 'crm-platforma'), e($c['municipality'])], [__('Delatnost', 'crm-platforma'), e($c['activity_name'])],
          [__('Odgovorna osoba', 'crm-platforma'), e($c['responsible_name'] ?: __('Nije dodeljeno', 'crm-platforma'))],
          [__('Datum prvog kontakta', 'crm-platforma'), e(format_date($c['first_contact_date']))],
          [__('Kreiran', 'crm-platforma'), e(format_datetime($c['created_at']))], [__('Poslednja izmena', 'crm-platforma'), e(format_datetime($c['updated_at']))],
      ]); ?>
        <?php if ($c['note']) : ?><div class="mt-4 border-t border-slate-100 pt-3"><p class="text-xs font-medium tracking-wide text-slate-500 uppercase"><?php echo e(__('Napomena', 'crm-platforma')); ?></p>
          <p class="mt-1 text-sm whitespace-pre-wrap text-slate-800"><?php echo e($c['note']); ?></p></div><?php endif; ?>
      </div>
    </section>
    <?php if ($c['bpg'] || $c['productions']) : ?>
      <section class="<?php echo CARD; ?>"><?php echo card_header(__('Poljoprivreda', 'crm-platforma')); ?>
        <div class="p-4 sm:p-5"><?php echo definition_list([
            [__('Broj poljoprivrednog gazdinstva', 'crm-platforma'), e($c['bpg'])],
            [__('Vrste proizvodnje', 'crm-platforma'), '<span class="flex flex-wrap gap-1.5">' . implode('', array_map(static fn($p) => badge($p['name'] . ($p['is_primary'] ? ' · primarna' : ''), $p['is_primary'] ? 'green' : 'neutral'), $c['productions'])) . '</span>'],
        ]); ?></div>
      </section>
    <?php endif; ?>
  </div>
<?php elseif ($tab === 'projekti') : ?>
  <section class="<?php echo CARD; ?>">
    <?php echo card_header(__('Projekti', 'crm-platforma'), sprintf(__('%d ukupno', 'crm-platforma'), count($collaborations)),
        $ctx->can('create') ? '<a class="' . btn('primary') . '" href="' . esc_url(url('projekti/novi', ['klijent' => $id])) . '">+ ' . e(__('Novi projekat', 'crm-platforma')) . '</a>' : '');
    echo $collaborations ? data_table(__('Projekti klijenta', 'crm-platforma'), [
        ['title', __('Projekat', 'crm-platforma'), 'link:projekti/{id}'], ['service_name', __('Usluga', 'crm-platforma'), 'text'],
        ['status', __('Status', 'crm-platforma'), 'collab_status'], ['start_date', __('Početak', 'crm-platforma'), 'date'],
        ['planned_end_date', __('Planirani završetak', 'crm-platforma'), 'date'], ['contract_value', __('Ugovorena vrednost', 'crm-platforma'), 'money'],
        ['responsible_name', __('Odgovorna osoba', 'crm-platforma'), 'text'],
    ], $collaborations) : empty_state(__('Klijent još nema projekata', 'crm-platforma'), __('Projekat povezuje klijenta sa uslugom iz kataloga i prati njen status; klijent ga vidi na svom portalu.', 'crm-platforma')); ?>
  </section>
<?php elseif ($tab === 'zadaci') : ?>
  <section class="<?php echo CARD; ?>">
    <?php echo card_header(__('Zadaci', 'crm-platforma'), sprintf(__('%d ukupno', 'crm-platforma'), count($tasks)),
        '<a class="' . btn('primary') . '" href="' . esc_url(url('zadaci/novi', ['klijent' => $id])) . '">+ ' . e(__('Novi zadatak', 'crm-platforma')) . '</a>');
    echo $tasks ? view('partials/task-table', ['ctx' => $ctx, 'rows' => $tasks, 'show_client' => false]) : empty_state(__('Nema zadataka za ovog klijenta', 'crm-platforma')); ?>
  </section>
<?php elseif ($tab === 'komunikacija') :
    echo view('partials/client-communication', ['ctx' => $ctx, 'c' => $c, 'messages' => $messages, 'requests' => $requests, 'documents' => $documents,
        'accounts' => $accounts, 'invitations' => $invitations, 'projects' => $projects, 'invite' => $invite, 'errors' => $errors]); ?>
<?php elseif ($tab === 'aktivnosti') : ?>
  <section class="<?php echo CARD; ?>">
    <?php echo card_header(__('Istorija aktivnosti', 'crm-platforma'), sprintf(__('%d zapisa', 'crm-platforma'), $audit['total']));
    if ($audit['rows']) : ?>
      <div class="overflow-x-auto"><table class="w-full min-w-max border-collapse text-left text-sm">
        <thead><tr><th class="<?php echo TH; ?>"><?php echo e(__('Datum i vreme', 'crm-platforma')); ?></th><th class="<?php echo TH; ?>"><?php echo e(__('Korisnik', 'crm-platforma')); ?></th><th class="<?php echo TH; ?>"><?php echo e(__('Aktivnost', 'crm-platforma')); ?></th></tr></thead>
        <tbody><?php foreach ($audit['rows'] as $r) : ?><tr>
          <td class="<?php echo TD; ?> whitespace-nowrap"><?php echo e(format_datetime($r['created_at'])); ?></td>
          <td class="<?php echo TD; ?> whitespace-nowrap"><?php echo e($r['user_name'] ?: '—'); ?></td>
          <td class="<?php echo TD; ?> max-w-xl whitespace-normal"><?php echo e($r['summary']); ?></td></tr><?php endforeach; ?></tbody>
      </table></div>
    <?php else : echo empty_state(__('Nema zabeleženih aktivnosti', 'crm-platforma')); endif; ?>
  </section>
<?php endif;
