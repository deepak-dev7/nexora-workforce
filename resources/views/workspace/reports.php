<?php
$downloadParams=['type'=>$key]+array_diff_key($_GET,['page'=>true]);
$actions='';foreach(['xlsx'=>'Excel','csv'=>'CSV','pdf'=>'PDF','print'=>'Print'] as $ext=>$label)$actions.=btn(route('/reports/export/'.$ext,$downloadParams),$label,$ext==='print'?'printer':'download');
page_heading('Reports','Filter, review and export organization records.',$actions);
?>
<section class="panel"><div class="panel-head"><div><h2><?=e($title)?></h2><p><?=e(show_date($t,$from))?> to <?=e(show_date($t,$through))?> · <?=e($total)?> records</p></div><?=icon('chart-no-axes-combined')?></div>
<form class="filter-bar report-filter" method="get" action="/reports" data-range-filter>
<?php field('type','Report','select',$key,$available);field('range','Date range','select',$_GET['range']??'month',['today'=>'Today','week'=>'Last 7 days','month'=>'Current month','previous'=>'Previous month','custom'=>'Custom range']);?>
<div class="range-dates" data-range-dates><?php field('from','From','date',$_GET['from']??$from,[],false);field('through','Through','date',$_GET['through']??$through,[],false);?></div>
<?php
if($departments)field('department_id','Department','select',$_GET['department_id']??'',$departments,false);
if($employees)field('employee_id','Employee','select',$_GET['employee_id']??'',$employees,false);
if($customers)field('customer_id','Customer','select',$_GET['customer_id']??'',$customers,false);
field('q','Search','search',$_GET['q']??'',[],false,['maxlength'=>100,'placeholder'=>'Name or keyword']);
field('sort','Sort','select',$_GET['sort']??'descending',['descending'=>'Descending','ascending'=>'Ascending']);
?>
<button class="btn secondary"><?=icon('list-filter')?> Apply filters</button></form>
<?php table_rows($rows,$money,$t->currency());paginate('/reports',$page,$pages,$total);?>
</section>
