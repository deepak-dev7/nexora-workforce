<?php
use Nexora\Domain\Money;
$singular=$quote?'quotation':'invoice';
page_heading(($id?'Edit ':'New ').$singular,'Set the customer, dates, line items and payment terms.',btn('/'.$module.($id?'/'.$id:''),'Back','arrow-left'));
?>
<?php if(!$customers):?><div class="notice"><?=icon('info')?><span>Create a customer before starting an invoice or quotation.</span><?=btn('/customers/new','Add customer','plus','compact primary')?></div><?php else:?>
<form method="post" action="/<?=e($module)?>/save<?=$id?'/'.$id:''?>" data-invoice-form data-scale="<?=$t->scale()?>" data-currency="<?=e($t->currency())?>" class="stack">
<?=csrf_field()?>
<section class="panel"><div class="panel-head"><h2>Document details</h2><?=icon('clipboard-list')?></div><div class="panel-body form-grid">
<label class="field"><span>Customer</span><select name="customer_id" required><option value="">Select a customer</option><?php foreach($customers as $c):?><option value="<?=e($c['id'])?>" data-payment-days="<?=e($c['payment_days'])?>" <?= (int)$c['id']===(int)($row['customer_id']??0)?'selected':'' ?>><?=e($c['name'])?></option><?php endforeach;?></select></label>
<?php field('document_date','Issue date','date',$row['document_date']);field('due_date',$quote?'Valid through':'Payment due','date',$row['due_date']);?>
</div></section>
<section class="panel"><div class="panel-head"><h2>Line items</h2><button type="button" class="btn secondary compact" data-add-line><?=icon('plus')?> Add item</button></div>
<div class="table-wrap"><table class="line-table"><thead><tr><th>Description</th><th>Unit</th><th>Quantity</th><th>Unit price</th><th>Discount %</th><th>Tax %</th><th class="right">Line total</th><th></th></tr></thead>
<tbody data-lines><?php foreach($items as $i=>$item)view_file('billing/line',['i'=>$i,'item'=>$item,'t'=>$t]);?></tbody></table></div>
<template data-line-template><?php view_file('billing/line',['i'=>'__i__','item'=>['description'=>'','unit'=>'unit','quantity_milli'=>1000,'price_minor'=>0,'discount_bps'=>0,'tax_bps'=>$t->settings['default_tax_bps']],'t'=>$t]);?></template>
<div class="panel-body invoice-totals"><div><span>Subtotal after discounts</span><strong data-subtotal></strong></div><div><span>Tax</span><strong data-tax></strong></div><div class="total"><span>Total</span><strong data-total></strong></div></div></section>
<section class="panel"><div class="panel-head"><h2>Notes and terms</h2></div><div class="panel-body form-grid"><?php field('notes','Notes','textarea',$row['notes']??'',[],false,['maxlength'=>2000]);field('terms','Payment terms','textarea',$row['terms']??'',[],false,['maxlength'=>2000]);?></div><div class="panel-foot actions"><?=btn('/'.$module,'Cancel')?><button class="btn primary"><?=icon('check')?> Save draft</button></div></section>
</form><?php endif;?>
