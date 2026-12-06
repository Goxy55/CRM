<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/** @var Ctx $ctx @var string $title @var string $content @var ?array $flash @var array $settings @var int $requests @var ?array $portal */
$route = trim((string) get_query_var('crm_route'), '/');
$home = 'M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z';
$gear = 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z';
$count = static fn(string $label, int $n) => $n ? "$label ($n)" : $label;
$items = $ctx->is_client() ? [
    ['', __('Pregled', 'crm-platforma'), true, $home],
    ['zahtevi', $count(__('Dokumentacija', 'crm-platforma'), $portal['open_requests']), true, 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M12 18v-6M9 15l3-3 3 3'],
    ['poruke', $count(__('Poruke', 'crm-platforma'), $portal['unread']), true, 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z'],
    ['podesavanja', __('Moj nalog', 'crm-platforma'), true, $gear],
] : [
    ['', __('Početna', 'crm-platforma'), true, $home],
    ['klijenti', __('Klijenti', 'crm-platforma'), true, 'M16 20v-1a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v1M9.5 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7M21 20v-1a4 4 0 0 0-3-3.87M16 4.13a4 4 0 0 1 0 7.75'],
    ['projekti', __('Projekti', 'crm-platforma'), true, 'M4 7h16v12H4zM9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2'],
    ['zadaci', __('Zadaci', 'crm-platforma'), true, 'M9 11l3 3L22 4M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11'],
    ['tim', __('Tim', 'crm-platforma'), $ctx->sees_all(), 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21a8 8 0 0 1 16 0'],
    ['izvestaji', __('Izveštaji', 'crm-platforma'), true, 'M4 20V4M4 20h16M8 16v-5M12 16V8M16 16v-3'],
    ['administracija', $count(__('Administracija', 'crm-platforma'), $requests), $ctx->is_admin(), 'M12 3 4 6v6c0 4.5 3.4 8.3 8 9 4.6-.7 8-4.5 8-9V6z'],
    ['podesavanja', __('Podešavanja', 'crm-platforma'), true, $gear],
];
$first = explode('/', $route)[0];
$icon = static fn(string $d) => '<svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="' . a($d) . '"/></svg>';
$brand = '<div class="flex min-w-0 items-center gap-2.5">' . ($settings['logo_url']
    ? '<img src="' . esc_url($settings['logo_url']) . '" alt="" class="h-8 w-8 shrink-0 rounded object-contain">'
    : '<span aria-hidden="true" class="flex h-8 w-8 shrink-0 items-center justify-center rounded bg-brand-600 text-sm font-semibold text-white">' . e(mb_strtoupper(mb_substr($settings['name'], 0, 1))) . '</span>')
    . '<span class="truncate text-sm font-semibold text-slate-900">' . e($settings['name']) . '</span></div>';
?><!doctype html>
<html lang="sr-Latn">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo e($title . ' · ' . $settings['name']); ?></title>
<link rel="stylesheet" href="<?php echo esc_url(plugins_url('assets/crm.css', CRM_PLATFORMA_FILE) . '?ver=' . CRM_PLATFORMA_VERSION); ?>">
<script src="<?php echo esc_url(plugins_url('assets/crm.js', CRM_PLATFORMA_FILE) . '?ver=' . CRM_PLATFORMA_VERSION); ?>" defer></script>
</head>
<body class="bg-slate-50 text-slate-900 antialiased">
<div class="min-h-dvh lg:flex">
  <header class="sticky top-0 z-30 flex items-center justify-between gap-3 border-b border-slate-200 bg-white px-4 py-2.5 lg:hidden">
    <?php echo $brand; ?>
    <button type="button" data-menu-toggle aria-label="<?php echo a(__('Meni', 'crm-platforma')); ?>" aria-expanded="false" aria-controls="glavni-meni"
      class="flex h-10 w-10 shrink-0 cursor-pointer items-center justify-center rounded-md text-slate-700 hover:bg-slate-100">
      <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
    </button>
  </header>
  <aside id="glavni-meni" class="z-20 hidden w-full shrink-0 border-b border-slate-200 bg-white lg:sticky lg:top-0 lg:flex lg:h-dvh lg:w-60 lg:flex-col lg:border-r lg:border-b-0">
    <div class="hidden border-b border-slate-200 px-4 py-4 lg:block"><?php echo $brand; ?></div>
    <nav aria-label="<?php echo a(__('Glavna navigacija', 'crm-platforma')); ?>" class="flex-1 space-y-0.5 p-2">
      <?php foreach ($items as [$path, $label, $show, $d]) :
          if (!$show) {
              continue;
          }
          $active = $path === $first; ?>
        <a href="<?php echo esc_url(url($path)); ?>"<?php echo $active ? ' aria-current="page"' : ''; ?>
          class="flex min-h-10 items-center gap-2.5 rounded-md px-3 py-2 text-sm font-medium <?php echo $active ? 'bg-brand-50 text-brand-800' : 'text-slate-700 hover:bg-slate-100'; ?>">
          <?php echo $icon($d) . e($label); ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="border-t border-slate-200 p-3">
      <p class="truncate text-sm font-medium text-slate-900"><?php echo e($ctx->name); ?></p>
      <p class="text-xs text-slate-500"><?php echo e(role_labels()[$ctx->role]); ?></p>
      <form method="post" action="<?php echo esc_url(url('odjava')); ?>">
        <?php echo form_fields('logout'); ?>
        <button type="submit" class="mt-2 flex min-h-10 w-full cursor-pointer items-center gap-2 rounded-md px-2 py-2 text-sm text-slate-700 hover:bg-slate-100">
          <?php echo $icon('M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9'); ?><?php echo e(__('Odjavi se', 'crm-platforma')); ?></button>
      </form>
    </div>
  </aside>
  <main class="min-w-0 flex-1 px-4 py-5 sm:px-6 lg:px-8 lg:py-7">
    <div class="mx-auto max-w-6xl">
      <?php if ($flash) : ?><div class="mb-4" data-flash><?php echo alert($flash['tone'] === 'success' ? 'success' : 'error', '', e($flash['message'])); ?></div><?php endif; ?>
      <?php echo $content; ?>
    </div>
  </main>
</div>
</body>
</html>
