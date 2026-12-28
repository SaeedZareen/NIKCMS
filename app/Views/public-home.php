<?php if(!defined('CORE_BOOT')){http_response_code(404);exit;} ?>
<section class="public-card card" data-size="sm"><div class="card-content"><div class="kicker"><?=e($site)?></div><h1><?=$online?e($site):t('وب سایت در حال آماده سازی است')?></h1>
<?php if($online):?><p class="text-muted-foreground"><?=e(\Core\Core\Locale::content()==='fa'?$settings->get('site_tagline'):($siteLayout['footer']['tagline']??''))?></p><?php if($rows):?><div class="public-links"><?php foreach($rows as $r):?><a href="<?=e(url('page',['slug'=>$r['published_slug']]))?>"><?=e($r['title'])?></a><?php endforeach;?></div><?php else:?><p><?=e(t('هنوز صفحه عمومی منتشر نشده است.'))?></p><?php endif;?>
<?php else:?><p><?=e(t('محتوای سایت در حال تکمیل است.'))?></p><?php endif;?>
</div></section>
