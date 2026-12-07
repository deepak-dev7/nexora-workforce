<div class="error-panel"><span class="feature-icon lavender"><?=icon('circle-alert')?></span>
<h1><?=e($errorCode ? ($errorCode === 404 ? 'Page unavailable' : ($errorCode === 403 ? 'Access restricted' : 'Request unavailable')) : 'Employee profile')?></h1>
<p><?=e($message)?></p>
<div class="actions centered"><button class="btn secondary" type="button" data-go-back><?=icon('arrow-left')?> Go back</button><a class="btn primary" href="/">Open workspace</a></div></div>
