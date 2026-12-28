<?php if(!defined('CORE_BOOT')){http_response_code(404);exit;} $can=$auth->can('content.edit');?>
<?php if($can):?>
<section class="card mb-3" data-size="sm"><div class="card-content"><h2><?=e(t('بارگذاری رسانه'))?></h2>
<p class="text-muted-foreground"><?=e(t('تصویر JPG، PNG، WebP یا سند PDF؛ حداکثر 2 مگابایت.'))?></p>
<form method="post" enctype="multipart/form-data" action="<?=e(url('admin/media/upload'))?>"><?=csrf_field()?>
<div class="media-upload-grid"><div><label class="label" for="media-label"><?=e(t('نام رسانه'))?></label><input id="media-label" name="label" class="input" required maxlength="160"></div>
<div><label class="label" for="media-file"><?=e(t('فایل رسانه'))?></label><input id="media-file" name="upload" type="file" class="input" accept="image/png,image/jpeg,image/webp,application/pdf" required></div>
<button type="submit" class="btn" data-variant="primary"><?=ui_icon('plus')?><?=e(t('ثبت رسانه'))?></button></div>
</form></div></section><?php endif;?>
<section class="card" data-size="sm"><div class="card-content"><h2><?=e(t('کتابخانه رسانه'))?></h2><p class="text-muted-foreground"><?=e(t('رسانه های بایگانی شده در نسخه های قبلی و صفحات منتشر شده حفظ می شوند.'))?></p>
<?php if(!$rows):?><p class="media-empty"><?=e(t('هنوز رسانه ای ثبت نشده است.'))?></p><?php else:?>
<div class="table-container" tabindex="0" role="region" aria-label="<?=e(t('کتابخانه رسانه'))?>"><table class="table" id="media-grid" data-nik-grid><thead><tr><th class="all"><?=e(t('نام رسانه'))?></th><th><?=e(t('نوع فایل'))?></th><th><?=e(t('حجم (KB)'))?></th><th><?=e(t('وضعیت'))?></th><th class="dt-ltr-head"><?=e(t('زمان'))?></th><th class="all dt-action"><?=e(t('عملیات'))?></th></tr></thead><tbody>
<?php foreach($rows as $r):?><tr><td><?=e($r['label'])?></td><td dir="ltr"><?=e(\Core\Services\MediaStore::MIME[$r['mime']]??'—')?></td><td data-order="<?=e($r['size_bytes'])?>"><?=e(number_format($r['size_bytes']/1024,1))?></td><td><span class="badge" data-variant="secondary"><?=e(t($r['archived']?'بایگانی شده':'فعال'))?></span></td><td class="dt-date" data-order="<?=e($r['created_at'])?>"><?=e(display_time($r['created_at'],$settings->get('timezone')))?></td>
<td class="dt-action-cell"><div class="button-group media-actions"><a class="btn" data-size="icon" data-variant="outline" aria-label="<?=e(t('مشاهده رسانه'))?>" title="<?=e(t('مشاهده رسانه'))?>" target="_blank" rel="noopener" href="<?=e(url('admin/media/view',['id'=>$r['id']]))?>"><?=ui_icon('eye')?></a>
<?php if($can):?><form method="post" action="<?=e(url('admin/media/archive'))?>"><?=csrf_field()?><input type="hidden" name="id" value="<?=e($r['id'])?>"><input type="hidden" name="archived" value="<?=$r['archived']?'0':'1'?>"><button class="btn" data-size="icon" data-variant="outline" type="submit" title="<?=e(t($r['archived']?'فعال سازی':'بایگانی'))?>" aria-label="<?=e(t($r['archived']?'فعال سازی':'بایگانی'))?>"><?=ui_icon($r['archived']?'refresh-cw':'folder-open')?></button></form><?php endif;?></div></td></tr><?php endforeach;?>
</tbody></table></div><?php endif;?></div></section>
