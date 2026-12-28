<?php
if (!defined('CORE_BOOT')) { http_response_code(404); exit; }
use Core\Core\Locale;
use Core\Core\Registry;
$navIcons=['admin'=>'layout-dashboard','admin/pages'=>'file-text','admin/media'=>'images','admin/catalog'=>'grid-3x3','admin/layout'=>'panels-top-left','admin/theme'=>'palette','admin/languages'=>'languages','admin/settings'=>'settings','admin/users'=>'users','admin/audit'=>'list-checks','admin/system'=>'server','admin/profile'=>'circle-user'];
$groups=['مدیریت سامانه'=>['admin','admin/pages','admin/media','admin/catalog','admin/layout'],'تنظیمات سایت'=>['admin/theme','admin/languages','admin/settings'],'کاربران و نقش ها'=>['admin/users','admin/audit','admin/system','admin/profile']];
?>
<div class="admin-shell">
  <aside class="sidebar" id="adminMenu" data-side="<?=$direction==='rtl'?'right':'left'?>" data-initial-open="true" aria-hidden="false">
    <nav aria-label="<?=e(t('منوی مدیریت'))?>">
      <header class="border-b">
        <a class="brand-lockup" href="<?=e(url('admin'))?>">
          <span class="brand-mark"><?=ui_icon('layout-dashboard','size-4')?></span>
          <span class="min-w-0"><span class="block font-medium text-sm" dir="ltr">NIKCMS</span><span class="block text-xs text-muted-foreground truncate"><?=e($panel)?></span></span>
        </a>
      </header>
      <section>
      <?php $groupId=0;foreach($groups as $section=>$routes):
        $visible=array_filter(Registry::nav(),fn($item)=>in_array($item[0],$routes,true)&&$auth->can($item[2]));
        if(!$visible)continue;$groupId++;?>
        <div role="group" aria-labelledby="nav-group-<?=$groupId?>">
          <h3 id="nav-group-<?=$groupId?>"><?=e(t($section))?></h3>
          <ul>
          <?php foreach($visible as [$link,$label,$perm]):$active=$link==='admin'?$route==='admin':str_starts_with($route,$link);?>
            <li><a href="<?=e(url($link))?>" <?=$active?'aria-current="page"':''?>><?=ui_icon($navIcons[$link]??'grid-3x3')?><span><?=e(t($label))?></span></a></li>
          <?php endforeach;?>
          </ul>
        </div>
      <?php endforeach;?>
      </section>
      <footer class="border-t"><div class="flex items-center justify-between gap-2"><span class="badge" data-variant="secondary" data-tone="success"><?=e(t('هسته فعال'))?></span><span class="text-xs text-muted-foreground" dir="ltr">v<?=e(CORE_VERSION)?></span></div></footer>
    </nav>
  </aside>
  <div class="admin-main">
    <header class="admin-topbar">
      <div class="flex items-center gap-2 min-w-0">
        <button type="button" class="btn" data-size="icon" data-variant="ghost" data-sidebar-toggle="adminMenu" aria-controls="adminMenu" aria-expanded="true" aria-label="<?=e(t('منوی مدیریت'))?>"><?=ui_icon('menu')?></button>
        <span class="text-xs text-muted-foreground truncate"><?=e($panel)?></span>
      </div>
      <div class="flex items-center gap-1">
        <a class="btn" data-size="icon" data-variant="ghost" href="<?=e(url('', ['lang'=>Locale::default()]))?>" title="<?=e(t('مشاهده سایت'))?>" aria-label="<?=e(t('مشاهده سایت'))?>" target="_blank" rel="noopener"><?=ui_icon('external-link')?></a>
        <div class="dropdown-menu">
          <button type="button" class="btn" data-size="icon" data-variant="ghost" id="ui-language-trigger" aria-haspopup="menu" aria-controls="ui-language-menu" aria-expanded="false" aria-label="<?=e(t('انتخاب زبان'))?>"><?=ui_icon('languages')?></button>
          <div data-popover aria-hidden="true" data-align="end"><div role="menu" id="ui-language-menu" aria-labelledby="ui-language-trigger">
          <?php foreach(Locale::languages() as $lc=>$meta):?><a role="menuitem" href="<?=e(locale_switch_url('ui',$lc))?>" lang="<?=e($lc)?>" dir="<?=e($meta['dir'])?>"><?=e($meta['name'])?><?=Locale::ui()===$lc?' ✓':''?></a><?php endforeach;?>
          </div></div>
        </div>
        <div class="dropdown-menu">
          <button type="button" class="btn" data-variant="ghost" id="profile-trigger" aria-haspopup="menu" aria-controls="profile-menu" aria-expanded="false" aria-label="<?=e(t('حساب من'))?>">
            <span class="avatar account-avatar"><?=ui_icon('user')?></span><span class="hidden sm:block text-xs truncate max-w-36"><?=e($user['display_name'])?></span><?=ui_icon('chevron-down','size-3 hidden sm:block')?>
          </button>
          <div data-popover aria-hidden="true" data-align="end"><div role="menu" id="profile-menu" aria-labelledby="profile-trigger">
            <a role="menuitem" href="<?=e(url('admin/profile'))?>"><?=ui_icon('circle-user')?><?=e(t('حساب من'))?></a><hr role="separator">
            <form action="<?=e(url('logout'))?>" method="post"><?=csrf_field()?><button role="menuitem" type="submit"><?=ui_icon('log-out')?><?=e(t('خروج'))?></button></form>
          </div></div>
        </div>
      </div>
    </header>
    <div class="content-shell">
      <div class="page-header">
        <h1 class="page-title"><?=e($title)?></h1>
        <?php if(str_starts_with($route,'admin/layout')||$route==='admin/pages'):?>
        <div class="locale-selector">
          <span class="text-xs text-muted-foreground"><?=e(t('زبان محتوا'))?></span>
          <div class="locale-options" role="group" aria-label="<?=e(t('زبان محتوا'))?>">
          <?php foreach(Locale::languages() as $lc=>$meta):?><a class="btn" data-size="sm" data-variant="<?=Locale::content()===$lc?'primary':'outline'?>" href="<?=e(url(str_starts_with($route,'admin/layout')?'admin/layout':'admin/pages',['lang'=>$lc]))?>" lang="<?=e($lc)?>"><?=e($meta['name'])?></a><?php endforeach;?>
          </div>
        </div><?php endif;?>
      </div>
      <main id="main-content" class="admin-content">
        <?php if($flash):?><div class="alert" data-tone="<?=e($flash['type'])?>" role="status"><?=ui_icon($flash['type']==='danger'?'circle-alert':'info')?><div><?=e(t($flash['text']))?></div></div><?php endif;?>
        <?=$body?>
      </main>
      <footer class="admin-footer"><span><?=e($site)?></span><span dir="ltr">NIKCMS <?=e(CORE_VERSION)?></span></footer>
    </div>
  </div>
</div>
