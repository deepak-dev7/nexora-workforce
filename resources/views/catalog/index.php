<?php
[$label,$singular,,$write,,$name,$glyph,$fields,$columns]=$def;
$desc = match($module) {
 'employees'=>'Manage your people, employment records and team assignments.',
 'departments'=>'Organize your teams and assign department leads.',
 'shifts'=>'Configure schedules, breaks and overtime eligibility.',
 'customers'=>'Manage billing contacts, terms and account balances.',
 'expenses'=>'Track operating expenses, payment methods and receipts.',
 'holidays'=>'Manage the organization’s shared holiday calendar.',
 default=>'Manage ' . strtolower($label) . ' in this organization.'
};
$actions = '';
if($module==='employees' && $a->can('reports.workforce')) $actions .= btn('/reports/export/xlsx?type=employees','Export','download');
if($module==='employees' && $a->can('workforce.write')) $actions .= open_button('import-dialog','Import CSV','upload');
if($module==='departments') $actions .= btn('/designations','Designations','briefcase-business');
if($module==='designations') $actions .= btn('/departments','Departments','building-2');
if($module==='expenses') $actions .= btn('/expense-categories','Categories','list');
if($module==='expense-categories') $actions .= btn('/expenses','Expenses','wallet');
if($module==='leave-types') $actions .= btn('/leave','Leave requests','calendar-check');
if($a->can($write)) $actions .= btn('/'.$module.'/new','Add '.strtolower($singular),'plus','primary');
page_heading($label,$desc,$actions);
?>
<section class="panel directory-panel">
 <div class="panel-head"><div><h2><?=e($module==='employees'?'Employee directory':$label)?></h2><p><?=e(number_format($list['total']))?> matching <?= $list['total']===1?'record':'records' ?></p></div></div>
 <form class="filter-bar" action="/<?=e($module)?>" method="get">
  <label class="filter-search"><?=icon('search')?><input type="search" name="q" aria-label="Search records" placeholder="Search <?=e(strtolower($label))?>…" value="<?=e($list['q'])?>"></label>
  <?php field('show','Visibility','select',$list['show'],['current'=>'Current records','archived'=>'Archived','all'=>'All records'],true); ?>
  <?php if($module==='employees'): field('department_id','Department','select',$_GET['department_id']??'',$options['department_id'],false);field('employment_status','Employment status','select',$_GET['employment_status']??'',['active'=>'Active','inactive'=>'Inactive'],false); endif;?>
  <?php if($module==='expenses'):field('category_id','Category','select',$_GET['category_id']??'',$options['category_id'],false);field('status','Status','select',$_GET['status']??'',['pending'=>'Pending','approved'=>'Approved','rejected'=>'Rejected'],false);field('from','From','date',$_GET['from']??'',[],false);field('through','Through','date',$_GET['through']??'',[],false);endif;?>
  <?php field('sort','Sort by','select',$_GET['sort']??'name',['name'=>'Name A–Z','newest'=>'Newest added']); ?>
  <button class="btn secondary" type="submit"><?=icon('list-filter')?> Filter</button>
 </form>
 <?php if(!$list['rows']):empty_state('No matching ' . strtolower($label),$glyph,'Adjust your filters or add a record to get started.');else:?>
 <div class="table-wrap"><table><thead><tr>
 <?php foreach($columns as $col):?><th><?=e($fields[$col][0]??($col==='employee_count'?'Employees':status_label($col)))?></th><?php endforeach;?><th><span class="sr-only">Actions</span></th>
 </tr></thead><tbody>
 <?php foreach($list['rows'] as $record):?><tr>
 <?php foreach($columns as $col):
 $value=$record[$col]??null; $type=$fields[$col][1]??'text'; ?>
 <td>
 <?php if($col===$name):?><a class="entity-link" href="/<?=e($module)?>/<?=e($record['id'])?>"><?php if(in_array($module,['employees','departments','customers'],true)):?><span class="avatar <?=['lavender','mint','blue','amber','rose'][(int)$record['id']%5]?>"><?=e(initials($value))?></span><?php endif;?><span><strong><?=e($value)?></strong><?php if($module==='employees' && $record['email']):?><small><?=e($record['email'])?></small><?php endif;?></span></a>
 <?php elseif($col==='employment_status'||$col==='status'):echo chip($record['archived_at']?'archived':$value);
 elseif($type==='ref'): echo e($options[$col][$value]??'—');
 elseif($type==='date'): echo e(show_date($t,$value));
 elseif($type==='time'):echo e(substr((string)$value,0,5));
 elseif($type==='money'):echo e(currency($t->currency(),$value));
 elseif($type==='bool'):echo $value?'Yes':'No';
 elseif($type==='select'):echo e(status_label($value));
 else:echo e($value??'—');
 endif;?>
 </td><?php endforeach;?>
 <td class="right"><a class="icon-btn" href="/<?=e($module)?>/<?=e($record['id'])?>" aria-label="Open <?=e($record[$name])?>" title="Open record"><?=icon('arrow-up-right')?></a></td>
 </tr><?php endforeach;?>
 </tbody></table></div>
 <?php endif; paginate('/'.$module,$list['page'],$list['pages'],$list['total']);?>
</section>
<?php if($module==='employees'&&$a->can('workforce.write')): dialog_start('import-dialog','Import employees from CSV'); ?>
<form class="dialog-form stack" method="post" action="/employees/import" enctype="multipart/form-data"><?=csrf_field()?>
<p>Import up to 500 employees per file. Use YYYY-MM-DD for dates and permitted employment types.</p>
<?=btn('/employees/import-template','Download CSV template','download','compact secondary')?>
<?php field('csv','CSV file','file','',[],true,['accept'=>'.csv,text/csv']);?><div class="dialog-actions"><button class="btn secondary" type="button" data-close>Cancel</button><button class="btn primary">Import employees</button></div></form>
<?php dialog_end();endif;?>
