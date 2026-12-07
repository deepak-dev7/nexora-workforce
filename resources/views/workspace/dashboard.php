<?php
$hour = (int) substr($t->now(),11,2);
$greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$first = explode(' ',trim($userName))[0];
ob_start(); range_filter('/',$range,$from,$through); $filter = ob_get_clean();
page_heading('Workforce overview','Here’s what’s happening across your workspace.', $filter, date_label($today,'l, j F Y'));
$period = $from === $through ? short_date($from) : short_date($from) . ' – ' . short_date($through);
$money = $t->currency();
?>
<section class="overview-banner">
  <div class="banner-rule"></div>
  <div class="banner-content"><p><span class="banner-dot"></span><?=e($t->org['name'])?></p><h2><?=e($greeting . ', ' . $first)?>.</h2>
  <div class="banner-actions">
  <?php if($a->can('workforce.write')): ?><?=btn('/employees/new','Add employee','user-round-plus','banner-primary')?><?php endif;?>
  <?php if($a->can('billing.write')): ?><?=btn('/invoices/new','Create invoice','plus','banner-secondary')?><?php else: ?><?=btn('/attendance','View attendance','arrow-right','banner-secondary')?><?php endif;?>
  </div></div>
  <div class="banner-status"><div class="banner-progress" style="--progress:<?=e($stats['attendance_rate'])?>%"><?=icon('activity')?></div><div><strong><?=e($stats['attendance_rate'])?>%</strong><span>Attendance rate</span><small><?=e($period)?></small></div></div>
</section>
<div class="metric-grid dashboard-metrics">
    <?php metric($workforce?'Total employees':'Active profile',number_value($stats['employees']),'users-round','lavender','As of today',$workforce?'/employees':'/profile'); ?>
    <?php metric('Present today',number_value($stats['present']),'circle-check','mint','Present and half-day records','/attendance'); ?>
    <?php metric('Absent today',number_value($stats['absent']),'user-round-x','rose','Recorded absences','/attendance'); ?>
    <?php metric('On leave today',number_value($stats['leave']),'calendar-clock','amber','Approved paid or unpaid leave','/leave'); ?>
</div>
<div class="dashboard-columns">
<section class="panel attendance-panel">
 <div class="panel-head"><div><h2>Attendance trend</h2><p>Daily presence and recorded absences</p></div><?=btn('/attendance','Register','arrow-up-right','compact secondary')?></div>
 <div class="chart-legend"><span><i class="dot purple"></i>Present</span><span><i class="dot salmon"></i>Absent</span></div>
 <div class="chart-wrap principal-chart"><canvas data-chart="attendance" role="img" aria-label="Daily count of present and absent employees"></canvas></div>
</section>
<section class="panel department-panel">
  <div class="panel-head"><div><h2><?= $workforce?'Department distribution':'Department' ?></h2><p>Active employees by team</p></div><span class="icon-muted"><?=icon('chart-pie')?></span></div>
  <?php if($dept): ?>
  <div class="doughnut"><canvas data-chart="department" role="img" aria-label="Employee count by department"></canvas><div class="doughnut-label"><strong><?=e($stats['employees'])?></strong><span>Employees</span></div></div>
  <div class="dept-legend"><?php foreach(array_keys($dept) as $i=>$name): ?><span><i class="dot" data-color-index="<?=$i%8?>"></i><span title="<?=e($name)?>"><?=e($name)?></span><b><?=e($dept[$name])?></b></span><?php endforeach;?></div>
  <?php else: empty_state('No employees in this view','users-round'); endif; ?>
</section>
</div>
<?php if($finance || $payroll): ?>
<div class="section-heading"><div><h2>Financial overview</h2><p><?=e($period)?></p></div><?=btn('/reports','Open reports','arrow-up-right','compact secondary')?></div>
<div class="metric-grid finance-metrics">
<?php
if($payroll) metric('Net payroll',currency($money,$stats['payroll']),'banknote','lavender','Approved and paid runs','/payroll');
if($finance){
 metric('Invoiced',currency($money,$stats['invoiced']),'receipt-text','blue','Issued sales in period','/invoices');
 metric('Outstanding',currency($money,$stats['outstanding']),'clock-3','amber','Across all open invoices','/invoices');
 metric('Cash received',currency($money,$stats['received']),'credit-card','mint','Recorded payments in period','/payments');
 metric('Operating expenses',currency($money,$stats['expenses']),'wallet','rose','Approved, excluding payroll','/expenses');
}
?>
</div>
<?php endif;?>
<details class="overview-trends">
<summary><?=icon('chart-no-axes-combined')?><span>Explore trends</span><?=icon('chevron-down')?></summary>
<?php view_file('workspace/trend-panels',compact('payroll','finance') + ['additionalOnly'=>true]);?>
</details>
<div class="split-2 dashboard-bottom">
<?php if($a->can('leave.review')):?>
<section class="panel"><div class="panel-head"><div><h2>Pending leave requests</h2><p>Requests requiring a decision</p></div><?=btn('/leave','View leave','arrow-up-right','compact secondary')?></div>
  <?php if(!$pending): empty_state('No requests awaiting review','calendar-check'); else: ?><div class="list-rows"><?php foreach($pending as $r):?><a href="/leave"><span class="avatar lavender"><?=e(initials($r['full_name']))?></span><span><strong><?=e($r['full_name'])?></strong><small><?=e(short_date($r['starts_on']) . ' to ' . short_date($r['ends_on']))?></small></span><?=chip('pending')?></a><?php endforeach;?></div><?php endif;?>
