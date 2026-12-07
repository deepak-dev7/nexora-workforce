<h2><?= $mode==='forgot'?'Reset your password':'Choose a new password' ?></h2>
<?php if($mode==='forgot'): ?>
  <?php if(!$smtp): ?><p class="page-description">Email recovery is unavailable on this installation. Contact your deployment administrator for help with your account.</p>
  <?php else: ?><p class="page-description">Enter your account email to request a password reset link.</p><form method="post" action="/forgot" class="stack"><?=csrf_field()?><label class="field"><span>Email address</span><input type="email" name="email" required autocomplete="username"></label><button class="btn primary full">Request reset link</button></form><?php endif;?>
<?php else: ?>
  <p class="page-description">Use 12 to 72 bytes for your new password.</p><form method="post" action="/reset" class="stack"><?=csrf_field()?><input type="hidden" name="token" value="<?=e($token)?>"><label class="field"><span>New password</span><input type="password" name="password" minlength="12" maxlength="72" required autocomplete="new-password"></label><label class="field"><span>Confirm new password</span><input type="password" name="password_confirmation" minlength="12" maxlength="72" required autocomplete="new-password"></label><button class="btn primary full">Update password</button></form>
<?php endif;?>
<p class="guest-link"><a href="/login">Return to sign in</a></p>
