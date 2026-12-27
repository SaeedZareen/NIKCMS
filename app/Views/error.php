<?php if(!defined('CORE_BOOT')){http_response_code(404);exit;} ?>
<section class="error-card panel"><div class="kicker ltr">HTTP <?=e($status)?></div><h1><?=e(t('امکان ادامه وجود ندارد'))?></h1><p><?=e($message)?></p><div class="actions"><a class="btn btn-outline-primary" href="<?=e(url(\Core\Core\Config::installed()?'admin':'install'))?>"><?=e(t('بازگشت به سامانه'))?></a></div></section>
