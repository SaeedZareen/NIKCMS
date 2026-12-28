<?php if(!defined('CORE_BOOT')){http_response_code(404);exit;}
use Core\Ui\Tabs;
$p=$product??null;$id=$p['id']??'';$revision=(int)($p['revision']??0);
$readOnly=!$auth->can('catalog.edit')||!empty($p['archived'])||($p&&(int)$p['shown_revision']!==$revision);
$groups=[];foreach($config['groups'] as $g)$groups[$g['id']]=['id'=>$g['id'],'label'=>t($g['label']),'fields'=>[]];
$groups['summary']=['id'=>'summary','label'=>t('توضیح کوتاه محصول'),'fields'=>[]];
$groups['packaging-ui']=['id'=>'packaging-ui','label'=>t('بسته بندی و فام'),'fields'=>[]];
foreach($config['fields'] as $f){if(!$f['active'])continue;$group=$f['key']==='short_description'?'summary':(in_array($f['key'],['packaging','colors','gallery'],true)?'packaging-ui':$f['group']);$f['label']=t($f['label']);$groups[$group]['fields'][]=$f;}
$order=['identity','summary','features','packaging-ui','technical','usage','docs'];$sorted=[];foreach($order as $g)if(!empty($groups[$g]['fields']))$sorted[]=$groups[$g];foreach($groups as $g)if(!in_array($g['id'],$order,true)&&$g['fields'])$sorted[]=$g;
$tabs=[];foreach($sorted as $i=>$g)$tabs[]=['id'=>'catalog-tab-'.$i,'pane'=>'catalog-pane-'.$i,'icon'=>['file-text','list-checks','grid-3x3','images','settings','circle-help','file-text'][$i%7],'label'=>$g['label']];
$choices=[];foreach($related as $r)if($r['id']!==$id)$choices[]=['id'=>$r['id'],'label'=>$r['name_fa'],'archived'=>(bool)$r['archived']];
$model=['groups'=>$sorted,'lists'=>$config['lists'],'values'=>$values,'media'=>$media,'related'=>$choices,'readonly'=>$readOnly];
?>
<div class="section-head"><div><?php if($p):?><span class="badge" data-tone="secondary"><?=e(t('نسخه'))?> <?=e($p['shown_revision'])?></span> <span class="badge" data-tone="<?=$p['archived']?'secondary':'success'?>"><?=e(t($p['archived']?'بایگانی شده':'فعال'))?></span><?php endif;?></div><a class="btn" data-variant="outline" href="<?=e(url('admin/catalog'))?>"><?=e(t('بازگشت به محصولات'))?></a></div>
<?php if(!empty($formError)):?><div class="alert" data-tone="danger" role="alert"><?=e($formError)?></div><?php endif;?>
<section class="card editor-panel tabs catalog-editor-panel" data-size="sm">
<?=Tabs::render($tabs,$tabs[0]['id'],'editor-tabs catalog-tabs layout-tabs')?>
<form action="<?=e(url('admin/catalog/save'))?>" method="post" id="catalog-edit-form">
<?=csrf_field()?><input type="hidden" name="id" value="<?=e($id)?>"><input type="hidden" name="revision" value="<?=e($revision)?>"><input type="hidden" name="values_json" id="catalog-values">
<textarea hidden id="catalog-model"><?=e(json_value($model))?></textarea>
<div class="tab-content"><?php foreach($sorted as $i=>$g):?><div role="tabpanel" id="catalog-pane-<?=$i?>" aria-labelledby="catalog-tab-<?=$i?>" tabindex="0" <?=$i?'hidden':''?>><div class="catalog-fields" data-catalog-fields="<?=$i?>"></div></div><?php endforeach;?></div>
<?php if(!$readOnly):?><div class="editor-form-footer"><button class="btn" data-variant="primary" id="catalog-save" disabled><?=ui_icon('save')?><span><?=e(t('ذخیره محصول'))?></span></button></div><?php endif;?>
</form></section>
<?php if($p&&$history):?><section class="card" data-size="sm"><div class="card-content"><div class="section-head"><h2><?=e(t('تاریخچه نسخه ها'))?></h2>
<?php if($auth->can('catalog.edit')):?><form method="post" action="<?=e(url('admin/catalog/archive'))?>"><?=csrf_field()?><input type="hidden" name="id" value="<?=e($id)?>"><input type="hidden" name="revision" value="<?=e($revision)?>"><input type="hidden" name="archived" value="<?=$p['archived']?'0':'1'?>"><button class="btn" data-variant="outline"><?=e(t($p['archived']?'فعال سازی':'بایگانی'))?></button></form><?php endif;?></div>
<div class="table-container" role="region" tabindex="0" aria-label="<?=e(t('تاریخچه نسخه ها'))?>"><table class="table" id="catalog-history" data-nik-grid><thead><tr><th><?=e(t('نسخه'))?></th><th><?=e(t('نسخه منبع'))?></th><th><?=e(t('زمان'))?></th><th><?=e(t('عملیات'))?></th></tr></thead><tbody><?php foreach($history as $r):?><tr><td><?=e($r['revision'])?></td><td><?=e($r['source_version']??'—')?></td><td><?=e(display_time($r['created_at'],$settings->get('timezone')))?></td><td class="dt-action-cell"><div class="button-group"><a class="btn" data-variant="outline" data-size="icon-sm" aria-label="<?=e(t('مشاهده'))?>" title="<?=e(t('مشاهده'))?>" href="<?=e(url('admin/catalog/edit',['id'=>$id,'from'=>$r['revision']]))?>"><?=ui_icon('eye')?></a><?php if($auth->can('catalog.edit')&&!$p['archived']&&(int)$r['revision']<$revision):?><form method="post" action="<?=e(url('admin/catalog/restore'))?>"><?=csrf_field()?><input type="hidden" name="id" value="<?=e($id)?>"><input type="hidden" name="revision" value="<?=e($revision)?>"><input type="hidden" name="from" value="<?=e($r['revision'])?>"><button class="btn" data-size="icon-sm" data-variant="outline" aria-label="<?=e(t('بازیابی نسخه محصول'))?>" title="<?=e(t('بازیابی نسخه محصول'))?>"><?=ui_icon('refresh-cw')?></button></form><?php endif;?></div></td></tr><?php endforeach;?></tbody></table></div>
</div></section><?php endif;?>
