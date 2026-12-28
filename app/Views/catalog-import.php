<?php if(!defined('CORE_BOOT')){http_response_code(404);exit;}
$labels=['new'=>'محصول جدید','update'=>'به روزرسانی','same'=>'بدون تغییر','conflict'=>'تعارض'];
$reasons=['local'=>'ویرایش محلی یا بایگانی','version'=>'نسخه منبع نامعتبر یا قدیمی','identity'=>'کد یا شناسه تکراری'];
?>
<section class="card" data-size="sm"><div class="card-content"><div class="section-head"><div><h2><?=e(t('ورود اطلاعات از Entry'))?></h2><p><?=e(t('فایل خروجی JSON نسخه 2.0 را بارگذاری کنید. فقط محصولات تایید شده وارد می شوند.'))?></p></div><a class="btn" href="<?=e(url('admin/catalog'))?>" data-variant="outline"><?=ui_icon('arrow-right')?><?=e(t('بازگشت به محصولات'))?></a></div>
<?php if(!empty($formError)):?><div class="alert" data-tone="danger" role="alert"><?=e($formError)?></div><?php endif;?>
<form method="post" enctype="multipart/form-data" action="<?=e(url('admin/catalog/preview'))?>"><?=csrf_field()?>
 <div class="catalog-upload"><div><label class="label" for="catalog-upload"><?=e(t('فایل JSON'))?></label><input id="catalog-upload" name="catalog" type="file" accept=".json,application/json" class="input" required><small><?=e(t('حداکثر ظرفیت برنامه'))?>: <bdi><?=e(number_format($limit/1048576,1))?> MB</bdi></small></div><button class="btn" data-variant="primary"><?=ui_icon('eye')?><?=e(t('بررسی و پیش نمایش'))?></button></div>
</form>
</div></section>
<?php if(isset($plan)):?><section class="card" data-size="sm"><div class="card-content">
<h2><?=e(t('نتیجه پیش نمایش ایمپورت'))?></h2>
<div class="catalog-metrics"><?php foreach($labels as $key=>$label):?><div class="card" data-size="sm"><div class="card-content"><strong><?=e($plan['counts'][$key]??0)?></strong><span><?=e(t($label))?></span></div></div><?php endforeach;?></div>
<p class="text-muted-foreground mt-3"><?=e(t('محصولات تایید نشده و رد شده که نادیده گرفته شدند'))?>: <?=e($plan['skipped'])?></p>
<?php if($plan['conflicts']):?><div class="alert" data-tone="warning" role="alert"><?=e(t('تعارض ها را در منبع اصلاح کنید. هیچ محصولی جایگزین نشده است.'))?></div><?php endif;?>
<?php if($plan['rows']):?><div class="table-container" role="region" tabindex="0" aria-label="<?=e(t('نتیجه پیش نمایش ایمپورت'))?>"><table class="table" id="catalog-plan-grid" data-nik-grid><thead><tr><th class="all dt-key"><?=e(t('نام محصول'))?></th><th><?=e(t('کد محصول'))?></th><th class="dt-secondary"><?=e(t('شناسه URL'))?></th><th><?=e(t('نسخه منبع'))?></th><th class="all"><?=e(t('وضعیت'))?></th><th class="dt-secondary"><?=e(t('توضیحات'))?></th></tr></thead><tbody>
<?php foreach($plan['rows'] as $row):?><tr><td><?=e($row['name'])?></td><td dir="ltr"><?=e($row['code']?:'—')?></td><td dir="ltr"><?=e($row['slug'])?></td><td><?=e($row['source_version'])?></td><td><span class="badge" data-tone="<?=$row['action']==='conflict'?'danger':($row['action']==='same'?'secondary':'success')?>"><?=e(t($labels[$row['action']]))?></span></td><td><?=e($row['reason']?t($reasons[$row['reason']]):'—')?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?>
<?php if(!empty($token)):?><div class="catalog-actions mt-3"><form method="post" action="<?=e(url('admin/catalog/cancel'))?>"><?=csrf_field()?><button class="btn" data-variant="outline"><?=e(t('انصراف'))?></button></form>
<form method="post" action="<?=e(url('admin/catalog/apply'))?>"><?=csrf_field()?><input type="hidden" name="token" value="<?=e($token)?>"><button class="btn" data-variant="primary"><?=ui_icon('check')?><?=e(t('تایید و اجرای ایمپورت'))?></button></form></div><?php endif;?>
</div></section><?php endif;?>
