<!doctype html>
<html lang="en" data-theme="light"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#101828">
<title><?=e($title)?> · NEXORA Workforce</title>
<link rel="icon" href="/assets/mark.svg" type="image/svg+xml"><link rel="stylesheet" href="/assets/app.css"><script src="/assets/app.js" defer></script></head>
<body class="guest-body">
<div class="guest-shell">
<aside class="guest-brand">
  <div class="guest-brand-inner"><a href="/login" class="brand"><img src="/assets/mark.svg" width="41" height="41" alt=""><span><strong>NEXORA</strong><small>WORKFORCE</small></span></a>
  <div class="guest-statement"><div class="guest-rule"></div><h1>Manage People.<br>Simplify Business.</h1><p>Workforce, attendance, payroll and billing in one workspace.</p></div>
  <span class="guest-credit">Developed by Deepak S</span></div>
</aside>
<main class="guest-main"><div class="guest-panel">
  <?php if($flash):?><div class="notice success" role="status"><?=icon('circle-check')?><?=e($flash[1])?></div><?php endif;?>
  <?php view_file($content,$payload); ?>
</div></main>
</div>
</body></html>
