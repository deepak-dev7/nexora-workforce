<?php
use Nexora\Domain\Money;
$kind=$quote?'Quotation':'Invoice';
$color=preg_match('/^#[0-9a-f]{6}$/i',$brand['accent']??'')?$brand['accent']:'#4F46E5';
$template=in_array($brand['template']??'',['modern','corporate','classic','manufacturing','compact'],true)?$brand['template']:'modern';
?><!doctype html><html lang="en"><head><meta charset="utf-8"><title><?=e($row['number']??$kind.' draft')?></title><?php view_file('pdf/base',['print'=>$print??false]);?></head><body class="template-<?=e($template)?>">
<?php if(!empty($print)):?><div class="print-control"><button type="button" data-print>Print document</button></div><?php endif;?>
<table class="doc-head" style="border-color:<?=e($color)?>"><tr><td>
<?php if($logo):?><img class="logo" src="<?=e($logo)?>" alt=""><?php endif;?><div class="company"><?=e($brand['name'])?></div>
<p class="muted"><?=e($brand['address']??'')?></p><?php if($brand['gstin']):?><p>Tax registration <?=e($brand['gstin'])?></p><?php endif;?>
<p class="muted"><?=e(implode(' · ',array_filter([$brand['email']??null,$brand['phone']??null])))?></p>
</td><td class="right"><h1 style="color:<?=e($color)?>"><?=e($kind)?></h1><p><strong><?=e($row['number']??'Draft preview')?></strong></p><span class="status"><?=e(status_label($status))?></span></td></tr></table>
<table class="meta"><tr><td><div class="kicker">Bill to</div><strong><?=e($customer['name'])?></strong><p><?=e($customer['billing_address']??'')?></p><?php if(!empty($customer['gstin'])):?><p>Tax registration <?=e($customer['gstin'])?></p><?php endif;?></td>
<td><div class="kicker">Document details</div><p>Issue date <?=e(date_label($row['document_date']))?> <br><?=$quote?'Valid through':'Payment due'?> <?=e(date_label($row['due_date']))?></p><?php if(!empty($customer['shipping_address'])):?><p><strong>Ship to</strong><br><?=e($customer['shipping_address'])?></p><?php endif;?></td></tr></table>
<table class="lines"><thead><tr><th>Description</th><th>Qty / Unit</th><th class="right">Unit price</th><th class="right">Discount</th><th class="right">Tax</th><th class="right">Total</th></tr></thead>
<tbody><?php foreach($items as $item):?><tr><td><?=e($item['description'])?></td><td><?=e(Money::decimal((int)$item['quantity_milli'],3).' '.$item['unit'])?></td><td class="right amount"><?=e(currency($row['currency'],$item['price_minor']))?></td><td class="right"><?=e(Money::decimal((int)$item['discount_bps']))?>%</td><td class="right amount"><?=e(currency($row['currency'],$item['tax_minor']))?></td><td class="right amount"><?=e(currency($row['currency'],$item['total_minor']))?></td></tr><?php endforeach;?></tbody></table>
<table class="summary">
<?php foreach(['Subtotal'=>'subtotal_minor','Tax'=>'tax_minor','Document total'=>'total_minor'] as $label=>$col):?><tr class="<?=$col==='total_minor'?'total':''?>"><td><?=e($label)?></td><td class="right amount"><?=e(currency($row['currency'],$row[$col]))?></td></tr><?php endforeach;?>
<?php if(!$quote):?><tr><td>Amount paid</td><td class="right amount"><?=e(currency($row['currency'],$row['paid_minor']))?></td></tr><tr><td>Balance due</td><td class="right amount"><?=e(currency($row['currency'],$outstanding))?></td></tr><?php endif;?>
</table>
<?php foreach(['Notes'=>$row['notes'],'Terms'=>$row['terms'],'Payment instructions'=>$brand['payment_instructions']??null,'Cancellation reason'=>$row['cancel_reason']??null] as $label=>$value): if(!$value)continue;?><div class="notes"><h2><?=e($label)?></h2><p><?=e($value)?></p></div><?php endforeach;?>
<?php if($signature):?><div class="notes"><img class="signature" src="<?=e($signature)?>" alt=""><p class="muted">Authorized signature</p></div><?php endif;?>
<?php if(!empty($brand['invoice_footer'])):?><div class="footer"><?=e($brand['invoice_footer'])?></div><?php endif;?>
</body></html>
