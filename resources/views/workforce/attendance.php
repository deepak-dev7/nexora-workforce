<?php
use Nexora\Services\Attendance;
$write=$a->can('attendance.write');
$actions=$a->can('payroll.read')?btn(route('/payroll/register.xlsx',['month'=>$month]),'Export register','download'):'';
if($a->employeeId()){
 $actions .= post_button('/attendance/clock/in','Check in','log-in') . post_button('/attendance/clock/out','Check out','log-out');
}
if($write) $actions .= open_button('attendance-bulk','Bulk marking','list-checks','primary');
page_heading('Attendance','Mark, review and track attendance against employee schedules.',$actions);
$abbreviations=['present'=>'P','absent'=>'A','half_day'=>'½','paid_leave'=>'PL','unpaid_leave'=>'UL','holiday'=>'H','weekly_off'=>'W','missing'=>'·','outside'=>'–'];
?>
<section class="panel">
<div class="panel-head"><div><h2><?=e(date_label($month.'-01','F Y'))?> register</h2><p><?=e($total)?> <?= $total===1?'employee':'employees' ?> with an employment date in this month</p></div><?=icon('calendar-days')?></div>
<form class="filter-bar" method="get" action="/attendance">
<?php field('month','Month','month',$month);if($departments)field('department_id','Department','select',$department,$departments,false);?>
<label class="filter-search"><?=icon('search')?><input type="search" name="q" aria-label="Find employee" value="<?=e($q)?>" placeholder="Find employee…"></label>
<button class="btn secondary"><?=icon('list-filter')?> Apply</button></form>
<div class="attendance-legend"><?php foreach(Attendance::STATUSES as $status):?><span><span class="day-pill <?=e($status)?>"><?=e($abbreviations[$status])?></span><?=e(status_label($status))?></span><?php endforeach;?></div>
<?php if(!$employees):empty_state('No employees match these filters','fingerprint');else:?>
<div class="table-wrap register-wrap"><table class="register-table">
<thead><tr><th scope="col">Employee</th><?php foreach($days as $day):?><th scope="col" class="<?=$day===$t->today()?'today-col':''?>"><span><?=e(substr($day,-2))?></span><small><?=e(date_label($day,'D'))?></small></th><?php endforeach;?><th scope="col">Summary</th></tr></thead>
<tbody><?php foreach($employees as $person):$id=(int)$person['id'];$summary=$summaries[$id];
 $rate=$summary['elapsed_scheduled_days']?round(100*$summary['elapsed_present_half_days']/(2*$summary['elapsed_scheduled_days']),1):0;?>
<tr><th scope="row"><div class="register-employee"><?php if($write):?><input type="checkbox" name="employees[]" value="<?=$id?>" form="attendance-bulk-form" aria-label="Select <?=e($person['full_name'])?>"><?php endif;?><span><strong><?=e($person['full_name'])?></strong><small><?=e($person['code'])?></small></span></div></th>
<?php foreach($days as $day): $cell=$grid[$id][$day];$r=$cell['row'];$status=$cell['status'];$label=$person['full_name'].' · '.$day.' · '.($status==='outside'?'Outside employment':status_label($status)).($r&&!$r['approved']?' · Needs review':''); ?>
<td class="<?=$day===$t->today()?'today-col':''?>">
<?php if($write&&$cell['editable']):?><button type="button" class="day-pill <?=e($status)?><?=$r&&!$r['approved']?' needs-review':''?>" data-attendance-cell data-employee="<?=$id?>" data-name="<?=e($person['full_name'])?>" data-date="<?=e($day)?>" data-status="<?=e($r['status']??'present')?>" data-in="<?=e(substr($r['check_in']??'',11,5))?>" data-out="<?=e(substr($r['check_out']??'',11,5))?>" data-next="<?=($r['check_out']??'')&&substr($r['check_out'],0,10)>$day?'1':'0'?>" data-existing="<?=$r?'1':'0'?>" aria-label="<?=e($label)?>" title="<?=e($label)?>"><?=e($abbreviations[$status])?></button>
<?php else:?><span class="day-pill <?=e($status)?>" title="<?=e($label)?>"><span class="sr-only"><?=e($label)?></span><span aria-hidden="true"><?=e($abbreviations[$status])?></span></span><?php endif;?>
</td>
<?php endforeach;?>
<td><button type="button" class="btn compact secondary" data-open="attendance-summary-<?=$id?>"><?=e($rate)?>%</button></td></tr>
<?php endforeach;?></tbody></table></div>
<?php endif;paginate('/attendance',$page,$pages,$total);?>
</section>
<?php foreach($employees as $person):$id=(int)$person['id'];$s=$summaries[$id];dialog_start('attendance-summary-'.$id,$person['full_name'].' · Monthly summary');?>
<dl class="details-grid compact-details"><?php foreach(['Scheduled working days'=>'scheduled_days','Present days'=>'present','Absent days'=>'absent','Half days'=>'half_day','Paid leave days'=>'paid_leave','Unpaid leave days'=>'unpaid_leave','Overtime minutes'=>'overtime_minutes','Late minutes'=>'late_minutes','Early departure minutes'=>'early_minutes'] as $label=>$key):?><div><dt><?=e($label)?></dt><dd><?=e($s[$key])?></dd></div><?php endforeach;?></dl>
<?php dialog_end();endforeach;?>
<?php if($write):dialog_start('attendance-editor','Mark attendance');?>
<form method="post" action="/attendance/mark" class="dialog-form stack" data-attendance-form><?=csrf_field()?><input type="hidden" name="employee_id"><input type="hidden" name="work_date"><p data-attendance-summary></p>
<?php field('status','Attendance status','select','present',array_combine(Attendance::MARKABLE,array_map('status_label',Attendance::MARKABLE)));?>
<div class="form-grid"><?php field('check_in','Check-in time','time','',[],false);field('check_out','Check-out time','time','',[],false);?></div>
<?php field('next_day','Check-out is on the next day','bool',false,[],false);field('reason','Reason for correction or approval','textarea','',[],false,['maxlength'=>250]);?>
<div class="form-error" role="alert" hidden></div><div class="dialog-actions"><button class="btn secondary" type="button" data-close>Cancel</button><button class="btn primary">Save attendance</button></div></form>
<?php dialog_end();dialog_start('attendance-bulk','Bulk attendance marking');?>
<form method="post" action="/attendance/bulk" id="attendance-bulk-form" class="dialog-form stack"><?=csrf_field()?>
<p>For selected employees, use the checkboxes in the register. Bulk marking skips leave, holidays and weekly days off.</p>
<?php field('scope','Apply to','select','selected',['selected'=>'Selected employees','all'=>'All applicable employees I can manage']);field('work_date','Work date','date',$month===substr($t->today(),0,7)?$t->today():$month.'-01',[],true,['max'=>$t->today()]);field('status','Status','select','present',array_combine(Attendance::MARKABLE,array_map('status_label',Attendance::MARKABLE)));field('reason','Reason','textarea','',[],true,['maxlength'=>250]);field('confirm','I confirm these records can be updated','bool',false,[],true);?>
<div class="dialog-actions"><button class="btn secondary" type="button" data-close>Cancel</button><button class="btn primary">Apply bulk change</button></div></form>
<?php dialog_end();endif;?>
