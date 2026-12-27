<?php if(!defined('CORE_BOOT')){http_response_code(404);exit;}
$rev=(int)$state['current_revision'];$pub=$state['published_revision']===null?null:(int)$state['published_revision'];
$data=$attempt??$state['payload'];$canEdit=$auth->can('layout.edit');$canPublish=$auth->can('layout.publish');
$toggle=\Core\Ui\LayoutFields::toggle(...);$field=\Core\Ui\LayoutFields::field(...);$links=\Core\Ui\LayoutFields::links(...);
?>
<div class="layout-status card mb-3" data-size="sm"><div class="card-content"><div class="flex flex-wrap gap-3 items-center justify-between"><div><div class="kicker"><?=e(t('چیدمان و منوها'))?></div><h2 class="mb-1"><?=e(t('قالب مشترک سایت'))?></h2><p class="text-muted-foreground mb-0"><?=e(t('چیدمان سراسری با انتشار مستقل از محتوای صفحات.'))?></p></div><div class="flex flex-wrap gap-2"><span class="badge border" data-tone="light"><?=e(t('پیش نویس'))?> <?=e($rev)?></span><span class="badge" data-tone="<?=$pub===null?'secondary':'success'?>"><?=$pub===null?t('منتشر نشده'):e(t('منتشر شده: ')).e($pub)?></span></div></div></div></div>
<?php if(!empty($formError)):?><div class="alert" role="alert" data-variant="destructive"><?=e(t($formError))?><?php if($expected!==null&&$expected!==$rev):?> <?=e(t('برای جلوگیری از بازنویسی، صفحه را تازه کنید.'))?><?php endif;?> <?=e(t('در صورت انتخاب قبلی فایل لوگو، دوباره آن را انتخاب کنید.'))?></div><?php endif;?>
<textarea id="layout-data" hidden><?=e(json_value($data))?></textarea>
<textarea id="layout-fallback" hidden><?=e(json_value($state['payload']))?></textarea>
<textarea id="layout-pages" hidden><?=e(json_value($pages))?></textarea>
<textarea id="layout-preset" hidden><?=e(json_value($preset))?></textarea>
<form action="<?=e(url('admin/layout/save'))?>" method="post" enctype="multipart/form-data" id="layout-form" data-draft-form data-invalid="<?=!empty($formError)?'true':'false'?>">
<?=csrf_field()?><input type="hidden" name="revision" value="<?=e($expected??$rev)?>"><input type="hidden" name="payload" id="layout-payload">
<section class="card layout-editor-panel tabs" data-size="sm">
<?=\Core\Ui\Tabs::render([
    ['id'=>'tab-header','pane'=>'pane-header','icon'=>'layout-navbar','label'=>t('هدر و منو')],
    ['id'=>'tab-topbar','pane'=>'pane-topbar','icon'=>'browser','label'=>t('نوار بالا')],
    ['id'=>'tab-footer','pane'=>'pane-footer','icon'=>'layout-bottombar','label'=>t('فوتر')],
    ['id'=>'tab-sidebar','pane'=>'pane-sidebar','icon'=>'layout-sidebar','label'=>t('سایدبار')],
    ['id'=>'tab-main','pane'=>'pane-main','icon'=>'maximize','label'=>t('ساختار صفحه')]
], 'tab-header', 'layout-tabs', 'layout-tabs')?>
<fieldset id="layout-fields" <?=!$canEdit?'disabled':''?>>
<div class="tab-content">
<div class="tab-panel" id="pane-header" role="tabpanel" aria-labelledby="tab-header" tabindex="0">
<div class="region-heading"><div><h2><?=e(t('هدر اصلی'))?></h2><p><?=e(t('لوگو، منوی چند سطحی و دکمه اصلی سایت.'))?></p></div><?php $toggle('header.enabled',t('نمایش هدر'));?></div>
<div class="grid grid-cols-12 gap-3">
<div class="col-span-12 md:col-span-6"><?php $field('header.label',t('نام نمایشی برند'),'text',t('در صورت خالی بودن، نام سایت استفاده می شود.'));?></div>
<div class="col-span-12 md:col-span-6"><label class="label" for="logo"><?=e(t('لوگوی برند'))?></label><input id="logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp" class="input"><div class="text-xs text-muted-foreground"><?=e(t('PNG، JPG یا WebP؛ حداکثر 2 مگابایت.'))?></div><div class="logo-preview-wrap mt-2"><img id="logo-preview" alt="<?=e(t('لوگوی ذخیره شده'))?>" hidden data-base="<?=e(url('layout/logo',['preview'=>'1','id'=>'']))?>"><button class="btn" type="button" id="remove-logo" data-variant="outline" data-size="sm"><?=ui_icon('trash')?><span><?=e(t('حذف لوگو از پیش نویس'))?></span></button></div></div>
<div class="col-span-12"><?php $toggle('header.sticky',t('هدر ثابت هنگام پیمایش'));?></div>
</div>
<hr><?php $links('header.menu',t('منوی اصلی'),12,true);?>
<hr><h3><?=e(t('دکمه اصلی هدر'))?></h3><div id="cta-editor"></div><hr><div class="section-head"><h3><?=e(t('جستجوی سایت'))?></h3><?php $toggle('header.search.enabled',t('نمایش آیکن جستجو'));?></div><div id="search-editor" class="mt-2"></div><div class="text-xs text-muted-foreground"><?=e(t('پس از تعریف صفحه جستجو، مقصد آن را انتخاب کنید.'))?></div>
</div>
<div class="tab-panel" hidden id="pane-topbar" role="tabpanel" aria-labelledby="tab-topbar" tabindex="0">
<div class="region-heading"><div><h2><?=e(t('نوار بالای سایت'))?></h2><p><?=e(t('شماره تماس و پیوندهای سازمانی بالای هدر.'))?></p></div><?php $toggle('topbar.enabled',t('نمایش نوار بالا'));?></div>
<div class="grid grid-cols-12 gap-3"><div class="col-span-12"><?php $field('topbar.phone',t('شماره تلفن'),'tel');?></div></div><hr><?php $links('topbar.links',t('پیوندهای نوار بالا'),8);?><hr><div class="section-head"><h3><?=e(t('انتخاب زبان'))?></h3><?php $toggle('topbar.language.enabled',t('نمایش آیکن زبان'));?></div><div id="language-editor" class="mt-2"></div>
</div>
<div class="tab-panel" hidden id="pane-footer" role="tabpanel" aria-labelledby="tab-footer" tabindex="0">
<div class="region-heading"><div><h2><?=e(t('فوتر سه ستونه'))?></h2><p><?=e(t('برند، دسترسی سریع، اطلاعات تماس و حقوق نشر.'))?></p></div><?php $toggle('footer.enabled',t('نمایش فوتر'));?></div>
<div class="grid grid-cols-12 gap-3"><div class="col-span-12 md:col-span-6"><?php $field('footer.tagline',t('شعار یا معرفی برند'),'textarea');?></div><div class="col-span-12 md:col-span-6"><?php $field('footer.address',t('نشانی'),'textarea');?></div><div class="col-span-12 md:col-span-6"><?php $field('footer.phone',t('تلفن'),'tel');?></div><div class="col-span-12 md:col-span-6"><?php $field('footer.email',t('ایمیل'),'email');?></div><div class="col-span-12"><?php $field('footer.copyright',t('متن حقوق نشر'));?></div></div>
<hr><?php $links('footer.quick',t('دسترسی سریع'),24);?><hr><?php $links('footer.social',t('شبکه های اجتماعی'),8);?><hr><?php $links('footer.legal',t('پیوندهای حقوقی و انتهایی'),8);?>
</div>
<div class="tab-panel" hidden id="pane-sidebar" role="tabpanel" aria-labelledby="tab-sidebar" tabindex="0">
<div class="region-heading"><div><h2><?=e(t('سایدبار صفحات'))?></h2><p><?=e(t('ستون جانبی فقط در صفحات محتوایی؛ صفحه اصلی بدون سایدبار است.'))?></p></div></div>
<div class="grid grid-cols-12 gap-3"><div class="col-span-12 md:col-span-6"><label for="sidebar-position" class="label"><?=e(t('موقعیت'))?></label><select class="select" id="sidebar-position" data-bind="sidebar.position"><option value="none"><?=e(t('بدون سایدبار'))?></option><option value="right"><?=e(t('سمت راست'))?></option><option value="left"><?=e(t('سمت چپ'))?></option></select></div><div class="col-span-12 md:col-span-6 self-end"><?php $toggle('sidebar.mobile',t('نمایش در موبایل'));?></div><div class="col-span-12"><?php $field('sidebar.title',t('عنوان'));?></div><div class="col-span-12"><?php $field('sidebar.text',t('متن کوتاه'),'textarea');?></div></div>
<hr><?php $links('sidebar.links',t('پیوندهای سایدبار'),12);?>
</div>
<div class="tab-panel" hidden id="pane-main" role="tabpanel" aria-labelledby="tab-main" tabindex="0">
<div class="region-heading"><div><h2><?=e(t('ساختار صفحه'))?></h2><p><?=e(t('عرض ناحیه اصلی سایت و چیدمان پاسخگو.'))?></p></div></div>
<div class="grid grid-cols-12 gap-3"><div class="col-span-12"><label for="main-width" class="label"><?=e(t('عرض محتوا'))?></label><select class="select" id="main-width" data-bind="main.width"><option value="wide"><?=e(t('عریض (1320px)'))?></option><option value="normal"><?=e(t('معمولی (1120px)'))?></option><option value="fluid"><?=e(t('تمام عرض'))?></option></select></div></div>
</div>
</div></fieldset></section>
<?php if($canEdit):?><div class="layout-actions card mt-3" data-size="sm"><div class="card-content"><div class="flex flex-wrap gap-2 items-center"><button type="submit" class="btn" id="save-layout" disabled data-variant="primary"><?=ui_icon('device-floppy')?><span><?=e(t('ذخیره پیش نویس چیدمان'))?></span></button><button type="button" class="btn" data-dialog-open="presetModal" data-variant="outline"><?=ui_icon('grid-dots')?><span><?=e(t('الگوی نیکسا پینت'))?></span></button><span class="text-amber-700 ms-auto" data-dirty-note hidden><?=e(t('تغییرات ذخیره نشده است.'))?></span></div></div></div><?php endif;?>
<noscript><div class="alert" data-tone="warning"><?=e(t('برای ویرایش چیدمان جاوا اسکریپت مرورگر را فعال کنید.'))?></div></noscript>
</form>
<section class="card mt-3" data-size="sm"><div class="card-content"><div class="section-head"><h2><?=e(t('پیش نمایش و انتشار'))?></h2><a href="<?=e(url('admin/layout/preview'))?>" class="btn" target="_blank" rel="noopener" data-variant="outline"><?=ui_icon('eye')?><span><?=e(t('پیش نمایش ذخیره شده'))?></span></a></div>
<p class="text-muted-foreground"><?=e(t('انتشار فقط روی آخرین پیش نویس ذخیره شده انجام می شود. مقصدهایی که صفحه منتشر شده ندارند، در سایت عمومی مخفی می مانند.'))?></p>
<div class="flex flex-wrap gap-2">
<?php if($rev>0&&$canPublish):?><form action="<?=e(url('admin/layout/publish'))?>" method="post"><?=csrf_field()?><input type="hidden" name="revision" value="<?=e($rev)?>"><button class="btn" data-requires-saved data-variant="primary"><?=ui_icon('circle-check')?><span><?=e(t('انتشار چیدمان'))?></span></button></form>
<?php if($pub!==null):?><form action="<?=e(url('admin/layout/unpublish'))?>" method="post"><?=csrf_field()?><input type="hidden" name="revision" value="<?=e($rev)?>"><button class="btn" data-requires-saved data-variant="outline"><?=e(t('لغو انتشار چیدمان'))?></button></form><?php endif;endif;?></div>
</div></section>
<section class="card mt-3" data-size="sm"><div class="card-content"><h2><?=e(t('تاریخچه چیدمان'))?></h2><?php if(!$history):?><p class="text-muted-foreground mb-0"><?=e(t('هنوز نسخه ای ذخیره نشده است.'))?></p><?php else:?><div class="table-container" tabindex="0" role="region" aria-label="<?=e(t('تاریخچه چیدمان'))?>"><table class="table" id="layout-history-grid" data-nik-grid><thead><tr><th class="all dt-key"><?=e(t('نسخه'))?></th><th><?=e(t('ویرایشگر'))?></th><th class="dt-ltr-head"><?=e(t('زمان'))?></th><th class="all dt-action"><?=e(t('اقدام'))?></th></tr></thead><tbody><?php foreach($history as $row):?><tr><td><span class="table-value-group"><span><?=e($row['revision'])?></span><?=$pub===(int)$row['revision']?'<span class="badge" data-tone="success">'.e(t('منتشر شده')).'</span>':''?></span></td><td><?=e($row['display_name']??'—')?></td><td class="dt-date" data-order="<?=e($row['created_at'])?>"><?=e(display_time($row['created_at'],$settings->get('timezone')))?></td><td class="dt-action-cell"><?php if($canEdit&&(int)$row['revision']!==$rev):?><form method="post" action="<?=e(url('admin/layout/restore'))?>"><?=csrf_field()?><input type="hidden" name="revision" value="<?=e($rev)?>"><input type="hidden" name="from" value="<?=e($row['revision'])?>"><button class="btn" data-requires-saved data-variant="outline" data-size="sm"><?=e(t('بازیابی به عنوان پیش نویس جدید'))?></button></form><?php endif;?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></div></section>
<?php if($canEdit):?><dialog class="dialog" id="presetModal" aria-labelledby="preset-title"><div><header><h2 id="preset-title"><?=e(t('بارگذاری الگوی نیکسا'))?></h2></header><section><p><?=e(t('ساختار منوها و اجزای فعلی فرم با الگوی نیکسا جایگزین می شود. اطلاعات ذخیره شده تا زمان ذخیره پیش نویس جدید تغییر نمی کنند. برای پیوندها باید مقصد واقعی انتخاب شود.'))?></p></section><footer><button type="button" class="btn" data-dialog-close data-variant="outline"><?=e(t('انصراف'))?></button><button type="button" id="load-preset" class="btn" data-dialog-close><?=e(t('بارگذاری الگو'))?></button></footer><button type="button" class="btn" data-dialog-close data-size="icon" data-variant="ghost" aria-label="<?=e(t('بستن'))?>"><?=ui_icon('x')?></button></div></dialog><?php endif;?>
