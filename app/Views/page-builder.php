<?php if(!defined('CORE_BOOT')){http_response_code(404);exit;}
use Core\Services\Blocks;
$blockJson=$v['blocks_json']??json_value($p['blocks']??[]);
if($blockJson==='')$blockJson=json_value($p['blocks']??[]);
$mediaOptions=$mediaOptions??[];
$builderText=[];foreach(['انتخاب نوع بلوک','افزودن بلوک','انتخاب رسانه','بایگانی شده','بدون بلوک','جابجایی با کشیدن','انتقال به بالا','انتقال به پایین','حذف بلوک','تکثیر بلوک','حذف شود؟','انصراف','حذف','حداکثر 24 بلوک مجاز است.','بلوک ها بارگذاری نشدند.','تصویر انتخاب شده','رسانه ها تازه شدند.','بازخوانی رسانه ها ناموفق بود.'] as $label)$builderText[$label]=t($label);
?>
<div class="block-builder" id="block-builder" data-can-edit="<?=$can?'1':'0'?>" data-dir="<?=e(\Core\Core\Locale::languages()[\Core\Core\Locale::content()]['dir'])?>" data-lang="<?=e(\Core\Core\Locale::content())?>" data-media-url="<?=e(url('admin/media/options'))?>">
  <div class="section-head"><div><h2><?=e(t('صفحه ساز'))?></h2><p class="text-muted-foreground"><?=e(t('بلوک ها را انتخاب و مرتب کنید؛ محتوای ذخیره شده در پیش نمایش قابل مشاهده است.'))?></p></div><div class="builder-library-actions"><a class="btn" data-variant="outline" href="<?=e(url('admin/media'))?>" target="_blank" rel="noopener"><?=ui_icon('images')?><?=e(t('کتابخانه رسانه'))?></a><?php if($can):?><button type="button" class="btn" data-variant="outline" id="refresh-media"><?=ui_icon('refresh-cw')?><?=e(t('بازخوانی رسانه ها'))?></button><?php endif;?></div></div>
  <textarea id="blocks-json" name="blocks" hidden><?=e($blockJson)?></textarea>
  <textarea hidden id="blocks-schema"><?=e(json_value(Blocks::editorSchema()))?></textarea>
  <textarea hidden id="blocks-media"><?=e(json_value($mediaOptions))?></textarea>
  <textarea hidden id="blocks-text"><?=e(json_value($builderText))?></textarea>
  <div id="blocks-status" class="alert" role="status" hidden></div>
  <?php if($can):?><div class="block-addbar"><div><label class="sr-only" for="block-type"><?=e(t('انتخاب نوع بلوک'))?></label>
      <select class="select" id="block-type"><option value=""><?=e(t('انتخاب نوع بلوک'))?></option><?php foreach(Blocks::schema() as $key=>$def):?><option value="<?=e($key)?>"><?=e(t($def['label']))?></option><?php endforeach;?></select></div>
      <button type="button" class="btn" data-variant="outline" id="add-block"><?=ui_icon('plus')?><?=e(t('افزودن بلوک'))?></button></div><?php endif;?>
  <div id="block-list" class="block-list"></div><p id="blocks-empty" class="media-empty"><?=e(t('بدون بلوک'))?></p>
  <?php if($can):?><dialog class="dialog" id="delete-block-dialog" aria-labelledby="delete-block-title"><div><header><h2 id="delete-block-title"><?=e(t('حذف بلوک'))?></h2></header><section><p><?=e(t('حذف شود؟'))?></p></section><footer><button type="button" class="btn" data-variant="outline" data-dialog-close><?=e(t('انصراف'))?></button><button type="button" class="btn" data-variant="destructive" id="confirm-delete-block"><?=e(t('حذف'))?></button></footer><button type="button" class="btn" data-size="icon" data-variant="ghost" data-dialog-close aria-label="<?=e(t('بستن'))?>"><?=ui_icon('x')?></button></div></dialog><?php endif;?>
  <noscript><p class="alert" role="alert"><?=e(t('برای ویرایش بلوک ها جاوااسکریپت مرورگر را فعال کنید.'))?></p></noscript>
</div>
