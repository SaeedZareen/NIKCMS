<?php if(!defined('CORE_BOOT')){http_response_code(404);exit;}
use Core\Core\LayoutStore;
use Core\Core\Locale;
$lp=$siteLayout;$lpPreview=!empty($layoutPreview);$targets=$layoutTargets??[];
$resolve=fn($v)=>LayoutStore::resolve($v,$targets);
$visible=fn($items)=>array_values(array_filter($items,fn($i)=>$lpPreview||$resolve($i['target'])!==null));
$link=function($item,$class='',$role='')use($resolve,$lpPreview){
    $href=$resolve($item['target']);$r=$role!==''?' role="'.e($role).'"':'';
    if($href!==null)echo '<a class="'.e($class).'"'.$r.' href="'.e($href).'">'.e($item['label']).'</a>';
    elseif($lpPreview)echo '<span class="'.e($class).' preview-pending"'.$r.' aria-disabled="true" title="'.e(t('(بدون مقصد)')).'">'.e($item['label']).' '.ui_icon('circle-alert').'<span class="sr-only"> '.e(t('(بدون مقصد)')).'</span></span>';
};
$header=$lp['header'];$footer=$lp['footer'];$top=$lp['topbar'];$side=$lp['sidebar'];$brand=$header['label']!==''?$header['label']:$site;
$cta=$header['cta']['label']!==''?$header['cta']:null;$ctaUrl=$cta?$resolve($cta['target']):null;
$search=$header['search'];$language=$top['language'];
$actionIcon=function($action,$icon,$label)use($resolve,$lpPreview){
    if(!$action['enabled'])return;$href=$resolve($action['target']);
    if($href!==null)echo '<a class="btn site-icon" data-variant="ghost" data-size="icon" href="'.e($href).'" aria-label="'.e(t($label)).'" title="'.e(t($label)).'">'.ui_icon($icon).'</a>';
    elseif($lpPreview)echo '<span class="site-icon text-muted-foreground" role="img" title="'.e(t($label)).' '.e(t('(بدون مقصد)')).'" aria-label="'.e(t($label)).' '.e(t('(بدون مقصد)')).'">'.ui_icon($icon).'</span>';
};
$languageVariants=$languageVariants??[];
$localeMenu=function(string $id)use($lpPreview,$languageVariants,$language,$actionIcon){
 if(!$language['enabled'])return;$languages=$lpPreview?array_keys(Locale::languages()):Locale::enabled();
 if(count($languages)<2){$actionIcon($language,'globe','انتخاب زبان');return;}
 echo '<div class="dropdown-menu site-language-menu"><button class="btn site-icon" data-variant="ghost" data-size="icon" type="button" id="'.e($id).'-trigger" aria-haspopup="menu" aria-controls="'.e($id).'-menu" aria-expanded="false" aria-label="'.e(t('انتخاب زبان')).'">'.ui_icon('globe').'</button><div data-popover aria-hidden="true" data-align="end"><div role="menu" id="'.e($id).'-menu" aria-labelledby="'.e($id).'-trigger">';
 foreach($languages as $lc){
   $m=Locale::languages()[$lc];
   if($lpPreview)$href=url('admin/layout/preview',['lang'=>$lc,'mode'=>qparam('mode','desktop')]);
   elseif(!empty($languageVariants[$lc]['published_slug']))$href=url('page',['lang'=>$lc,'slug'=>$languageVariants[$lc]['published_slug']]);
   else $href=url('', ['lang'=>$lc]);
   echo '<a role="menuitem" href="'.e($href).'" lang="'.e($lc).'" dir="'.e($m['dir']).'">'.e($m['name']).(Locale::content()===$lc?' ✓':'').'</a>';
 }echo '</div></div></div>';
};
$phoneHref=fn($p)=>'tel:'.preg_replace('/[^+0-9]/','',$p);
$menuItems=array_values(array_filter($header['menu'],fn($m)=>$visible($m['children'])||$resolve($m['target'])||$lpPreview));
$ctaLink=function(string $class='site-accent-btn')use($cta,$ctaUrl,$lpPreview){if(!$cta||(!$ctaUrl&&!$lpPreview))return;
 if($ctaUrl)echo '<a class="btn '.e($class).'" href="'.e($ctaUrl).'">'.e($cta['label']).'</a>';
 else echo '<span class="btn '.e($class).'" aria-disabled="true">'.e($cta['label']).' '.e(t('(بدون مقصد)')).'</span>';
};
?>
<?php if($lpPreview):?><div class="layout-preview-tools"><a href="<?=e(url('admin/layout'))?>" class="btn" data-size="sm" data-variant="outline"><?=ui_icon('arrow-right')?><span><?=e(t('بازگشت به مدیریت'))?></span></a><span><?=e(t('نسخه پیش نویس ذخیره شده'))?></span><div class="button-group" role="group" aria-label="<?=e(t('عرض پیش نمایش'))?>"><?php foreach(['desktop'=>'دسکتاپ','tablet'=>'تبلت','mobile'=>'موبایل'] as $key=>$name):?><a class="btn" data-size="sm" data-variant="<?=($previewMode??'desktop')===$key?'primary':'outline'?>" href="<?=e(url('admin/layout/preview',['mode'=>$key]))?>"><?=e(t($name))?></a><?php endforeach;?></div></div><?php endif;?>
<div class="site-frame <?=!empty($lpPreview)?'preview-'.e($previewMode??'desktop'):''?>">
<div class="site-header-group <?=!empty($header['sticky'])?'site-sticky':''?>">
<?php if($top['enabled']&&($top['phone']!==''||$visible($top['links'])||($language['enabled']&&($resolve($language['target'])||$lpPreview))||($language['enabled']&&count(Locale::enabled())>1))):?>
<div class="site-topbar"><div class="site-wrap topbar-inner">
<div class="flex items-center gap-2"><?php if($top['phone']!==''):?><a href="<?=e($phoneHref($top['phone']))?>"><?=ui_icon('phone')?> <bdi dir="ltr"><?=e($top['phone'])?></bdi></a><?php endif;?></div>
<div class="topbar-links"><?php foreach($visible($top['links']) as $row)$link($row);$localeMenu('topbar-language');?></div>
</div></div><?php endif;?>
<?php if($header['enabled']):?>
<div class="site-navbar is-compact"><div class="site-wrap navbar-inner">
<a class="site-brand" href="<?=e($lpPreview?url('admin/layout/preview',['mode'=>$previewMode??'desktop']):url())?>"><?php if($header['logo']!==''):?><img src="<?=e(url('layout/logo',['id'=>$header['logo']]+($lpPreview?['preview'=>'1']:(!empty($logoPreviewPublished)?['preview'=>'published']:[]))))?>" alt="<?=e($brand)?>"><?php else:?><strong class="font-medium"><?=e($brand)?></strong><?php endif;?></a>
<button class="btn navbar-toggler" data-variant="ghost" data-size="icon" type="button" data-dialog-open="siteNav" aria-controls="siteNav" aria-label="<?=e(t('باز کردن منو'))?>"><?=ui_icon('menu')?></button>
<div class="site-mobile-tools"><?php $localeMenu('mobile-language');$actionIcon($search,'search','جستجو');?></div>
<nav class="navigation-menu site-desktop-nav" aria-label="<?=e(t('منوی اصلی'))?>"><ul>
<?php foreach($menuItems as $i=>$menu):$children=$visible($menu['children']);$dest=$resolve($menu['target']);$id='site-menu-'.$i;?>
<?php if($children):?><li><button type="button" id="<?=e($id)?>-trigger" aria-expanded="false" aria-controls="<?=e($id)?>-panel"><?=e($menu['label'])?><?=ui_icon('chevron-down','size-3')?></button><div data-popover id="<?=e($id)?>-panel" aria-labelledby="<?=e($id)?>-trigger" aria-hidden="true" inert class="site-menu-panel"><?php if($dest)$link($menu,'site-menu-item');$lastGroup=null;foreach($children as $child):$group=$child['group']??'';if($group!==''&&$group!==$lastGroup):?><div class="site-menu-group"><?=e($group)?></div><?php endif;$lastGroup=$group;$link($child,'site-menu-item');endforeach;?></div></li>
<?php else:?><li><?php $link($menu,'site-menu-link');?></li><?php endif;endforeach;?>
</ul></nav>
<div class="site-actions"><?php if(!$top['enabled'])$localeMenu('desktop-language');$actionIcon($search,'search','جستجو');$ctaLink();?></div>
</div></div>
<dialog class="sheet site-mobile-nav" id="siteNav" data-side="<?=$direction==='rtl'?'right':'left'?>" aria-labelledby="site-mobile-title">
 <div><header><h2 id="site-mobile-title"><?=e(t('منوی اصلی'))?></h2></header>
 <section class="site-mobile-list" tabindex="0">
 <?php foreach($menuItems as $menu):$children=$visible($menu['children']);$dest=$resolve($menu['target']);if($children):?>
 <details class="collapsible"><summary class="btn w-full justify-between" data-layout-align="start" data-variant="ghost"><?=e($menu['label'])?><?=ui_icon('chevron-down')?></summary><div class="site-mobile-submenu"><?php if($dest)$link($menu,'site-menu-item');$lastGroup=null;foreach($children as $child):$group=$child['group']??'';if($group!==''&&$group!==$lastGroup):?><div class="site-menu-group"><?=e($group)?></div><?php endif;$lastGroup=$group;$link($child,'site-menu-item');endforeach;?></div></details>
 <?php else:$link($menu,'btn site-mobile-link');endif;endforeach;?>
 <div class="mt-3"><?php $ctaLink();?></div></section>
 <button type="button" class="btn" data-variant="ghost" data-size="icon" data-dialog-close aria-label="<?=e(t('بستن'))?>"><?=ui_icon('x')?></button></div>
