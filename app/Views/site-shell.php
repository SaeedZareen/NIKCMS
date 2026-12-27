<?php if(!defined('CORE_BOOT')){http_response_code(404);exit;}
use Core\Core\LayoutStore;
use Core\Core\Locale;
$lp=$siteLayout;$lpPreview=!empty($layoutPreview);$targets=$layoutTargets??[];
$resolve=fn($v)=>LayoutStore::resolve($v,$targets);
$visible=fn($items)=>array_values(array_filter($items,fn($i)=>$lpPreview||$resolve($i['target'])!==null));
$link=function($item,$class='')use($resolve,$lpPreview){$href=$resolve($item['target']);if($href!==null)echo '<a class="'.e($class).'" href="'.e($href).'">'.e($item['label']).'</a>';elseif($lpPreview)echo '<span class="'.e($class).' preview-pending" title="'.e(t('(بدون مقصد)')).'">'.e($item['label']).' <i class="ti ti-alert-circle" aria-hidden="true"></i><span class="visually-hidden"> '.e(t('(بدون مقصد)')).'</span></span>';};
$header=$lp['header'];$footer=$lp['footer'];$top=$lp['topbar'];$side=$lp['sidebar'];$brand=$header['label']!==''?$header['label']:$site;
$cta=$header['cta']['label']!==''?$header['cta']:null;
$ctaUrl=$cta?$resolve($cta['target']):null;
$search=$header['search'];$language=$top['language'];
$actionIcon=function($action,$icon,$label)use($resolve,$lpPreview){if(!$action['enabled'])return;$href=$resolve($action['target']);if($href!==null)echo '<a class="site-icon" href="'.e($href).'" aria-label="'.e(t($label)).'" title="'.e(t($label)).'"><i aria-hidden="true" class="ti ti-'.e($icon).'"></i></a>';elseif($lpPreview)echo '<span class="site-icon text-muted" role="img" title="'.e(t($label)).' '.e(t('(بدون مقصد)')).'" aria-label="'.e(t($label)).' '.e(t('(بدون مقصد)')).'"><i aria-hidden="true" class="ti ti-'.e($icon).'"></i></span>';};
$languageVariants=$languageVariants??[];$localeMenu=function()use($lpPreview,$languageVariants,$language,$actionIcon){
    if(!$language['enabled'])return;
    $languages=$lpPreview?array_keys(Locale::languages()):Locale::enabled();
    if(count($languages)<2){$actionIcon($language,'world','انتخاب زبان');return;}
    echo '<div class="dropdown site-language-menu"><button class="site-icon dropdown-toggle border-0 bg-transparent" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="'.e(t('انتخاب زبان')).'"><i class="ti ti-world" aria-hidden="true"></i></button><ul class="dropdown-menu">';
    foreach($languages as $lc){
        $m=Locale::languages()[$lc];
        if($lpPreview)$href=url('admin/layout/preview',['lang'=>$lc,'mode'=>qparam('mode','desktop')]);
        elseif(!empty($languageVariants[$lc]['published_slug']))$href=url('page',['lang'=>$lc,'slug'=>$languageVariants[$lc]['published_slug']]);
        else $href=url('', ['lang'=>$lc]);
        echo '<li><a class="dropdown-item '.(Locale::content()===$lc?'active':'').'" href="'.e($href).'" lang="'.e($lc).'" dir="'.e($m['dir']).'">'.e($m['name']).'</a></li>';
    }echo '</ul></div>';
};
$phoneHref=fn($p)=>'tel:'.preg_replace('/[^+0-9]/','',$p);
?>
<?php if($lpPreview):?><div class="layout-preview-tools"><a href="<?=e(url('admin/layout'))?>" class="btn btn-sm btn-outline-secondary"><i aria-hidden="true" class="ti ti-arrow-right"></i> <?=e(t('بازگشت به مدیریت'))?></a><span><?=e(t('نسخه پیش نویس ذخیره شده'))?></span><div class="btn-group" role="group" aria-label="<?=e(t('عرض پیش نمایش'))?>"><?php foreach(['desktop'=>'دسکتاپ','tablet'=>'تبلت','mobile'=>'موبایل'] as $key=>$name):?><a class="btn btn-sm <?=($previewMode??'desktop')===$key?'btn-primary':'btn-outline-secondary'?>" href="<?=e(url('admin/layout/preview',['mode'=>$key]))?>"><?=e(t($name))?></a><?php endforeach;?></div></div><?php endif;?>
<div class="site-frame <?=!empty($lpPreview)?'preview-'.e($previewMode??'desktop'):''?>">
<div class="site-header-group <?=!empty($header['sticky'])?'site-sticky':''?>">
<?php if($top['enabled']&&($top['phone']!==''||$visible($top['links'])||($language['enabled']&&($resolve($language['target'])||$lpPreview))||($language['enabled']&&count(Locale::enabled())>1))):?>
<div class="site-topbar"><div class="site-wrap topbar-inner">
<div class="d-flex align-items-center gap-2"><?php if($top['phone']!==''):?><a href="<?=e($phoneHref($top['phone']))?>"><i aria-hidden="true" class="ti ti-phone"></i> <bdi dir="ltr"><?=e($top['phone'])?></bdi></a><?php endif;?></div>
<div class="topbar-links"><?php foreach($visible($top['links']) as $row)$link($row);$localeMenu();?></div>
</div></div><?php endif;?>
<?php if($header['enabled']):?>
<nav class="navbar navbar-expand-xl site-navbar" aria-label="<?=e(t('منوی اصلی'))?>"><div class="site-wrap navbar-inner">
<a class="navbar-brand site-brand" href="<?=e($lpPreview?url('admin/layout/preview',['mode'=>$previewMode??'desktop']):url())?>"><?php if($header['logo']!==''):?><img src="<?=e(url('layout/logo',['id'=>$header['logo']]+($lpPreview?['preview'=>'1']:(!empty($logoPreviewPublished)?['preview'=>'published']:[]))))?>" alt="<?=e($brand)?>"><?php else:?><strong><?=e($brand)?></strong><?php endif;?></a>
<button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#siteNav" aria-controls="siteNav" aria-expanded="false" aria-label="<?=e(t('باز کردن منو'))?>"><i class="ti ti-menu-2" aria-hidden="true"></i></button>
<div class="site-mobile-tools"><?php $localeMenu();$actionIcon($search,'search','جستجو');?></div>
<div class="collapse navbar-collapse" id="siteNav"><ul class="navbar-nav me-0">
<?php foreach($header['menu'] as $menu):$children=$visible($menu['children']);$dest=$resolve($menu['target']);if(!$children&&!$dest&&!$lpPreview)continue;?>
<?php if($children):?><li class="nav-item dropdown"><button type="button" class="nav-link dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><?=e($menu['label'])?></button><ul class="dropdown-menu"><?php if($dest):?><li><?php $link($menu,'dropdown-item');?></li><li><hr class="dropdown-divider"></li><?php endif;?><?php $lastGroup=null;foreach($children as $child):$group=$child['group']??'';if($group!==''&&$group!==$lastGroup):?><li><span class="dropdown-header"><?=e($group)?></span></li><?php endif;$lastGroup=$group;?><li><?php $link($child,'dropdown-item');?></li><?php endforeach;?></ul></li>
<?php else:?><li class="nav-item"><?php $link($menu,'nav-link');?></li><?php endif;?>
<?php endforeach;?></ul>
<div class="site-actions"><?php if(!$top['enabled'])$localeMenu();$actionIcon($search,'search','جستجو');?><?php if($cta&&($ctaUrl||$lpPreview)):?><div class="site-cta"><?php if($ctaUrl):?><a class="btn site-accent-btn" href="<?=e($ctaUrl)?>"><?=e($cta['label'])?></a><?php else:?><span class="btn site-accent-btn disabled" aria-disabled="true"><?=e($cta['label'])?> <?=e(t('(بدون مقصد)'))?></span><?php endif;?></div><?php endif;?></div>
</div></div></nav><?php endif;?></div>
<?php $hasSide=!empty($layoutPage)&&$side['position']!=='none'&&($side['title']!==''||$side['text']!==''||$visible($side['links']));?>
<div class="site-wrap content-width-<?=e($lp['main']['width'])?> site-main-grid <?=$hasSide?'has-sidebar sidebar-'.e($side['position']):''?>">
<main class="site-main" id="main-content"><?php if($flash):?><div class="alert alert-<?=e($flash['type'])?>" role="status"><?=e($flash['text'])?></div><?php endif;?><?=$body?></main>
<?php if($hasSide):?><aside class="site-sidebar <?=$side['mobile']?'':'hide-mobile'?>" aria-label="<?=e(t('سایدبار'))?>"><div class="card"><div class="card-body"><?php if($side['title']!==''):?><h2 class="h6"><?=e($side['title'])?></h2><?php endif;?><?php if($side['text']!==''):?><p><?=e($side['text'])?></p><?php endif;?><ul class="list-unstyled mb-0"><?php foreach($visible($side['links']) as $row):?><li><?php $link($row);?></li><?php endforeach;?></ul></div></div></aside><?php endif;?></div>
<?php if($footer['enabled']):$quickVisible=$lpPreview||count($visible($footer['quick']))>0;$contactVisible=$lpPreview||$footer['address']!==''||$footer['phone']!==''||$footer['email']!==''||($cta&&$ctaUrl);$cols=1+(int)$quickVisible+(int)$contactVisible;$colClass='col-lg-'.(12/$cols);?><footer class="site-footer"><div class="site-wrap">
<div class="row g-4 footer-columns"><div class="<?=e($colClass)?>"><h2><?=e($brand)?></h2><?php if($footer['tagline']!==''):?><p><?=e($footer['tagline'])?></p><?php endif;?><div class="footer-social"><?php foreach($visible($footer['social']) as $row){$icon=['اینستاگرام'=>'brand-instagram','لینکدین'=>'brand-linkedin','آپارات'=>'player-play','واتساپ'=>'brand-whatsapp','Instagram'=>'brand-instagram','LinkedIn'=>'brand-linkedin','Aparat'=>'player-play','WhatsApp'=>'brand-whatsapp','إنستغرام'=>'brand-instagram','لينكدإن'=>'brand-linkedin','أبارات'=>'player-play','واتساب'=>'brand-whatsapp'][$row['label']]??'link';$href=$resolve($row['target']);if($href)echo '<a class="social-link" href="'.e($href).'" aria-label="'.e($row['label']).'" title="'.e($row['label']).'"><i aria-hidden="true" class="ti ti-'.e($icon).'"></i></a>';elseif($lpPreview)echo '<span class="social-link text-muted" role="img" aria-label="'.e($row['label']).' '.e(t('(بدون مقصد)')).'" title="'.e($row['label']).' '.e(t('(بدون مقصد)')).'"><i aria-hidden="true" class="ti ti-'.e($icon).'"></i></span>';}?></div></div>
<?php if($quickVisible):?><div class="<?=e($colClass)?>"><h2><?=e(t('دسترسی سریع'))?></h2><div class="footer-quick" data-count="<?=count($visible($footer['quick']))?>"><?php foreach($visible($footer['quick']) as $row)$link($row);?></div></div><?php endif;?>
<?php if($contactVisible):?><div class="<?=e($colClass)?>"><h2><?=e(t('تماس با ما'))?></h2><?php if($footer['address']!==''):?><p><i aria-hidden="true" class="ti ti-map-pin"></i> <?=e($footer['address'])?></p><?php endif;?><?php if($footer['phone']!==''):?><p><a href="<?=e($phoneHref($footer['phone']))?>"><i aria-hidden="true" class="ti ti-phone"></i> <bdi dir="ltr"><?=e($footer['phone'])?></bdi></a></p><?php endif;?><?php if($footer['email']!==''):?><p><a href="<?=e('mailto:'.$footer['email'])?>"><i aria-hidden="true" class="ti ti-mail"></i> <bdi dir="ltr"><?=e($footer['email'])?></bdi></a></p><?php endif;?><?php if($cta&&$ctaUrl):?><a class="btn footer-cta" href="<?=e($ctaUrl)?>"><?=e($cta['label'])?></a><?php elseif($cta&&$lpPreview):?><span class="btn footer-cta disabled" aria-disabled="true"><?=e($cta['label'])?></span><?php endif;?></div><?php endif;?></div>
<div class="footer-bottom"><span><?=e($footer['copyright']!==''?$footer['copyright']:'© '.$brand)?></span><div><?php foreach($visible($footer['legal']) as $row)$link($row);?></div></div>
</div></footer><?php endif;?>
</div>
