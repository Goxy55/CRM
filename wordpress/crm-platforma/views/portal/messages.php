<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/** Portal klijenta: poruke. @var Ctx $ctx @var ?string $notice @var array $errors @var string $body @var array $messages @var array $projects */
echo page_header(__('Poruke', 'crm-platforma'), __('Pitanja i poruke za firmu, umesto emaila. Na odgovor vas obaveštavamo emailom.', 'crm-platforma'));
if ($notice) : ?><div class="mb-4"><?php echo alert('error', '', e($notice)); ?></div><?php endif; ?>
<section class="<?php echo CARD; ?>">
  <?php echo view('partials/messages', ['ctx' => $ctx, 'messages' => $messages, 'projects' => $projects, 'action' => url('poruke'), 'body' => $body, 'errors' => $errors]); ?>
</section>
