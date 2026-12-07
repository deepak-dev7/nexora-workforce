<h2>Sign in to Workforce</h2>
<p class="page-description">Enter your account email and password.</p>
<?php if(!empty($message)):?><div class="notice danger" role="alert"><?=icon('circle-alert')?><?=e($message)?></div><?php endif;?>
<form class="stack" method="post" action="/login">
  <?=csrf_field()?>
  <label class="field"><span>Email address</span><input type="email" name="email" value="<?=e(is_string($email??null)?$email:'')?>" autocomplete="username" placeholder="you@company.com" required autofocus></label>
  <label class="field"><span>Password</span><input type="password" name="password" autocomplete="current-password" placeholder="Enter your password" required></label>
  <div class="login-options"><a href="/forgot">Forgot password?</a></div>
  <button class="btn primary full" type="submit">Sign in <?=icon('arrow-right')?></button>
</form>
<?php if($registration):?><p class="guest-link">Setting up Workforce? <a href="/setup">Create your organization</a></p><?php endif;?>
