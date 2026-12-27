<?php if(!defined('CORE_BOOT')){http_response_code(404);exit;} ?>
<section class="install-card card"><div class="card-body">
<div class="kicker">CORE CMS · <?=e(CORE_VERSION)?></div><h1><?=e(t('راه اندازی اولیه سامانه'))?></h1>
<p class="text-secondary"><?=e(t('پیش از شروع، یک دیتابیس خالی و یک کاربر متصل به آن در cPanel بسازید. این فرم فقط یک بار قابل تکمیل است.'))?></p>
<div class="req-grid"><?php foreach($requirements as $label=>$ok):?><div class="req"><span><?=e(t($label))?></span><span class="badge <?=$ok?'text-bg-success':'text-bg-danger'?>"><?=$ok?t('آماده'):t('نیازمند بررسی')?></span></div><?php endforeach;?></div>
<?php if(in_array(false,$requirements,true)):?><div class="alert alert-warning"><?=e(t('ابتدا موارد بالا را در MultiPHP Manager یا تنظیمات هاست اصلاح کنید.'))?><br><?=e(t('برای نصب تازه، طبق راهنمای نصب فایل کلید محلی را در پوشه storage ایجاد کنید.'))?></div><?php else:?>
<form action="<?=e(url('install'))?>" method="post"><?=csrf_field()?>
<div class="form-section"><h2><?=e(t('۱. مشخصات برند'))?></h2><label class="form-label" for="site_name"><?=e(t('نام سایت'))?></label><input class="form-control" id="site_name" name="site_name" required maxlength="120" placeholder="NIKSA Paint"></div>
<div class="form-section"><h2><?=e(t('۲. اتصال به دیتابیس'))?></h2><div class="row g-3">
<div class="col-md-8"><label class="form-label" for="db_host"><?=e(t('میزبان'))?></label><input class="form-control ltr" id="db_host" name="db_host" value="localhost" required></div>
<div class="col-md-4"><label class="form-label" for="db_port"><?=e(t('پورت'))?></label><input class="form-control ltr" id="db_port" name="db_port" inputmode="numeric" value="3306" required></div>
<div class="col-md-6"><label class="form-label" for="db_name"><?=e(t('نام دیتابیس'))?></label><input class="form-control ltr" id="db_name" name="db_name" required></div>
<div class="col-md-6"><label class="form-label" for="db_user"><?=e(t('نام کاربر دیتابیس'))?></label><input class="form-control ltr" id="db_user" name="db_user" required autocomplete="off"></div>
<div class="col-12"><label class="form-label" for="db_password"><?=e(t('رمز کاربر دیتابیس'))?></label><input class="form-control ltr" id="db_password" name="db_password" type="password" autocomplete="new-password" required></div>
</div></div>
<div class="form-section"><h2><?=e(t('۳. حساب مالک'))?></h2><div class="row g-3">
<div class="col-md-6"><label class="form-label" for="display_name"><?=e(t('نام نمایشی'))?></label><input class="form-control" id="display_name" name="display_name" required></div>
<div class="col-md-6"><label class="form-label" for="username"><?=e(t('نام کاربری انگلیسی'))?></label><input class="form-control ltr" id="username" name="username" autocomplete="username" required></div>
<div class="col-12"><label class="form-label" for="email"><?=e(t('ایمیل'))?></label><input class="form-control ltr" id="email" name="email" type="email" required></div>
<div class="col-md-6"><label class="form-label" for="password"><?=e(t('رمز عبور (حداقل 12 کاراکتر انگلیسی)'))?></label><input class="form-control ltr" id="password" name="password" type="password" minlength="12" maxlength="72" autocomplete="new-password" required></div>
<div class="col-md-6"><label class="form-label" for="password_confirm"><?=e(t('تکرار رمز'))?></label><input class="form-control ltr" id="password_confirm" name="password_confirm" type="password" minlength="12" maxlength="72" autocomplete="new-password" required></div>
<div class="col-12"><label class="form-label" for="setup_code"><?=e(t('کد نصب اولیه'))?></label><input class="form-control ltr" id="setup_code" name="setup_code" type="password" required autocomplete="off"><small class="form-text"><?=e(t('کد اختصاصی فایل کلید محلی است و رمز ورود نیست.'))?></small></div>
</div></div>
<button class="btn btn-primary w-100" type="submit"><?=e(t('راه اندازی هسته CMS'))?></button>
</form>
<?php endif;?>
</div></section>
