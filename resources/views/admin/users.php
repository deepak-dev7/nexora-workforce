<?php page_heading('Users and permissions','Manage organization memberships and their access to Workforce.',open_button('user-create','Add user','user-round-plus','primary'));?>
<section class="panel"><div class="panel-head"><div><h2>Organization users</h2><p><?=e(count($rows))?> memberships</p></div><?=icon('shield-user')?></div>
<?php if(!$rows):empty_state('No memberships','shield-user');else:?><div class="table-wrap"><table><thead><tr><th>User</th><th>Role</th><th>Employee profile</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach($rows as $r):?><tr><td><span class="entity-link"><span class="avatar lavender"><?=e(initials($r['name']))?></span><span><strong><?=e($r['name'])?></strong><small><?=e($r['email'])?></small></span></span></td><td><?=e($roles[$r['role_id']])?></td><td><?=e($r['full_name']??'—')?></td><td><?=chip($r['active']?'active':'inactive')?></td><td><?=open_button('user-'.$r['user_id'],'Edit access','pencil','compact secondary')?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section>
<section class="panel push"><div class="panel-head"><div><h2>Role permissions</h2><p>Employee accounts can access their own profile, attendance, leave and released payslips.</p></div><?=icon('lock-keyhole')?></div>
<div class="list-rows"><?php foreach(array_values($roles) as $index=>$label):?><details><summary><?=e($label)?></summary><ul><?php foreach($permissions[$index] as $permission):?><li><?=e(ucfirst(str_replace(['.','_'],' ',$permission)))?></li><?php endforeach;?></ul></details><?php endforeach;?></div></section>
<?php foreach([['user_id'=>0,'name'=>'','email'=>'','employee_id'=>null,'role_id'=>'employee','active'=>true],...$rows] as $r):$isNew=!(int)$r['user_id'];dialog_start($isNew?'user-create':'user-'.$r['user_id'],$isNew?'Add organization user':$r['name'].' · Edit access');?>
<form class="dialog-form stack" method="post" action="/users<?=$isNew?'':'/'.e($r['user_id'])?>"><?=csrf_field()?>
<?php if($isNew){field('name','Full name');field('email','Account email','email');field('password','Initial password','password','',[],true,['minlength'=>12,'maxlength'=>72,'autocomplete'=>'new-password']);}
field('role_id','Role','select',$r['role_id'],$roles);
$employeeOptions=$employees;if($r['employee_id']&&!isset($employeeOptions[$r['employee_id']]))$employeeOptions[$r['employee_id']]=$r['full_name']??'Assigned employee';
field('employee_id','Linked employee profile','select',$r['employee_id'],$employeeOptions,false);
field('active','Active membership','bool',$r['active'],[],false);?>
<div class="dialog-actions"><button class="btn secondary" type="button" data-close>Cancel</button><button class="btn primary">Save membership</button></div></form><?php dialog_end();endforeach;?>
