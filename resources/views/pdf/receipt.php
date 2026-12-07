<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Payment receipt</title><?php view_file('pdf/base');?></head><body>
<table class="doc-head"><tr><td><div class="company"><?=e($organization['name'])?></div><p><?=e($organization['address']??'')?></p></td><td class="right"><h1>Receipt</h1><p>Payment #<?=e($payment['id'])?></p><span class="status"><?= $payment['reversed_at']?'Reversed':'Recorded' ?></span></td></tr></table>
<table class="meta"><tr><td><div class="kicker">Customer and invoice</div><p><?=e($customer['name']??'—')?><br><?=e($invoice['number'])?></p></td><td><div class="kicker">Payment details</div><p><?=e(date_label($payment['paid_on']))?> · <?=e(status_label($payment['method']))?><br>Reference <?=e($payment['reference']??'—')?></p></td></tr></table>
<table class="summary"><tr class="total"><td>Payment amount</td><td class="right"><?=e(currency($invoice['currency'],$payment['amount_minor']))?></td></tr></table>
<?php if($payment['reversed_at']):?><p>Reversed <?=e($payment['reversed_at'])?> UTC. <?=e($payment['reverse_reason'])?></p><?php endif;?>
</body></html>
