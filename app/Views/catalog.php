<?php if(!defined('CORE_BOOT')){http_response_code(404);exit;}?>
<section class="card" data-size="sm"><div class="card-content">
 <div class="section-head catalog-heading"><div><h2><?=e(t('کاتالوگ محصولات'))?></h2><p><?=e(t('اطلاعات ساختاری محصولات، مستقل از قالب سایت.'))?></p></div><div class="catalog-actions">
 <a class="btn" data-variant="outline" href="<?=e(url('admin/catalog/schema'))?>"><?=ui_icon('grid-3x3')?><span><?=e(t('ساختار کاتالوگ'))?></span></a>
 <?php if($auth->can('catalog.import')):?><a class="btn" data-variant="outline" href="<?=e(url('admin/catalog/import'))?>"><?=ui_icon('file-spreadsheet')?><span><?=e(t('ایمپورت کاتالوگ'))?></span></a><?php endif;?>
 <?php if($auth->can('catalog.edit')):?><a class="btn" data-variant="primary" href="<?=e(url('admin/catalog/new'))?>"><?=ui_icon('plus')?><span><?=e(t('محصول جدید'))?></span></a><?php endif;?>
 </div></div>
 <?php if(!$rows):?><div class="empty"><header><figure><?=ui_icon('grid-3x3')?></figure><p><?=e(t('هنوز محصولی ثبت نشده است.'))?></p></header></div>
 <?php else:?><div class="table-container" role="region" tabindex="0" aria-label="<?=e(t('محصولات'))?>"><table id="catalog-grid" class="table" data-nik-grid>
 <thead><tr><th class="all dt-key"><?=e(t('نام محصول'))?></th><th class="dt-secondary"><?=e(t('نام انگلیسی'))?></th><th class="dt-ltr-head"><?=e(t('کد محصول'))?></th><th class="dt-status"><?=e(t('وضعیت'))?></th><th><?=e(t('نسخه'))?></th><th class="dt-secondary"><?=e(t('نسخه منبع'))?></th><th class="min-desktop dt-ltr-head"><?=e(t('آخرین تغییر'))?></th><th class="all dt-action"><?=e(t('عملیات'))?></th></tr></thead><tbody>
 <?php foreach($rows as $r):?><tr><td><?=e($r['name_fa'])?></td><td dir="ltr"><?=e($r['name_en']?:'—')?></td><td dir="ltr"><?=e($r['code']?:'—')?></td><td><span class="badge" data-tone="<?=$r['archived']?'secondary':'success'?>"><?=e(t($r['archived']?'بایگانی شده':'فعال'))?></span></td><td><?=e($r['revision'])?></td><td><?=e($r['source_version']??'—')?></td><td class="dt-date" data-order="<?=e($r['updated_at'])?>"><?=e(display_time($r['updated_at'],$settings->get('timezone')))?></td><td class="dt-action-cell"><a class="btn" data-variant="outline" data-size="icon-sm" href="<?=e(url('admin/catalog/edit',['id'=>$r['id']]))?>" aria-label="<?=e(t('مشاهده / ویرایش'))?>" title="<?=e(t('مشاهده / ویرایش'))?>"><?=ui_icon('square-pen')?></a></td></tr><?php endforeach;?>
 </tbody></table></div><?php endif;?>
</div></section>
