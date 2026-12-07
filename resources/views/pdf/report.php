<!doctype html><html lang="en"><head><meta charset="utf-8"><title><?=e($title)?></title><?php view_file('pdf/base',['print'=>$print??false]);?></head><body>
<?php if(!empty($print)):?><div class="print-control"><button type="button" data-print>Print report</button></div><?php endif;?>
<table class="doc-head"><tr><td><div class="company"><?=e($organization['name'])?></div><h1><?=e($title)?></h1><p><?=e(date_label($from))?> to <?=e(date_label($through))?></p></td></tr></table>
<?php if(!$rows):?><p>No matching records.</p><?php else:?><table style="table-layout:fixed"><thead><tr><?php foreach(array_keys($rows[0]) as $col):?><th><?=e($col)?></th><?php endforeach;?></tr></thead><tbody>
<?php foreach($rows as $r):?><tr><?php foreach($r as $col=>$v):?><td><?=e($v===null?'—':(in_array($col,$money,true)?currency($code,$v):($col==='Status'?status_label((string)$v):$v)))?></td><?php endforeach;?></tr><?php endforeach;?></tbody></table><?php endif;?></body></html>
