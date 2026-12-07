<?php
$charts = [
    'attendance'=>['Attendance trend','Daily presence and recorded absences'],
    'department'=>['Department distribution','Active employees by team'],
    'leave'=>['Leave statistics','Approved paid and unpaid scheduled days'],
    'overtime'=>['Overtime trend','Approved overtime hours by day'],
];
if ($payroll) {
    $charts['payroll'] = ['Payroll expenditure','Approved and paid net amounts by month'];
}
if ($finance) {
    $charts += [
        'revenue'=>['Revenue trends','Invoiced sales and cash receipts'],
        'invoice'=>['Invoice payment status','Issued documents grouped by current status'],
        'expense'=>['Invoiced sales and expenses','Operating expenses exclude payroll'],
    ];
}
if (!empty($additionalOnly)) {
    unset($charts['attendance'], $charts['department']);
}
?>
<div class="split-2">
<?php foreach($charts as $key=>[$label,$detail]):?>
<section class="panel"><div class="panel-head"><div><h2><?=e($label)?></h2><p><?=e($detail)?></p></div><?=icon('chart-no-axes-combined')?></div>
<div class="chart-wrap analytics-chart"><canvas data-chart="<?=e($key)?>" role="img" aria-label="<?=e($label)?>"></canvas></div></section>
<?php endforeach;?>
</div>
