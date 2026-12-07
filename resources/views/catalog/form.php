<?php
use Nexora\Domain\Money;
[, $singular,,,,,,$fields]=$def;
$title=($id?'Edit ':'Add ') . strtolower($singular);
page_heading($title,$id?'Update the details for this record.':'Enter the details for this record.',btn('/'.$module.($id?'/'.$id:''),'Back','arrow-left'));
?>
<form method="post" enctype="multipart/form-data" action="/<?=e($module)?>/save<?= $id?'/'.e($id):'' ?>" class="panel form-panel">
 <?=csrf_field()?><div class="panel-head"><div><h2><?=e($singular)?> details</h2></div></div><div class="panel-body form-grid">
 <?php foreach($fields as $key=>$meta):
  [$fieldLabel,$type,$format,$required]=array_pad($meta,4,null);$required??=true;
  $value=$row[$key]??'';$choice=[];$attrs=[];
  if($type==='ref'){$choice=$options[$key];$type='select';}
  elseif($type==='select'){$choice=array_combine($format,array_map('status_label',$format));}
  elseif($type==='int'){$type='number';$attrs=['min'=>0,'max'=>$format,'step'=>1];}
  elseif($type==='money'){$type='text';$value=Money::decimal((int)$value,$t->scale());$attrs=['inputmode'=>'decimal'];}
  elseif($type==='time'){$value=substr((string)$value,0,5);}
  elseif(in_array($type,['email','text','textarea'],true)&&$format){$attrs=['maxlength'=>$format];}
  field($key,$fieldLabel,$type,$value,$choice,$required && $type!=='bool',$attrs);
 endforeach;
 if($module==='employees')field('attachment','Employee photograph','file','',[],false,['accept'=>'image/png,image/jpeg']);
 if($module==='expenses')field('attachment','Receipt attachment','file','',[],false,['accept'=>'application/pdf,image/png,image/jpeg']);
 ?>
 </div><div class="panel-foot actions"><?=btn('/'.$module,'Cancel')?> <button class="btn primary"><?=icon('check')?> Save <?=e(strtolower($singular))?></button></div>
</form>