</dialog>
<?php endif;?></div>
<?php $hasSide=!empty($layoutPage)&&$side['position']!=='none'&&($side['title']!==''||$side['text']!==''||$visible($side['links']));?>
<div class="site-wrap content-width-<?=e($lp['main']['width'])?> site-main-grid <?=$hasSide?'has-sidebar sidebar-'.e($side['position']):''?>">
<main class="site-main" id="main-content"><?php if($flash):?><div class="alert" data-tone="<?=e($flash['type'])?>" role="status"><?=e($flash['text'])?></div><?php endif;?><?=$body?></main>
<?php if($hasSide):?><aside class="site-sidebar <?=$side['mobile']?'':'hide-mobile'?>" aria-label="<?=e(t('سایدبار'))?>"><div class="card" data-size="sm"><section><?php if($side['title']!==''):?><h2><?=e($side['title'])?></h2><?php endif;?><?php if($side['text']!==''):?><p><?=e($side['text'])?></p><?php endif;?><ul class="list-none mb-0"><?php foreach($visible($side['links']) as $row):?><li><?php $link($row);?></li><?php endforeach;?></ul></section></div></aside><?php endif;?></div>
<?php if($footer['enabled']):$quickVisible=$lpPreview||count($visible($footer['quick']))>0;$contactVisible=$lpPreview||$footer['address']!==''||$footer['phone']!==''||$footer['email']!==''||($cta&&$ctaUrl);$cols=1+(int)$quickVisible+(int)$contactVisible;?><footer class="site-footer"><div class="site-wrap">
<div class="footer-columns" data-count="<?=$cols?>"><div><h2><?=e($brand)?></h2><?php if($footer['tagline']!==''):?><p><?=e($footer['tagline'])?></p><?php endif;?><div class="footer-social"><?php foreach($visible($footer['social']) as $row){
 $icon=['اینستاگرام'=>'brand-instagram','لینکدین'=>'brand-linkedin','آپارات'=>'brand-aparat','واتساپ'=>'brand-whatsapp','Instagram'=>'brand-instagram','LinkedIn'=>'brand-linkedin','Aparat'=>'brand-aparat','WhatsApp'=>'brand-whatsapp','إنستغرام'=>'brand-instagram','لينكدإن'=>'brand-linkedin','أبارات'=>'brand-aparat','واتساب'=>'brand-whatsapp'][$row['label']]??'link';$href=$resolve($row['target']);
 if($href)echo '<a class="btn social-link" data-size="icon" data-variant="outline" href="'.e($href).'" aria-label="'.e($row['label']).'" title="'.e($row['label']).'">'.ui_icon($icon).'</a>';
 elseif($lpPreview)echo '<span class="btn social-link" data-size="icon" data-variant="outline" aria-disabled="true" role="img" aria-label="'.e($row['label']).' '.e(t('(بدون مقصد)')).'" title="'.e($row['label']).'">'.ui_icon($icon).'</span>';
}?></div></div>
<?php if($quickVisible):?><div><h2><?=e(t('دسترسی سریع'))?></h2><div class="footer-quick" data-count="<?=count($visible($footer['quick']))?>"><?php foreach($visible($footer['quick']) as $row)$link($row);?></div></div><?php endif;?>
<?php if($contactVisible):?><div><h2><?=e(t('تماس با ما'))?></h2><?php if($footer['address']!==''):?><p><?=ui_icon('map-pin')?> <?=e($footer['address'])?></p><?php endif;?><?php if($footer['phone']!==''):?><p><a href="<?=e($phoneHref($footer['phone']))?>"><?=ui_icon('phone')?> <bdi dir="ltr"><?=e($footer['phone'])?></bdi></a></p><?php endif;?><?php if($footer['email']!==''):?><p><a href="<?=e('mailto:'.$footer['email'])?>"><?=ui_icon('mail')?> <bdi dir="ltr"><?=e($footer['email'])?></bdi></a></p><?php endif;?><?php $ctaLink('footer-cta');?></div><?php endif;?></div>
<div class="footer-bottom"><span><?=e($footer['copyright']!==''?$footer['copyright']:'© '.$brand)?></span><div><?php foreach($visible($footer['legal']) as $row)$link($row);?></div></div>
</div></footer><?php endif;?>
</div>
