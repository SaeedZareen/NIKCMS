<?php if(!defined('CORE_BOOT')){http_response_code(404);exit;}
use Core\Core\Registry;
$metrics=[['file-description','primary','صفحات',$total],['circle-check','success','منتشر شده',$published]];
if($usersCount!==null)$metrics[]=['users','azure','کاربران فعال',$usersCount];
$metrics[]=['world','purple','وضعیت سایت',$settings->get('public_status')==='public'?t('قابل مشاهده'):t('خصوصی')];
$modules=[
 ['admin/pages','file-description','صفحات پایه','content.view'],
 ['admin/layout','layout-dashboard','چیدمان و منوها','layout.view'],
 ['admin/theme','palette','ظاهر و تایپوگرافی','settings.view'],
 ['admin/languages','language','زبان ها','settings.view'],
 ['admin/users','users','کاربران و نقش ها','users.view'],
 ['admin/system','server','وضعیت سیستم','system.view']
];
$modules=array_values(array_filter($modules,fn($m)=>$auth->can($m[3])));
?>
<div class="row row-deck row-cards mb-3">
    <?php foreach($metrics as [$icon,$color,$label,$value]):?>
        <div class="<?=count($metrics)===4?'col-6 col-xl-3':'col-12 col-md-4'?>">
            <div class="card metric">
                <div class="card-body">
                    <div class="d-flex align-items-center gap-3">
                        <span class="avatar bg-<?=e($color)?>-lt"><i class="ti ti-<?=e($icon)?> icon" aria-hidden="true"></i></span>
                        <div class="min-w-0">
                            <div class="text-secondary small"><?=e(t($label))?></div>
                            <div class="<?=is_int($value)?'h2':'h4'?> mb-0 fw-semibold"><?=e($value)?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach;?>
</div>
<div class="card mb-3">
    <div class="card-header">
        <h2 class="card-title"><?=e(t('ماژول های موجود'))?></h2>
        <div class="card-actions"><span class="badge bg-secondary-lt" dir="ltr">v<?=e(CORE_VERSION)?></span></div>
    </div>
    <div class="card-body">
        <div class="row row-cards module-grid" data-count="<?=count($modules)?>">
            <?php foreach($modules as [$moduleRoute,$icon,$label,$permission]):?>
            <div class="col-12 col-sm-6 <?=count($modules)===6?'col-xl-4':''?> module-col">
                <a class="card card-link card-link-pop h-100 module-card" href="<?=e(url($moduleRoute))?>">
                    <div class="card-body d-flex align-items-center gap-3">
                        <span class="avatar bg-blue-lt"><i class="ti ti-<?=e($icon)?> icon" aria-hidden="true"></i></span>
                        <span class="fw-semibold flex-fill"><?=e(t($label))?></span>
                        <i class="ti ti-chevron-<?=\Core\Core\Locale::direction()==='rtl'?'left':'right'?> icon text-secondary" aria-hidden="true"></i>
                    </div>
                </a>
            </div>
            <?php endforeach;?>
        </div>
    </div>
</div>
