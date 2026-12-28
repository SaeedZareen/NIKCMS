<?php if(!defined('CORE_BOOT')){http_response_code(404);exit;} ?>
<section class="card public-card" data-size="sm"><div class="card-content">
<div class="kicker">CORE CMS · <?=e(CORE_VERSION)?></div><h1><?=e(t('ارتقای ساختار دیتابیس'))?></h1>
<p><?=e(t('نسخه فعلی'))?> <b class="ltr"><?=e($currentVersion)?></b> <?=e(t('به'))?> <b class="ltr"><?=e($targetVersion)?></b> <?=e(t('ارتقا پیدا می کند. اطلاعات نصب، کاربران و صفحات حفظ می شوند.'))?></p>
<div class="alert" data-tone="warning"><?=e(t('قبل از ادامه از فایل ها و دیتابیس اختصاصی سایت در cPanel بکاپ بگیرید. انتشار سایت تا پایان ارتقا متوقف است.'))?></div>
<?php if($user&&$user['role_key']==='owner'):?>
<form method="post" action="<?=e(url('upgrade'))?>"><?=csrf_field()?>
<div class="flex items-center gap-2 mb-3"><input type="checkbox" class="input" id="backup" name="backup" value="1" required><label class="label" for="backup"><?=e(t('بکاپ فایل ها و دیتابیس را تهیه کرده ام.'))?></label></div>
<button class="btn" type="submit" data-variant="primary"><?=e(t('اجرای ارتقا'))?></button>
</form>
<?php else:?><a class="btn" href="<?=e(url('login'))?>" data-variant="primary"><?=e(t('ورود مالک سامانه'))?></a><?php endif;?>
<?php if($user):?><form class="mt-3" action="<?=e(url('logout'))?>" method="post"><?=csrf_field()?><button class="btn" data-variant="outline"><?=e(t('خروج از حساب'))?></button></form><?php endif;?>
</div></section>
