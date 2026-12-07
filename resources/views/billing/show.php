<?php
use Nexora\Domain\Money;
use Nexora\Services\Billing;
$base="/$module/$id";
$kind=$quote?'Quotation':'Invoice';
$actions=btn('/'.$module,$module==='invoices'?'Invoices':'Quotations','arrow-left').btn($base.'/print','Print preview','printer').btn($base.'/pdf','PDF','download');
if($row['status']==='draft'){
 $actions .= btn($base.'/edit','Edit draft','pencil') . post_button($base.($quote?'/send':'/issue'),$quote?'Mark as sent':'Issue invoice','check','primary','Finalize this document with its current details?');
}
if($quote&&$row['status']==='accepted')$actions.=post_button($base.'/convert','Convert to invoice','arrow-right','primary','Create an invoice draft from this quotation?');
if($quote&&$row['status']==='sent'){
 if($status==='expired')$actions.=post_button($base.'/expire','Mark expired','clock-3');
 else $actions.=post_button($base.'/accept','Record acceptance','check','primary').post_button($base.'/reject','Record rejection','x','danger');
}
if(!$quote&&in_array($row['status'],['issued','partially_paid'],true))$actions.=open_button('payment-dialog','Record payment','plus','primary');
page_heading($row['number']??('Draft '.strtolower($kind)),$customer['name'].' · '.show_date($t,$row['document_date']),$actions);
?>
<section class="panel"><div class="panel-head"><div><h2><?=e($kind)?> details</h2><p><?=e($brand['name'])?></p></div><?=chip($status)?></div>
<dl class="details-grid"><div><dt>Customer</dt><dd><?=e($customer['name'])?></dd></div><div><dt>Billing address</dt><dd><?=e($customer['billing_address']??'—')?></dd></div><div><dt>Shipping address</dt><dd><?=e($customer['shipping_address']??'—')?></dd></div><div><dt>Issue date</dt><dd><?=e(show_date($t,$row['document_date']))?></dd></div><div><dt><?= $quote?'Valid through':'Payment due' ?></dt><dd><?=e(show_date($t,$row['due_date']))?></dd></div><div><dt>Currency</dt><dd><?=e($row['currency'])?></dd></div>
<?php if($row['notes']):?><div><dt>Notes</dt><dd><?=e($row['notes'])?></dd></div><?php endif;?><?php if($row['terms']):?><div><dt>Terms</dt><dd><?=e($row['terms'])?></dd></div><?php endif;?>
<?php if(!$quote&&$row['cancel_reason']):?><div><dt>Cancellation reason</dt><dd><?=e($row['cancel_reason'])?></dd></div><?php endif;?></dl>
<div class="table-wrap"><table><thead><tr><th>Description</th><th>Quantity</th><th>Unit price</th><th>Discount</th><th>Tax</th><th class="right">Amount</th></tr></thead><tbody>
<?php foreach($items as $item):?><tr><td><?=e($item['description'])?></td><td><?=e(Money::decimal((int)$item['quantity_milli'],3).' '.$item['unit'])?></td><td><?=e(currency($row['currency'],$item['price_minor']))?></td><td><?=e(Money::decimal((int)$item['discount_bps']))?>%</td><td><?=e(currency($row['currency'],$item['tax_minor']))?></td><td class="right monetary"><?=e(currency($row['currency'],$item['total_minor']))?></td></tr><?php endforeach;?></tbody></table></div>
<div class="panel-body invoice-totals">
<?php foreach(['Subtotal'=>'subtotal_minor','Tax'=>'tax_minor','Total'=>'total_minor'] as $label=>$key):?><div class="<?=$key==='total_minor'?'total':''?>"><span><?=e($label)?></span><strong><?=e(currency($row['currency'],$row[$key]))?></strong></div><?php endforeach;?>
<?php if(!$quote):?><div><span>Amount paid</span><strong><?=e(currency($row['currency'],$row['paid_minor']))?></strong></div><div><span>Balance due</span><strong><?=e(currency($row['currency'],$outstanding))?></strong></div><?php endif;?></div>
<div class="panel-foot actions"><?=post_button($base.'/duplicate','Duplicate as draft','copy')?><?php if(!$quote&&in_array($row['status'],['draft','issued'],true))echo open_button('invoice-cancel','Cancel invoice','x','danger');?></div></section>
<?php if(!$quote):?><section class="panel push"><div class="panel-head"><h2>Payment history</h2><?=btn('/payments','All payments','arrow-up-right','compact secondary')?></div>
<?php if(!$payments):empty_state('No payments recorded','credit-card');else:?><div class="list-rows"><?php foreach($payments as $r):?><a href="/payments/<?=e($r['id'])?>/receipt"><span class="feature-icon <?= $r['reversed_at']?'rose':'mint' ?>"><?=icon('credit-card')?></span><span><strong><?=e(currency($row['currency'],$r['amount_minor']))?> · <?=e(status_label($r['method']))?></strong><small><?=e(show_date($t,$r['paid_on']))?><?= $r['reversed_at']?' · Reversed':''?><?= $r['reference']?' · '.e($r['reference']):''?></small></span><?=icon('download')?></a><?php endforeach;?></div><?php endif;?></section><?php endif;?>
<?php if(!$quote&&in_array($row['status'],['issued','partially_paid'],true)):dialog_start('payment-dialog','Record payment');?>
<form class="dialog-form stack" method="post" action="<?=$base?>/payments"><?=csrf_field()?><input type="hidden" name="request_key" value="<?=e(bin2hex(random_bytes(16)))?>">
<?php field('amount','Payment amount','text',Money::decimal((int)$row['total_minor']-(int)$row['paid_minor'],$t->scale()),[],true,['inputmode'=>'decimal']);field('paid_on','Payment date','date',$t->today(),[],true,['max'=>$t->today()]);field('method','Payment method','select','bank_transfer',array_combine(Billing::METHODS,array_map('status_label',Billing::METHODS)));field('reference','Payment reference','text','',[],false,['maxlength'=>100]);?>
<div class="dialog-actions"><button type="button" class="btn secondary" data-close>Cancel</button><button class="btn primary">Record payment</button></div></form><?php dialog_end();endif;?>
<?php if(!$quote&&in_array($row['status'],['draft','issued'],true)):dialog_start('invoice-cancel','Cancel invoice');?>
<form class="dialog-form stack" method="post" action="<?=$base?>/cancel"><?=csrf_field()?><?php field('reason','Cancellation reason','textarea','',[],true,['maxlength'=>250]);?><div class="dialog-actions"><button type="button" class="btn secondary" data-close>Keep invoice</button><button class="btn danger">Cancel invoice</button></div></form><?php dialog_end();endif;?>
