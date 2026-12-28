<?php if(!defined('CORE_BOOT')){http_response_code(404);exit;} $groups=array_column($config['groups'],'label','id');?>
<section class="card editor-panel tabs" data-size="sm"><?=\Core\Ui\Tabs::render([
['id'=>'schema-fields-tab','pane'=>'schema-fields','icon'=>'list-checks','label'=>t('فیلدهای محصول')],
['id'=>'schema-lists-tab','pane'=>'schema-lists','icon'=>'grid-3x3','label'=>t('لیست های کشویی')]
],'schema-fields-tab','editor-tabs two-tabs')?><div class="tab-content">
<div class="section-head"><div><h2><?=e(t('ساختار کاتالوگ'))?></h2><p><?=e(t('نسخه پیکربندی منبع'))?>: <?=e($config['config_revision'])?></p></div><a class="btn" data-variant="outline" href="<?=e(url('admin/catalog'))?>"><?=e(t('بازگشت به محصولات'))?></a></div>
<div role="tabpanel" tabindex="0" id="schema-fields" aria-labelledby="schema-fields-tab">
<div class="table-container" role="region" tabindex="0" aria-label="<?=e(t('فیلدهای محصول'))?>"><table class="table" id="catalog-fields" data-nik-grid><thead><tr><th class="all"><?=e(t('نام'))?></th><th><?=e(t('شناسه'))?></th><th class="dt-secondary"><?=e(t('گروه'))?></th><th><?=e(t('نوع'))?></th><th><?=e(t('الزامی'))?></th><th><?=e(t('وضعیت'))?></th></tr></thead><tbody>
<?php foreach($config['fields'] as $f):?><tr><td><?=e(t($f['label']))?></td><td dir="ltr"><?=e($f['key'])?></td><td><?=e(t($groups[$f['group']]))?></td><td dir="ltr"><?=e($f['type'])?></td><td><?=e($f['required']?'✓':'—')?></td><td><?=e(t($f['active']?'فعال':'غیرفعال'))?></td></tr><?php endforeach;?></tbody></table></div></div>
<div role="tabpanel" tabindex="0" id="schema-lists" aria-labelledby="schema-lists-tab" hidden>
<div class="table-container" role="region" tabindex="0" aria-label="<?=e(t('لیست های کشویی'))?>"><table class="table" id="catalog-lists" data-nik-grid><thead><tr><th class="all"><?=e(t('لیست'))?></th><th><?=e(t('نام'))?></th><th class="dt-secondary"><?=e(t('شناسه'))?></th><th><?=e(t('وضعیت'))?></th></tr></thead><tbody>
<?php foreach($config['lists'] as $id=>$list):foreach($list as $opt):?><tr><td dir="ltr"><?=e($id)?></td><td><?=e($opt['label'])?></td><td dir="ltr"><?=e($opt['id'])?></td><td><?=e(t($opt['active']?'فعال':'غیرفعال'))?></td></tr><?php endforeach;endforeach;?></tbody></table></div></div></div></section>
