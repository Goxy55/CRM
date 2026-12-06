<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/** @var string $title @var string $content */
$settings = get_settings();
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
<main class="flex min-h-dvh items-center justify-center px-4 py-10">
  <div class="w-full max-w-sm">
    <div class="mb-6 flex items-center justify-center gap-2.5">
      <?php if ($settings['logo_url']) : ?><img src="<?php echo esc_url($settings['logo_url']); ?>" alt="" class="h-9 w-9 rounded object-contain"><?php endif; ?>
      <p class="text-xl font-semibold tracking-tight text-brand-700"><?php echo e($settings['name']); ?></p>
    </div>
    <div class="rounded-lg border border-slate-200 bg-white p-6 shadow-xs"><?php echo $content; ?></div>
  </div>
</main>
</body>
</html>
