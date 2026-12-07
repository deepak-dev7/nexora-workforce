<?php
$actions=$self?btn('/account','Account settings','settings'):btn('/employees','Directory','arrow-left');
if($a->can('workforce.write')&&!$self){
 if(!$row['archived_at']) $actions .= btn("/employees/$id/edit",'Edit employee','pencil','primary');
 $actions .= post_button("/employees/$id/".($row['archived_at']?'restore':'archive'),$row['archived_at']?'Restore':'Archive','archive','secondary','Confirm this employee status change?');
}
page_heading($self?'My employee profile':$row['full_name'],$row['code'] . ($designation?' · '.$designation:''),$actions);
?>
<section class="panel profile-summary"><div class="profile-intro">
<?php if($row['photo_id']):?><img src="/employees/<?=$id?>/photo" alt="" class="profile-image"><?php else:?><span class="avatar big lavender"><?=e(initials($row['full_name']))?></span><?php endif;?>
<div><h2><?=e($row['full_name'])?></h2><p><?=e($dept??'Unassigned department')?> · <?=e(status_label($row['employment_type']))?></p></div><?=chip($row['archived_at']?'archived':$row['employment_status'])?>
</div><dl class="details-grid">
<div><dt>Employee ID</dt><dd><?=e($row['code'])?></dd></div><div><dt>Joining date</dt><dd><?=e(show_date($t,$row['joining_date']))?></dd></div><div><dt>Assigned shift</dt><dd><?=e($shift['name']??'Organization schedule')?></dd></div>
<?php if($canPrivate):?><div><dt>Email</dt><dd><?=e($row['email']??'—')?></dd></div><div><dt>Phone</dt><dd><?=e($row['phone']??'—')?></dd></div><div><dt>Residential address</dt><dd><?=e($row['address']??'—')?></dd></div><?php endif;?>
</dl></section>
<?php if($shifts&&!$row['archived_at']):?><section class="panel push"><div class="panel-head"><h2>Assign shift</h2></div><form method="post" class="filter-bar" action="/employees/<?=$id?>/shift"><?=csrf_field()?><?php field('shift_id','Shift','select','',$shifts);field('effective_on','Effective from','date',$t->today());?><button class="btn primary">Assign shift</button></form></section><?php endif;?>
<div class="split-2 push">
<section class="panel"><div class="panel-head"><h2>Attendance history</h2><?=btn('/attendance','Register','arrow-up-right','compact secondary')?></div>
<?php if(!$attendance):empty_state('No attendance recorded','fingerprint');else: table_rows(array_map(static fn($r)=>['Date'=>$r['work_date'],'Status'=>$r['status'],'Minutes'=>$r['worked_minutes'],'Overtime'=>$r['overtime_minutes'],'Approved'=>$r['approved']?'Yes':'No'],$attendance));endif;?></section>
<section class="panel"><div class="panel-head"><h2>Leave history</h2><?=btn('/leave','Leave','arrow-up-right','compact secondary')?></div>
<?php if(!$leaves):empty_state('No leave requests','calendar-check');else:table_rows(array_map(static fn($r)=>['Type'=>$r['name'],'From'=>$r['starts_on'],'Through'=>$r['ends_on'],'Days'=>$r['scheduled_days'],'Status'=>$r['status']],$leaves));endif;?></section>
<?php if($a->can('salary.write')):?><section class="panel"><div class="panel-head"><h2>Salary structures</h2><?=btn('/salary?employee_id='.$id,'Open salary','arrow-up-right','compact secondary')?></div>
<?php if(!$salary):empty_state('No salary structure assigned','banknote');else:table_rows(array_map(static fn($r)=>['Effective from'=>$r['effective_on'],'Type'=>status_label($r['salary_type']),'Rate'=>$r['rate_minor']],$salary),['Rate'],$t->currency());endif;?></section><?php endif;?>
<?php if($a->can('payroll.read')||$id===$a->employeeId()):?><section class="panel"><div class="panel-head"><h2>Payslip history</h2><?=btn('/payslips','All payslips','arrow-up-right','compact secondary')?></div>
<?php if(!$slips):empty_state('No released payslips','file-text');else:?><div class="list-rows"><?php foreach($slips as $slip):?><a href="/payslips/<?=e($slip['id'])?>/pdf"><span class="feature-icon lavender"><?=icon('file-text')?></span><span><strong><?=e(date_label($slip['period'],'F Y'))?></strong><small><?=e(currency($slip['currency'],$slip['net_minor']))?></small></span><?=icon('download')?></a><?php endforeach;?></div><?php endif;?></section><?php endif;?>
<?php if($canPrivate):?><section class="panel"><div class="panel-head"><h2>Documents</h2><?php if($a->can('workforce.write'))echo open_button('employee-upload','Upload','upload','compact secondary');?></div>
<?php if(!$files):empty_state('No employee documents','folder-open');else:?><div class="list-rows"><?php foreach($files as $file):?><a href="/employee-files/<?=e($file['id'])?>"><span class="feature-icon blue"><?=icon('file-text')?></span><span><strong><?=e($file['label'])?></strong><small><?=e($file['filename'])?></small></span><?=icon('download')?></a><?php endforeach;?></div><?php endif;?></section><?php endif;?>
<?php if($a->can('workforce.write')):?><section class="panel"><div class="panel-head"><h2>Employee activity</h2></div><?php if(!$activity):empty_state('No employee changes recorded','activity');else:table_rows(array_map(static fn($r)=>['Event'=>status_label(str_replace('.',' ',$r['action'])),'Time (UTC)'=>$r['created_at']],$activity));endif;?></section><?php endif;?>
</div>
<?php if($a->can('workforce.write')):dialog_start('employee-upload','Upload employee document');?><form class="dialog-form stack" method="post" enctype="multipart/form-data" action="/employees/<?=$id?>/documents"><?=csrf_field()?><?php field('label','Document label','text','',[],true,['maxlength'=>150]);field('file','Document','file','',[],true,['accept'=>'application/pdf,image/png,image/jpeg']);?><div class="dialog-actions"><button class="btn secondary" type="button" data-close>Cancel</button><button class="btn primary">Upload document</button></div></form><?php dialog_end();endif;?>
