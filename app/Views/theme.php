<?php if(!defined('CORE_BOOT')){http_response_code(404);exit;}use Core\Core\Theme; ?>
<section class="card" data-size="sm"><div class="card-content"><div class="section-head"><div><h2><?=e(t('سیستم طراحی سایت'))?></h2><p><?=e(t('رنگ ها و فونت ها به صورت سراسری اعمال می شوند. رنگ پنل مدیریت مستقل است.'))?></p></div></div>
<form method="post" action="<?=e(url('admin/theme'))?>" id="theme-form"><?=csrf_field()?>
<div class="grid grid-cols-12 gap-3 theme-colors">
<?php foreach(['primary_color'=>t('رنگ اصلی برند'),'accent_color'=>t('رنگ تاکیدی'),'background_color'=>t('پس زمینه صفحه'),'surface_color'=>t('سطح کارت ها'),'text_color'=>t('متن اصلی'),'muted_color'=>t('متن ثانویه'),'border_color'=>t('حاشیه'),'footer_color'=>t('پس زمینه فوتر')] as $k=>$label):?>
<div class="col-span-6 xl:col-span-3"><label class="label" for="<?=e($k)?>"><?=e(t($label))?></label><div class="theme-color"><input type="color" class="input color-input" name="<?=e($k)?>" id="<?=e($k)?>" value="<?=e($theme[$k])?>"><output class="ltr" data-color-output="<?=e($k)?>"><?=e($theme[$k])?></output></div></div><?php endforeach;?>
</div><hr><h2><?=e(t('تایپوگرافی'))?></h2><div class="grid grid-cols-12 gap-3">
<?php foreach(['public_font'=>t('فونت سراسری سایت'),'admin_font'=>t('فونت پنل مدیریت')] as $key=>$label):?><div class="col-span-12 md:col-span-6"><label class="label" for="<?=e($key)?>"><?=e(t($label))?></label><select class="select" name="<?=e($key)?>" id="<?=e($key)?>"><?php foreach(Theme::FONTS as $v=>$fontLabel):?><option value="<?=e($v)?>" <?=$theme[$key]===$v?'selected':''?>><?=e($fontLabel)?></option><?php endforeach;?></select></div><?php endforeach;?>
<div class="col-span-12"><label class="label" for="type_scale"><?=e(t('مقیاس اندازه نوشته های سایت'))?></label><select class="select" name="type_scale" id="type_scale"><?php foreach(['compact'=>t('فشرده'),'standard'=>t('استاندارد'),'large'=>t('درشت')] as $v=>$label):?><option value="<?=e($v)?>" <?=$theme['type_scale']===$v?'selected':''?>><?=e(t($label))?></option><?php endforeach;?></select></div>
</div><hr><div class="section-head"><h2><?=e(t('پیش نمایش زنده رنگ و فونت'))?></h2><button type="button" class="btn" id="theme-defaults" data-variant="outline"><?=e(t('بازنشانی رنگ های پیشنهادی'))?></button></div>
<div class="theme-sample" id="theme-sample">
<div class="theme-sample-bar"><b><?=e($site)?></b><span><?=e(t('منوی اصلی'))?></span></div><div class="theme-sample-card"><small><?=e(t('تایپوگرافی'))?></small><h3><?=e(t('عنوان نمونه / Sample headline'))?></h3><p><?=e(t('متن فارسی و عربی: کیفیت و طراحی · English · Русский текст'))?></p><div class="flex flex-wrap gap-2"><button type="button" class="btn sample-primary"><?=e(t('رنگ اصلی برند'))?></button><button type="button" class="btn sample-accent"><?=e(t('رنگ تاکیدی'))?></button></div></div>
<div class="theme-sample-footer"><?=e(t('فوتر'))?> · © <?=e($site)?></div></div>
<div class="mt-2" id="contrast-report" role="status"></div>
<?php if($auth->can('settings.manage')):?><div class="actions form-actions"><button type="submit" class="btn" data-variant="primary"><?=e(t('ذخیره تنظیمات ظاهر'))?></button></div><?php endif;?>
</form></div></section>
