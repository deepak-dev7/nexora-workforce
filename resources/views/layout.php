<?php
$t = $access->tenant;
$nav = [
    'Workspace'=>[['overview','Overview','layout-dashboard','/','workspace'],['notifications','Notifications','bell','/notifications','workspace']],
    'Workforce'=>[
        ['employees','Employees','users-round','/employees','workforce.read'],['departments','Departments','building-2','/departments','workforce.read'],
        ['attendance','Attendance','fingerprint','/attendance','personal'],['shifts','Shift management','clock-3','/shifts','attendance.read'],
        ['leave','Leave management','calendar-check','/leave','personal'],['holidays','Holidays','calendar-heart','/holidays','workspace'],
    ],
    'Finance'=>[
        ['payroll','Payroll','banknote','/payroll','payroll.read'],['salary','Salary structures','layers-3','/salary','salary.write'],
        ['payslips','Payslips','file-text','/payslips','personal'],['invoices','Invoices','receipt-text','/invoices','billing.write'],
        ['quotations','Quotations','clipboard-list','/quotations','billing.write'],['customers','Customers','contact-round','/customers','billing.write'],
        ['expenses','Expenses','wallet','/expenses','expenses.write'],['payments','Payments','credit-card','/payments','billing.write'],
    ],
    'Intelligence'=>[['reports','Reports','chart-no-axes-combined','/reports','reports'],['analytics','Analytics','chart-pie','/analytics','reports'],['calendar','Calendar','calendar-days','/calendar','workspace']],
    'Administration'=>[
        ['users','Users and permissions','shield-user','/users','admin.manage'],['audit','Audit logs','scroll-text','/audit','audit.read'],
        ['settings','Organization settings','settings','/settings','admin.manage'],['backups','Backup and restore','database-backup','/backups','backup.manage'],
    ],
];
$allowed = static fn($permission) => $permission === 'reports'
    ? (bool) (new Nexora\Services\Insights($access))->available()
    : $access->can($permission);
$theme = $app->user['theme'];
$profileInitials = initials($app->user['name']);
$orgInitials = initials($t->org['name']);
?><!doctype html>
<html lang="en" data-theme="<?=e($theme)?>">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="<?=e(csrf())?>">
<meta name="theme-color" content="#101828">
<title><?=e($title)?> · NEXORA Workforce</title>
<link rel="icon" href="/assets/mark.svg" type="image/svg+xml">
<link rel="stylesheet" href="/assets/app.css">
<script src="/assets/chart.js" defer></script><script src="/assets/app.js" defer></script>
</head>
<body>
<a class="skip-link" href="#main">Skip to main content</a>
<div class="workspace-shell">
<aside id="sidebar" class="sidebar" aria-label="Main sidebar">
    <div class="sidebar-head"><a class="brand" href="/" aria-label="Nexora Workforce home"><img src="/assets/mark.svg" width="34" height="34" alt=""><span><strong>NEXORA</strong><small>WORKFORCE</small></span></a><button type="button" class="icon-btn sidebar-toggle" data-sidebar title="Toggle sidebar" aria-label="Toggle sidebar"><?=icon('panel-left-close')?></button></div>
    <div class="sidebar-scroll">
    <?php foreach ($nav as $group=>$items): $items = array_filter($items,static fn($item)=>$allowed($item[4])); if (!$items) { continue; } ?>
      <div class="nav-section"><h2><?=e($group)?></h2><nav aria-label="<?=e($group)?>">
      <?php foreach ($items as [$key,$label,$glyph,$href]): $active = $section === $key || ($section==='designations' && $key==='departments') || ($section==='leave-types' && $key==='leave') || ($section==='expense-categories' && $key==='expenses'); ?>
        <a class="nav-link<?=$active?' active':''?>" <?= $active?'aria-current="page"':'' ?> href="<?=e($href)?>" title="<?=e($label)?>"><?=icon($glyph)?><span><?=e($label === 'Employees' && $access->role() === 'supervisor' ? 'My team' : $label)?></span><?php if ($key === 'notifications' && $unread): ?><b class="nav-count"><?=e(min($unread,99))?></b><?php endif; ?></a>
      <?php endforeach; ?>
      </nav></div>
    <?php endforeach; ?>
    </div>
    <div class="sidebar-foot"><a class="sidebar-account" href="/account"><span class="avatar avatar-user"><?=e($profileInitials)?></span><span><strong><?=e($app->user['name'])?></strong><small><?=e(Nexora\Policies\Access::ROLES[$access->role()])?></small></span><?=icon('chevrons-up-down')?></a></div>
