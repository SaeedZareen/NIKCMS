<?php if(!defined('CORE_BOOT')){http_response_code(404);exit;}use Core\Core\Locale; ?>
<!doctype html>
<html lang="<?=e($language)?>" dir="<?=e($direction)?>" data-core-version="<?=e(CORE_VERSION)?>" data-bs-navbar-position="<?=$publicView?'horizontal':'combined'?>" data-bs-theme="light">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?=e($title!==''?$title.' | '.$site:$site)?></title><?php if(isset($metaDescription)&&$metaDescription!==''):?><meta name="description" content="<?=e($metaDescription)?>"><?php endif;?>
<?php if($noindex):?><meta name="robots" content="noindex,nofollow"><?php endif;?>
<?php if(isset($languageVariants)&&!$noindex):?><?php foreach(Locale::enabled() as $lc):if(!empty($languageVariants[$lc]['published_slug'])):?><link rel="alternate" hreflang="<?=e($lc)?>" href="<?=e(url('page',['lang'=>$lc,'slug'=>$languageVariants[$lc]['published_slug']]))?>"><?php endif;endforeach;?><?php endif;?>
<link rel="stylesheet" href="<?=e(asset($direction==='rtl'?'vendor/ui/tabler.rtl.min.css':'vendor/ui/tabler.min.css'))?>">
<link rel="stylesheet" href="<?=e(asset('vendor/fonts/noto.css'))?>">
<link rel="stylesheet" href="<?=e(asset('fonts.css'))?>">
<link rel="stylesheet" href="<?=e(asset('vendor/ui/tabler-icons-outline.min.css'))?>">
<link rel="stylesheet" href="<?=e(asset('core.css'))?>">
<?php if(!$publicView):?><link rel="stylesheet" href="<?=e(asset('admin.css'))?>"><?php endif;?><?php if($admin&&$user):?><?php foreach(['dataTables.bootstrap5.min.css','buttons.bootstrap5.min.css','responsive.bootstrap5.min.css','searchBuilder.bootstrap5.min.css','colReorder.bootstrap5.min.css','dataTables.dateTime.css','tables.css'] as $css):?><link rel="stylesheet" href="<?=e(asset($css==='tables.css'?$css:'vendor/ui/'.$css))?>"><?php endforeach;?><?php endif;?>
<link rel="stylesheet" href="<?=e(asset('layout-manager.css'))?>">
<script src="<?=e(asset('vendor/ui/tabler.min.js'))?>" defer></script>
<script src="<?=e(asset('core.js'))?>" defer></script>
<?php if($admin&&$user):?><?php foreach(['jquery.min.js','dataTables.min.js','dataTables.bootstrap5.min.js','dataTables.buttons.min.js','buttons.bootstrap5.min.js','jszip.min.js','buttons.colVis.min.js','buttons.html5.min.js','buttons.print.min.js','dataTables.responsive.min.js','responsive.bootstrap5.min.js','dataTables.dateTime.js','dataTables.searchBuilder.min.js','searchBuilder.bootstrap5.min.js','dataTables.colReorder.min.js','colReorder.bootstrap5.min.js'] as $js):?><script src="<?=e(asset('vendor/ui/'.$js))?>" defer></script><?php endforeach;?><script src="<?=e(asset('tables.js'))?>" defer></script><?php endif;?>
<?php if($route==='admin/layout'):?><script src="<?=e(asset('vendor/sortablejs/Sortable.min.js'))?>" defer></script><script src="<?=e(asset('layout-manager.js'))?>" defer></script><?php endif;?>
<?php if($route==='admin/theme'):?><script src="<?=e(asset('theme.js'))?>" defer></script><?php endif;?>
</head>
<body class="<?=$publicView?'public-app':'admin-app'?>" data-font="<?=e($renderFont)?>" data-script="<?=e(Locale::languages()[$language]['script'])?>" data-scale="<?=e($design['type_scale'])?>" data-content-dir="<?=e(Locale::languages()[Locale::content()]['dir'])?>" data-content-lang="<?=e(Locale::content())?>" style="--site-primary:<?=e($primary)?>;--site-primary-fg:<?=e($brandFg)?>;--site-link:<?=e($brandInk)?>;--site-accent:<?=e($accent)?>;--site-accent-fg:<?=e($accentFg)?>;--site-bg:<?=e($design['background_color'])?>;--site-surface:<?=e($design['surface_color'])?>;--site-ink:<?=e($design['text_color'])?>;--site-muted:<?=e($design['muted_color'])?>;--site-border:<?=e($design['border_color'])?>;--site-footer:<?=e($design['footer_color'])?>;--site-footer-fg:<?=e($design['footer_fg'])?>">
<a href="#main-content" class="visually-hidden-focusable skip-link"><?=e(t('پرش به محتوا'))?></a>
<?php if($admin||in_array($route,['admin/layout','admin/theme'],true)):?><textarea id="ui-dictionary" hidden><?=e(json_value(Locale::dictionary()))?></textarea><?php endif;?>
<?php if($admin&&$user):require CORE_ROOT.'/app/Views/admin-shell.php';?>
<?php elseif(isset($siteLayout)&&is_array($siteLayout)):?>
<?php require CORE_ROOT.'/app/Views/site-shell.php';?>
<?php else:?>
<?php if($publicView):?><?php if(count(Locale::enabled())>1):?><div class="standalone-languages"><?php foreach(Locale::enabled() as $lc):?><a href="<?=e(!empty($languageVariants[$lc]['published_slug'])?url('page',['lang'=>$lc,'slug'=>$languageVariants[$lc]['published_slug']]):url('', ['lang'=>$lc]))?>" lang="<?=e($lc)?>" class="btn btn-sm <?=Locale::content()===$lc?'btn-primary':'btn-outline-secondary'?>"><?=e(Locale::languages()[$lc]['name'])?></a><?php endforeach;?></div><?php endif;?><?php else:?><div class="standalone-languages"><?php foreach(Locale::languages() as $lc=>$meta):?><a href="<?=e(locale_switch_url('ui',$lc))?>" lang="<?=e($lc)?>" class="btn btn-sm <?=Locale::ui()===$lc?'btn-primary':'btn-outline-secondary'?>"><?=e($meta['name'])?></a><?php endforeach;?></div><?php endif;?>
<main class="public-shell" id="main-content"><?php if($flash):?><div class="alert alert-<?=e($flash['type'])?>" role="status"><?=e(t($flash['text']))?></div><?php endif;?><?=$body?></main>
<?php endif;?>
</body></html>
