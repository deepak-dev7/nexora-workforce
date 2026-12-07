<?php
$base='/payroll/'.$id;
$action=btn('/payroll','Payroll runs','arrow-left');
$state=$run['status'];
$prep=$a->can('payroll.prepare');
$approve=$a->can('payroll.approve');
if($prep&&in_array($state,['draft','calculated'],true))$action.=post_button($base.'/calculate',$state==='draft'?'Calculate payroll':'Recalculate','calculator','primary',$state==='calculated'?'Recalculate the preview? Current manual adjustments will be cleared.':'');
if($prep&&$state==='calculated')$action.=post_button($base.'/submit','Submit for approval','send','secondary','Submit this payroll snapshot for approval?');
if($approve&&$state==='pending_approval'){
 $action.=open_button('return-run','Return to preview','undo-2').post_button($base.'/approve','Approve payroll','check','primary','Approve and release all payslips for this run?');
}
if($a->can('payroll.pay')&&$state==='approved')$action.=post_button($base.'/pay','Mark paid','credit-card','primary','Record this payroll run as paid?');
if(in_array($state,['approved','paid'],true))$action.=btn($base.'/payslips.zip','Payslips ZIP','download');
if($approve&&in_array($state,['draft','calculated','pending_approval','approved'],true))$action.=open_button('cancel-run','Cancel run','x','danger');
if($approve&&$state==='cancelled'&&!$run['approved_at'])$action.=open_button('reopen-run','Reopen draft','undo-2');
page_heading(date_label($run['period'],'F Y') . ' payroll','Payroll run · '.$t->org['name'],$action);
$money=$run['currency'];
?>
<div class="metric-grid customer-metrics"><?php metric('Gross earnings',currency($money,array_sum(array_column($entries,'gross_minor'))),'banknote','lavender');metric('Deductions',currency($money,array_sum(array_column($entries,'deductions_minor'))),'minus','amber');metric('Net payable',currency($money,array_sum(array_column($entries,'net_minor'))),'credit-card','mint');?></div>
<section class="panel"><div class="panel-head"><div><h2>Employee payroll</h2><p><?=e(count($entries))?> employees<?= $run['notes']?' · '.e($run['notes']):'' ?></p></div><?=chip($state)?></div>
<?php if(!$entries):empty_state('No calculated entries','calculator','Calculate payroll to review payable attendance and salary components.');else:?><div class="table-wrap"><table><thead><tr><th>Employee</th><th>Salary type</th><th>Scheduled</th><th>Payable days</th><th>Payable minutes</th><th>Overtime</th><th>Gross</th><th>Deductions</th><th>Net</th><th></th></tr></thead>
<tbody><?php foreach($entries as $r):?><tr><td><strong><?=e($r['employee_name'])?></strong><small class="table-sub"><?=e($r['employee_code'])?></small></td><td><?=e(status_label($r['salary_type']))?></td><td><?=e($r['scheduled_days'])?></td><td><?=e($r['payable_half_days']/2)?></td><td><?=e($r['payable_minutes'])?></td><td><?=e($r['overtime_minutes'])?> min</td><td><?=e(currency($money,$r['gross_minor']))?></td><td><?=e(currency($money,$r['deductions_minor']))?></td><td class="monetary"><?=e(currency($money,$r['net_minor']))?></td><td><?=open_button('entry-'.$r['id'],'Details','arrow-up-right','compact secondary')?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section>
<?php foreach($entries as $r):dialog_start('entry-'.$r['id'],$r['employee_name'].' · '.$r['employee_code']);?>
<div class="dialog-form stack"><p>Base rate <?=e(currency($money,$r['rate_minor']))?> · <?=e(status_label($r['salary_type']))?></p>
<?php table_rows(array_map(static fn($c)=>['Component'=>$c['label'],'Type'=>status_label($c['kind']),'Amount'=>$c['amount_minor'],'Reason'=>$c['reason']],$components[$r['id']]??[]),['Amount'],$money);?>
<?php if($prep&&$state==='calculated'):?><form class="stack" method="post" action="<?=$base?>/adjust"><?=csrf_field()?><input type="hidden" name="entry_id" value="<?=e($r['id'])?>">
<div class="form-grid"><?php field('kind','Adjustment type','select','earning',['earning'=>'Earning','deduction'=>'Deduction']);field('label','Component name','text','',[],true,['maxlength'=>100]);field('amount','Amount','text','',[],true,['inputmode'=>'decimal']);field('reason','Reason','text','',[],true,['maxlength'=>250]);?></div><div class="actions"><button class="btn primary">Add adjustment</button></div></form><?php endif;?></div>
<?php dialog_end();endforeach;?>
<?php foreach(['return'=>'Return payroll for changes','cancel'=>'Cancel payroll run','reopen'=>'Reopen payroll draft'] as $step=>$label):dialog_start($step.'-run',$label);?>
<form class="dialog-form stack" method="post" action="<?=$base?>/<?=e($step)?>"><?=csrf_field()?><?php field('reason','Reason','textarea','',[],true,['maxlength'=>250]);?><div class="dialog-actions"><button class="btn secondary" type="button" data-close>Keep current status</button><button class="btn <?= $step==='cancel'?'danger':'primary' ?>"><?=e($label)?></button></div></form><?php dialog_end();endforeach;?>
