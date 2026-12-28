<?php if(!defined('CORE_BOOT')){http_response_code(404);exit;} ?>
<section class="install-card card" data-size="sm"><div class="card-content">
<div class="kicker">CORE CMS · <?=e(CORE_VERSION)?></div><h1><?=e(t('راه اندازی اولیه سامانه'))?></h1>
<p class="text-muted-foreground"><?=e(t('پیش از شروع، یک دیتابیس خالی و یک کاربر متصل به آن در cPanel بسازید. این فرم فقط یک بار قابل تکمیل است.'))?></p>
<div class="req-grid"><?php foreach($requirements as $label=>$ok):?><div class="req"><span><?=e(t($label))?></span><span class="badge" data-tone="<?=$ok?'success':'danger'?>"><?=$ok?t('آماده'):t('نیازمند بررسی')?></span></div><?php endforeach;?></div>
<?php if(in_array(false,$requirements,true)):?><div class="alert" data-tone="warning"><?=e(t('ابتدا موارد بالا را در MultiPHP Manager یا تنظیمات هاست اصلاح کنید.'))?><br><?=e(t('برای نصب تازه، طبق راهنمای نصب فایل کلید محلی را در پوشه storage ایجاد کنید.'))?></div><?php else:?>
<form action="<?=e(url('install'))?>" method="post"><?=csrf_field()?>
<div class="form-section"><h2><?=e(t('۱. مشخصات برند'))?></h2><label class="label" for="site_name"><?=e(t('نام سایت'))?></label><input class="input" id="site_name" name="site_name" required maxlength="120" placeholder="NIKSA Paint"></div>
<div class="form-section"><h2><?=e(t('۲. اتصال به دیتابیس'))?></h2><div class="grid grid-cols-12 gap-3">
<div class="col-span-12 md:col-span-8"><label class="label" for="db_host"><?=e(t('میزبان'))?></label><input class="input ltr" id="db_host" name="db_host" value="localhost" required></div>
<div class="col-span-12 md:col-span-4"><label class="label" for="db_port"><?=e(t('پورت'))?></label><input class="input ltr" id="db_port" name="db_port" inputmode="numeric" value="3306" required></div>
<div class="col-span-12 md:col-span-6"><label class="label" for="db_name"><?=e(t('نام دیتابیس'))?></label><input class="input ltr" id="db_name" name="db_name" required></div>
<div class="col-span-12 md:col-span-6"><label class="label" for="db_user"><?=e(t('نام کاربر دیتابیس'))?></label><input class="input ltr" id="db_user" name="db_user" required autocomplete="off"></div>
<div class="col-span-12"><label class="label" for="db_password"><?=e(t('رمز کاربر دیتابیس'))?></label><input class="input ltr" id="db_password" name="db_password" type="password" autocomplete="new-password" required></div>
</div></div>
<div class="form-section"><h2><?=e(t('۳. حساب مالک'))?></h2><div class="grid grid-cols-12 gap-3">
<div class="col-span-12 md:col-span-6"><label class="label" for="display_name"><?=e(t('نام نمایشی'))?></label><input class="input" id="display_name" name="display_name" required></div>
<div class="col-span-12 md:col-span-6"><label class="label" for="username"><?=e(t('نام کاربری انگلیسی'))?></label><input class="input ltr" id="username" name="username" autocomplete="username" required></div>
<div class="col-span-12"><label class="label" for="email"><?=e(t('ایمیل'))?></label><input class="input ltr" id="email" name="email" type="email" required></div>
<div class="col-span-12 md:col-span-6"><label class="label" for="password"><?=e(t('رمز عبور (حداقل 12 کاراکتر انگلیسی)'))?></label><input class="input ltr" id="password" name="password" type="password" minlength="12" maxlength="72" autocomplete="new-password" required></div>
<div class="col-span-12 md:col-span-6"><label class="label" for="password_confirm"><?=e(t('تکرار رمز'))?></label><input class="input ltr" id="password_confirm" name="password_confirm" type="password" minlength="12" maxlength="72" autocomplete="new-password" required></div>
<div class="col-span-12"><label class="label" for="setup_code"><?=e(t('کد نصب اولیه'))?></label><input class="input ltr" id="setup_code" name="setup_code" type="password" required autocomplete="off"><small class="text-xs text-muted-foreground"><?=e(t('کد اختصاصی فایل کلید محلی است و رمز ورود نیست.'))?></small></div>
</div></div>
<button class="btn w-full" type="submit" data-variant="primary"><?=e(t('راه اندازی هسته CMS'))?></button>
</form>
<?php endif;?>
</div></section>
