<h2>Create your organization</h2><p class="page-description">Set up your business, work schedule and first administrator.</p>
<?php if(!empty($message)):?><div class="notice danger" role="alert"><?=e($message)?></div><?php endif;?>
<form action="/setup" method="post" enctype="multipart/form-data" class="stack" data-wizard>
<?=csrf_field()?>
<div class="wizard-progress" aria-label="Setup steps"><span class="current">1 · Business</span><span>2 · Schedule</span><span>3 · Administrator</span></div>
<fieldset class="stack" data-wizard-step>
  <?php view_file('admin/org-fields',['organization'=>[]]); ?>
  <?php field('logo','Business logo','file','',[],false,['accept'=>'image/png,image/jpeg']); ?>
</fieldset>
<fieldset class="stack" data-wizard-step>
  <?php view_file('admin/policy-fields',['settings'=>[],'onboard'=>true]); ?>
</fieldset>
<fieldset class="stack" data-wizard-step>
  <?php field('administrator_email','Administrator email','email');field('password','Password','password','',[],true,['minlength'=>12,'maxlength'=>72,'autocomplete'=>'new-password']);field('password_confirmation','Confirm password','password','',[],true,['minlength'=>12,'maxlength'=>72,'autocomplete'=>'new-password']);if($tokenRequired) field('setup_token','Installation token','password'); ?>
</fieldset>
<div class="actions auth-actions"><button type="button" class="btn secondary" data-wizard-prev>Back</button><button type="button" class="btn primary" data-wizard-next>Continue <?=icon('arrow-right')?></button><button type="submit" class="btn primary" data-wizard-submit>Create organization <?=icon('arrow-right')?></button></div>
</form><p class="guest-link"><a href="/login">Return to sign in</a></p>
