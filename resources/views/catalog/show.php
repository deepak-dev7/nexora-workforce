<?php
[, $singular,,$write,,$name,$glyph,$fields]=$def;
$actions=btn('/'.$module,$def[0],'arrow-left');
if($a->can($write)){
 if(!$row['archived_at']) $actions .= btn("/$module/$id/edit",'Edit','pencil','primary');
 $actions .= post_button("/$module/$id/".($row['archived_at']?'restore':'archive'),$row['archived_at']?'Restore':'Archive','archive','secondary',$row['archived_at']?'Restore this record?':'Archive this record?');
}
if($module==='customers'&&!$row['archived_at']) $actions .= btn(route('/invoices/new',['customer_id'=>$id]),'New invoice','plus','primary');
page_heading($row[$name],$singular . ($row['archived_at']?' · Archived':''),$actions);
if($module==='customers'):
 $issued=array_filter($invoices,static fn($i)=>in_array($i['status'],['issued','partially_paid','paid'],true));
 $invoiced=array_sum(array_column($issued,'total_minor')); $received=array_sum(array_column($issued,'paid_minor'));
?><div class="metric-grid customer-metrics"><?php metric('Total invoiced',currency($t->currency(),$invoiced),'receipt-text','lavender');metric('Payments received',currency($t->currency(),$received),'credit-card','mint');metric('Outstanding balance',currency($t->currency(),$invoiced-$received+(int)$row['opening_minor']),'clock-3','amber','Includes opening balance'); ?></div><?php endif;?>
<section class="panel"><div class="panel-head"><div><h2><?=e($singular)?> information</h2></div><?=icon($glyph)?></div><dl class="details-grid">
<?php foreach($fields as $key=>$field):$value=$row[$key];$type=$field[1];?>
<div><dt><?=e($field[0])?></dt><dd><?=e($value===null?'—':match($type){'ref'=>$options[$key][$value]??'—','date'=>show_date($t,$value),'money'=>currency($t->currency(),$value),'select'=>status_label($value),'bool'=>$value?'Yes':'No',default=>$value})?></dd></div>
<?php endforeach;?>
<?php if($module==='expenses'):?><div><dt>Approval status</dt><dd><?=chip($row['status'])?></dd></div><?php if($row['file_id']):?><div><dt>Receipt</dt><dd><?=btn('/expenses/'.$id.'/receipt','Download receipt','download','compact secondary')?></dd></div><?php endif;endif;?>
</dl></section>
<?php if($module==='expenses'&&$row['status']==='pending'&&$a->can('expenses.approve')):?>
<section class="panel push"><div class="panel-head"><h2>Review expense</h2></div><form class="panel-body filter-bar" method="post" action="/expenses/<?=$id?>/approve"><?=csrf_field()?><?php field('reason','Review reason','text','',[],false,['maxlength'=>250]);?><button class="btn primary">Approve</button><button class="btn danger" formaction="/expenses/<?=$id?>/reject">Reject</button></form></section>
<?php endif;?>
<?php if($module==='customers'):?>
<div class="split-2 push">
<?php foreach(['Invoice history'=>[$invoices,'invoices'],'Quotation history'=>[$quotes,'quotations'],'Payment history'=>[$payments,'payments']] as $label=>[$rows,$kind]):?>
<section class="panel"><div class="panel-head"><h2><?=e($label)?></h2></div><?php if(!$rows):empty_state('No '.$kind,'inbox');else:?><div class="list-rows"><?php foreach(array_slice($rows,0,30) as $item):?><a href="<?=e('/'.$kind.'/'.$item['id'].($kind==='payments'?'/receipt':''))?>"><span class="feature-icon lavender"><?=icon($kind==='payments'?'credit-card':'receipt-text')?></span><span><strong><?=e($item['number']??'Draft')?></strong><small><?=e(show_date($t,$item['document_date']??$item['paid_on']))?></small></span><b><?=e(currency($t->currency(),$item['total_minor']??$item['amount_minor']))?></b></a><?php endforeach;?></div><?php endif;?></section>
<?php endforeach;?>
</div><?php endif;?>