</aside>
<button type="button" class="mobile-shade" data-sidebar aria-label="Close menu"></button>
<div class="workspace">
<header class="topbar">
  <div class="topbar-left">
    <button class="icon-btn mobile-menu" type="button" data-sidebar aria-label="Open menu" title="Open menu"><?=icon('panel-left')?></button>
    <button class="icon-btn desktop-expand" type="button" data-sidebar aria-label="Expand menu" title="Expand menu"><?=icon('panel-left')?></button>
    <?php if(count($app->memberships)>1): ?><details class="popover org-popover"><summary class="org-button"><?php else: ?><div class="org-button"><?php endif;?>
      <span class="org-avatar"><?=e($orgInitials)?></span><span class="org-label"><strong><?=e($t->org['name'])?></strong><?php if($t->org['is_demo']):?><small>Demo workspace</small><?php endif;?></span>
      <?php if(count($app->memberships)>1): ?><?=icon('chevron-down')?></summary><div class="popover-body"><p class="label">Switch organization</p><?php foreach($app->memberships as $member): ?><form method="post" action="/switch"><?=csrf_field()?><input type="hidden" name="organization_id" value="<?=e($member['organization_id'])?>"><button class="menu-item" type="submit"><?=icon('building-2')?><span><?=e($member['name'])?></span><?php if((int)$member['organization_id']===$t->id) echo icon('check');?></button></form><?php endforeach;?></div></details><?php else: ?></div><?php endif; ?>
    <span class="top-divider"></span>
    <div class="breadcrumbs" aria-label="Breadcrumb"><a href="/">Workspace</a><?=icon('chevron-right')?><span><?=e($section === 'overview' ? 'Overview' : ($section ? ucwords(str_replace('-',' ',$section)) : $title))?></span></div>
  </div>
  <div class="topbar-right">
    <?php if($access->can('workforce.read') || $access->can('billing.write')): ?><button class="global-search" type="button" data-open="search-dialog"><?=icon('search')?><span>Search workspace</span><kbd>Ctrl K</kbd></button><?php endif;?>
    <button class="icon-btn theme-button" type="button" data-theme-toggle aria-label="Toggle color theme" title="Toggle color theme"><?=icon('sun','theme-sun')?><?=icon('moon','theme-moon')?></button>
    <a class="icon-btn alert-button" href="/notifications" aria-label="Notifications<?= $unread ? ', ' . e($unread) . ' unread' : '' ?>" title="Notifications"><?=icon('bell')?><?php if($unread):?><i></i><?php endif;?></a>
    <details class="popover profile-popover"><summary class="icon-btn profile-button" aria-label="Account menu"><span class="avatar avatar-user"><?=e($profileInitials)?></span></summary>
      <div class="popover-body"><p class="label"><?=e($app->user['name'])?></p><a class="menu-item" href="/account"><?=icon('settings')?> Account settings</a><?php if($access->employeeId()):?><a class="menu-item" href="/profile"><?=icon('user-round')?> My employee profile</a><?php endif;?><form method="post" action="/logout"><?=csrf_field()?><button class="menu-item" type="submit"><?=icon('log-out')?> Sign out</button></form></div>
    </details>
  </div>
</header>
<main id="main" class="main-content" tabindex="-1">
    <?php view_file($content,$payload); ?>
</main>
<footer class="workspace-footer"><span>NEXORA Workforce</span><span>Developed by Deepak S</span></footer>
</div>
</div>
<?php if($flash): ?><div class="toast" role="status"><?=icon($flash[0]==='success'?'circle-check':'info')?><span><?=e($flash[1])?></span><button class="icon-btn" type="button" data-dismiss aria-label="Dismiss"><?=icon('x')?></button></div><?php endif;?>
<?php if($access->can('workforce.read') || $access->can('billing.write')): ?><dialog class="dialog search-dialog" id="search-dialog" aria-label="Search workspace">
    <div class="search-field"><?=icon('search')?><input id="workspace-search" type="search" maxlength="80" placeholder="Search employees, customers and invoices…" aria-label="Search workspace" autocomplete="off"><button class="icon-btn" type="button" data-close aria-label="Close search"><?=icon('x')?></button></div>
    <div id="search-results" class="search-results" aria-live="polite"><p>Enter at least two characters to search.</p></div>
</dialog><?php endif;?>
<dialog class="dialog" id="confirm-dialog" aria-labelledby="confirm-title"><div class="dialog-head"><h2 id="confirm-title">Confirm action</h2><button class="icon-btn" type="button" data-close aria-label="Close"><?=icon('x')?></button></div><p class="dialog-description" data-confirm-message></p><div class="dialog-actions"><button type="button" class="btn secondary" data-close>Cancel</button><button type="button" class="btn primary" data-confirm-accept>Confirm</button></div></dialog>
</body></html>