</section><?php endif;?>
<section class="panel"><div class="panel-head"><div><h2>Upcoming holidays</h2><p>Organization calendar</p></div><?=btn('/calendar','Calendar','arrow-up-right','compact secondary')?></div>
<?php if(!$holidays):empty_state('No upcoming holidays scheduled','calendar-days');else:?><div class="list-rows"><?php foreach($holidays as $r):?><a href="/holidays/<?=e($r['id'])?>"><span class="feature-icon lavender"><?=icon('calendar-heart')?></span><span><strong><?=e($r['name'])?></strong><small><?=e(date_label($r['holiday_date'],'l, d F Y'))?></small></span><?=icon('chevron-right')?></a><?php endforeach;?></div><?php endif;?>
</section>
<?php if($workforce):?><section class="panel"><div class="panel-head"><div><h2>Employees absent today</h2><p><?=e(date_label($today,'l, j F'))?></p></div><?=btn('/attendance','Register','arrow-up-right','compact secondary')?></div>
<?php if(!$absent):empty_state('No recorded absences today','user-round-check');else:?><div class="list-rows"><?php foreach(array_slice($absent,0,5) as $r):?><a href="/employees/<?=e($r['id'])?>"><span class="avatar rose"><?=e(initials($r['full_name']))?></span><span><strong><?=e($r['full_name'])?></strong><small><?=e($r['code'])?></small></span><?=chip('absent')?></a><?php endforeach;?></div><?php endif;?></section><?php endif;?>
<?php if($finance):?>
<section class="panel"><div class="panel-head"><div><h2>Open invoices</h2><p>Earliest due balances</p></div><?=btn('/invoices','Invoices','arrow-up-right','compact secondary')?></div>
<?php if(!$unpaid):empty_state('No outstanding invoices','receipt-text');else:?><div class="list-rows"><?php foreach($unpaid as $r):?><a href="/invoices/<?=e($r['id'])?>"><span class="feature-icon blue"><?=icon('receipt-text')?></span><span><strong><?=e($r['number'])?> · <?=e($r['customer'])?></strong><small>Due <?=e(short_date($r['due_date']))?></small></span><b><?=e(currency($money,(int)$r['total_minor']-(int)$r['paid_minor']))?></b></a><?php endforeach;?></div><?php endif;?></section>
<section class="panel"><div class="panel-head"><div><h2>Upcoming payment deadlines</h2><p>Open invoices due from today</p></div><?=icon('clock-3')?></div>
<?php if(!$upcoming):empty_state('No upcoming payment deadlines','clock-3');else:?><div class="list-rows"><?php foreach($upcoming as $r):?><a href="/invoices/<?=e($r['id'])?>"><span class="feature-icon amber"><?=icon('calendar-clock')?></span><span><strong><?=e($r['number'])?></strong><small><?=e(show_date($t,$r['due_date']))?></small></span><b><?=e(currency($money,$r['outstanding']))?></b></a><?php endforeach;?></div><?php endif;?></section>
<?php endif;?>
<?php if($payroll):?><section class="panel"><div class="panel-head"><div><h2>Payroll runs</h2><p>Approved and paid in this range</p></div><?=btn('/payroll','Payroll','arrow-up-right','compact secondary')?></div>
<?php if(!$payruns):empty_state('No finalized payroll in this range','banknote');else:?><div class="list-rows"><?php foreach(array_slice(array_reverse($payruns),0,5) as $r):?><a href="/payroll/<?=e($r['id'])?>"><span class="feature-icon mint"><?=icon('banknote')?></span><span><strong><?=e(date_label($r['period'],'F Y'))?></strong><small><?=e($r['employees'])?> employees · <?=e(currency($money,$r['total']))?></small></span><?=chip($r['status'])?></a><?php endforeach;?></div><?php endif;?></section><?php endif;?>
<?php if($a->can('audit.read')):?><section class="panel"><div class="panel-head"><div><h2>Recent activity</h2><p>Changes in this organization</p></div><?=btn('/audit','Audit log','arrow-up-right','compact secondary')?></div>
<?php if(!$audit):empty_state('No recent activity','activity');else:?><div class="list-rows"><?php foreach($audit as $r):?><a href="<?=e(route('/audit',['q'=>$r['action']]))?>"><span class="feature-icon lavender"><?=icon('activity')?></span><span><strong><?=e(ucfirst(str_replace(['.','_'],' ',$r['action'])))?></strong><small><?=e($r['actor'] ?? 'System')?> · <?=e(date_label($r['created_at'],'d M, H:i'))?> UTC</small></span><?=icon('chevron-right')?></a><?php endforeach;?></div><?php endif;?></section><?php endif;?>
</div>
<?php chart_data(compact('trend','dept','payrollTrend','revenue','invoiceMix','leaveMix','today')+['currency'=>$money]); ?>
