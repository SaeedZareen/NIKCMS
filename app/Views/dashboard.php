<?php if(!defined('CORE_BOOT')){http_response_code(404);exit;}
use Core\Core\Registry;
$metrics=[['file-description','primary','صفحات',$total],['circle-check','success','منتشر شده',$published]];
if($usersCount!==null)$metrics[]=['users','azure','کاربران فعال',$usersCount];
$metrics[]=['world','purple','وضعیت سایت',$settings->get('public_status')==='public'?t('قابل مشاهده'):t('خصوصی')];
$modules=[
 ['admin/pages','file-description','صفحات پایه','content.view'],
 ['admin/media','images','کتابخانه رسانه','content.view'],
 ['admin/catalog','grid-3x3','محصولات','catalog.view'],
 ['admin/layout','layout-dashboard','چیدمان و منوها','layout.view'],
 ['admin/theme','palette','ظاهر و تایپوگرافی','settings.view'],
 ['admin/languages','language','زبان ها','settings.view'],
 ['admin/users','users','کاربران و نقش ها','users.view'],
 ['admin/settings','settings','تنظیمات سایت','settings.view'],
 ['admin/system','server','وضعیت سیستم','system.view']
];
$modules=array_values(array_filter($modules,fn($m)=>$auth->can($m[3])));
?>
<div class="grid grid-cols-12 gap-3 metric-grid" data-count="<?=count($metrics)?>">
    <?php foreach($metrics as [$icon,$color,$label,$value]):?>
        <div class="<?=count($metrics)===4?'col-span-6 xl:col-span-3':'col-span-12 md:col-span-4'?> metric-col">
            <div class="card metric" data-size="sm">
                <div class="card-content">
                    <div class="metric-inner">
                        <span class="avatar metric-icon"><?=ui_icon($icon)?></span>
                        <div class="metric-copy">
                            <div class="metric-label"><?=e(t($label))?></div>
                            <div class="metric-value mb-0 font-medium"><?=e($value)?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach;?>
</div>
<div class="card" data-size="sm">
    <header >
        <h2 class="card-title"><?=e(t('ماژول های موجود'))?></h2>
        <div class="card-action"><span class="badge" dir="ltr">v<?=e(CORE_VERSION)?></span></div>
    </header>
    <div class="card-content">
        <div class="grid grid-cols-12 gap-3 module-grid" data-count="<?=count($modules)?>">
            <?php foreach($modules as [$moduleRoute,$icon,$label,$permission]):?>
            <div class="col-span-12 sm:col-span-6 <?=count($modules)===8?'xl:col-span-3':(in_array(count($modules),[3,6,9],true)?'sm:col-span-4':'')?> module-col">
                <a class="card hover:ring-primary/40 h-full module-card" href="<?=e(url($moduleRoute))?>" data-size="sm">
                    <div class="card-content">
                        <span class="avatar metric-icon"><?=ui_icon($icon)?></span>
                        <span class="module-label font-medium"><?=e(t($label))?></span>
                        <?=ui_icon('chevron-'.(\Core\Core\Locale::direction()==='rtl'?'left':'right'))?>
                    </div>
                </a>
            </div>
            <?php endforeach;?>
        </div>
    </div>
</div>
