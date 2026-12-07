<?php page_heading('Organization settings','Configure your business details, work policies and document branding.');?>
<form method="post" action="/settings" enctype="multipart/form-data" class="stack"><?=csrf_field()?><input type="hidden" name="paid_hourly_leave" value="0">
<section class="panel"><div class="panel-head"><div><h2>Organization profile</h2><p>Contact details and branding used on business documents.</p></div><?=icon('building-2')?></div><div class="panel-body form-grid">
<?php view_file('admin/org-fields',compact('organization'));field('logo','Business logo','file','',[],false,['accept'=>'image/png,image/jpeg']);if($organization['logo_id']) field('remove_logo','Remove current logo','bool',false,[],false); ?>
</div></section>
<section class="panel"><div class="panel-head"><div><h2>Work and payroll policies</h2><p>Payroll applies these policies at calculation and stores a snapshot for historical runs. Administrator approval is required before release.</p></div><?=icon('calendar-clock')?></div><div class="panel-body form-grid">
<?php view_file('admin/policy-fields',compact('settings'));?>
</div></section>
<section class="panel"><div class="panel-head"><div><h2>Billing and document branding</h2><p>Tax percentages are configured by your business. A rate of 1,800 basis points equals 18%.</p></div><?=icon('receipt-text')?></div><div class="panel-body form-grid">
<?php
field('invoice_prefix','Invoice prefix','text',$settings['invoice_prefix'],[],true,['maxlength'=>15]);
field('quote_prefix','Quotation prefix','text',$settings['quote_prefix'],[],true,['maxlength'=>15]);
field('default_tax_bps','Default line tax (basis points)','number',$settings['default_tax_bps'],[],true,['min'=>0,'max'=>10000]);
field('template','Document template','select',$settings['template'],['modern'=>'Modern minimal','corporate'=>'Corporate blue','classic'=>'Classic professional','manufacturing'=>'Manufacturing business','compact'=>'Compact invoice']);
field('accent','Document accent color','color',$settings['accent']);
field('signature','Authorized signature image','file','',[],false,['accept'=>'image/png,image/jpeg']);
if($settings['signature_id'])field('remove_signature','Remove current signature','bool',false,[],false);
field('payment_instructions','Bank details and payment instructions','textarea',$settings['payment_instructions'],[],false,['maxlength'=>2000]);
field('invoice_terms','Default terms and conditions','textarea',$settings['invoice_terms'],[],false,['maxlength'=>2000]);
field('invoice_footer','Document footer','textarea',$settings['invoice_footer'],[],false,['maxlength'=>500]);
?>
</div><div class="panel-foot actions"><button class="btn primary"><?=icon('check')?> Save settings</button></div></section>
</form>
