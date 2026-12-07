<?php page_heading('Account settings','Manage your profile, appearance and sign-in credentials.');?>
<div class="split-2">
<section class="panel"><div class="panel-head"><div><h2>Profile and appearance</h2><p><?=e($user['email'])?></p></div><?=icon('user-round')?></div><form method="post" action="/account" class="panel-body stack"><?=csrf_field()?>
    <?php field('name','Display name','text',$user['name']); field('theme','Color theme','select',$user['theme'],['light'=>'Light','dark'=>'Dark']); ?>
    <div><button class="btn primary">Save preferences</button></div></form></section>
<section class="panel"><div class="panel-head"><div><h2>Change password</h2><p>Use 12 to 72 bytes for your new password.</p></div><?=icon('lock-keyhole')?></div><form method="post" action="/account/password" class="panel-body stack"><?=csrf_field()?>
    <?php field('current_password','Current password','password'); field('password','New password','password','',[],true,['minlength'=>12,'maxlength'=>72,'autocomplete'=>'new-password']); field('password_confirmation','Confirm new password','password','',[],true,['minlength'=>12,'maxlength'=>72,'autocomplete'=>'new-password']); ?>
    <div><button class="btn primary">Change password</button></div></form></section>
</div>
<section class="panel push"><div class="panel-head"><div><h2>Recent sign-ins</h2><p>Successful sign-ins for your account, recorded in UTC.</p></div><?=icon('history')?></div>
<?php if(!$history): empty_state('No sign-ins recorded','history'); else: ?><div class="table-wrap"><table><thead><tr><th>Event</th><th>Time (UTC)</th></tr></thead><tbody><?php foreach($history as $row):?><tr><td>Successful sign-in</td><td><?=e($row['attempted_at'])?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section>
