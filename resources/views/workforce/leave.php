<?php
$actions=btn('/calendar','Leave calendar','calendar-days');
if($a->can('workforce.write')){
 $actions .= btn('/leave-types','Leave policies','settings');
 if($employees) $actions .= open_button('leave-allocation','Allocate days','plus');
}
if($a->employeeId()||$employees) $actions .= open_button('leave-request','Request leave','plus','primary');
page_heading('Leave management','Review requests, manage balances and plan team availability.',$actions);
$typesMap=array_column($types,'name','id');
?>
<?php if($balance):?><div class="metric-grid leave-metrics"><?php foreach($balance as $label=>$value)metric($label,(string)$value['remaining'].' days','calendar-check','lavender',$value['used'].' used of '.$value['allocated'].' · '.$year);?></div><?php endif;?>
<section class="panel"><div class="panel-head"><div><h2>Leave requests</h2><p><?=e($total)?> matching requests</p></div><?=icon('calendar-check')?></div>
<form method="get" class="filter-bar" action="/leave"><?php field('status','Status','select',$filter,['pending'=>'Pending','approved'=>'Approved','rejected'=>'Rejected','cancel_requested'=>'Cancellation requested','cancelled'=>'Cancelled'],false);?><button class="btn secondary">Filter</button></form>
<?php if(!$rows):empty_state('No matching leave requests','calendar-check');else:?><div class="table-wrap"><table><thead><tr><th>Employee</th><th>Leave category</th><th>Start</th><th>End</th><th>Working days</th><th>Status</th><th>Review</th></tr></thead><tbody>
<?php foreach($rows as $r):$own=(int)$r['employee_id']===$a->employeeId();$review=$a->can('leave.review')&&(!$own||$a->role()!=='supervisor');$id=(int)$r['id'];?>
<tr><td><span class="entity-link"><span class="avatar lavender"><?=e(initials($r['full_name']))?></span><strong><?=e($r['full_name'])?></strong></span></td><td><?=e($r['leave_type'])?><small class="table-sub"><?= $r['paid']?'Paid':'Unpaid' ?></small></td><td><?=e(show_date($t,$r['starts_on']))?></td><td><?=e(show_date($t,$r['ends_on']))?></td><td><?=e($r['scheduled_days'])?></td><td><?=chip($r['status'])?></td><td><?=open_button('leave-'.$id,'Details','arrow-up-right','compact secondary')?></td></tr>
<?php endforeach;?></tbody></table></div><?php endif;paginate('/leave',$page,$pages,$total);?></section>
<?php foreach($rows as $r):$id=(int)$r['id'];$own=(int)$r['employee_id']===$a->employeeId();$review=$a->can('leave.review')&&(!$own||$a->role()!=='supervisor');dialog_start('leave-'.$id,$r['full_name'].' · '.$r['leave_type']);?>
<div class="dialog-form stack"><p><strong>Request reason</strong><br><?=nl2br(e($r['reason']))?></p><?php if($r['review_reason']):?><p><strong>Review note</strong><br><?=nl2br(e($r['review_reason']))?></p><?php endif;?>
<?php if($review&&$r['status']==='pending'):?><div class="actions"><?=post_button("/leave/$id/approve",'Approve','check','primary')?><form class="inline-form stack" method="post" action="/leave/<?=$id?>/reject"><?=csrf_field()?><?php field('reason','Reason for rejection','text','',[],true,['maxlength'=>500]);?><button class="btn danger">Reject</button></form></div><?php endif;?>
<?php if(($own||$review)&&in_array($r['status'],['pending','approved'],true)):?><form class="stack" method="post" action="/leave/<?=$id?>/cancel"><?=csrf_field()?><?php field('reason','Reason for cancellation','text','',[],true,['maxlength'=>500]);?><div><button class="btn secondary"><?= $r['status']==='approved'?'Request cancellation':'Cancel request' ?></button></div></form><?php endif;?>
<?php if($review&&$r['status']==='cancel_requested'):?><form class="stack" method="post" action="/leave/<?=$id?>/cancel"><?=csrf_field()?><?php field('reason','Decision reason','text','',[],true,['maxlength'=>500]);?><div class="actions"><button class="btn danger">Confirm cancellation</button><button class="btn secondary" formaction="/leave/<?=$id?>/keep">Keep approved</button></div></form><?php endif;?></div>
<?php dialog_end();endforeach;?>
<?php if($a->employeeId()||$employees):dialog_start('leave-request','Request leave');?>
<form class="dialog-form stack" method="post" action="/leave"><?=csrf_field()?>
<?php if($employees)field('employee_id','Employee','select',$a->employeeId()?:'',$employees,!$a->employeeId());field('leave_type_id','Leave category','select','',$typesMap);?>
<div class="form-grid"><?php field('starts_on','Start date','date',$t->today());field('ends_on','End date','date',$t->today());?></div>
<?php field('reason','Reason','textarea','',[],true,['maxlength'=>500]);?>
<div class="dialog-actions"><button type="button" class="btn secondary" data-close>Cancel</button><button class="btn primary">Submit request</button></div></form>
<?php dialog_end();endif;?>
<?php if($employees):dialog_start('leave-allocation','Set annual leave allocation');?>
<form class="dialog-form stack" method="post" action="/leave/allocation"><?=csrf_field()?>
<?php field('employee_id','Employee','select','',$employees);field('leave_type_id','Leave category','select','',$typesMap);field('year','Calendar year','number',$year,[],true,['min'=>1900,'max'=>2199]);field('days','Allocated working days','number','',[],true,['min'=>0,'max'=>366]);?>
<div class="dialog-actions"><button type="button" class="btn secondary" data-close>Cancel</button><button class="btn primary">Save allocation</button></div></form><?php dialog_end();endif;?>
