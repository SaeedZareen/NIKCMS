<?php
if (!defined('CORE_BOOT')) { http_response_code(404); exit; }
use Core\Core\Locale;
use Core\Core\Registry;

$navItems = Registry::nav();
$navIcons = ['admin'=>'dashboard','admin/pages'=>'file-description','admin/layout'=>'layout','admin/theme'=>'palette','admin/languages'=>'language','admin/settings'=>'settings','admin/users'=>'users','admin/audit'=>'list-details','admin/system'=>'server','admin/profile'=>'user-circle'];
$groups = [
    'مدیریت سامانه'=>['admin','admin/pages','admin/layout'],
    'تنظیمات سایت'=>['admin/theme','admin/languages','admin/settings'],
    'کاربران و نقش ها'=>['admin/users','admin/audit','admin/system','admin/profile']
];

$renderNav = static function() use($navItems,$groups,$navIcons,$auth,$route):void { ?>
    <nav aria-label="<?=e(t('منوی مدیریت'))?>" class="w-100">
        <?php foreach($groups as $section=>$routes):
            $visible=array_filter($navItems,fn($item)=>in_array($item[0],$routes,true)&&$auth->can($item[2]));
            if(!$visible)continue;?>
            <div class="nav-caption px-3 pt-3 pb-2 small"><?=e(t($section))?></div>
            <ul class="navbar-nav flex-column">
            <?php foreach($visible as [$link,$label,$perm]):$active=$link==='admin'?$route==='admin':str_starts_with($route,$link);?>
                <li class="nav-item <?=$active?'active':''?>">
                    <a class="nav-link <?=$active?'active':''?>" href="<?=e(url($link))?>" <?=$active?'aria-current="page"':''?>>
                        <span class="nav-link-icon"><i class="ti ti-<?=e($navIcons[$link]??'grid-dots')?> icon" aria-hidden="true"></i></span>
                        <span class="nav-link-title"><?=e(t($label))?></span>
                    </a>
                </li>
            <?php endforeach;?>
            </ul>
        <?php endforeach;?>
    </nav>
<?php };
$renderBrand=static function()use($panel):void { ?>
    <a class="navbar-brand py-4 px-3 d-flex align-items-center gap-2" href="<?=e(url('admin'))?>">
      <span class="avatar bg-primary-lt"><i class="ti ti-layout-dashboard icon" aria-hidden="true"></i></span>
      <span class="fw-semibold min-w-0 nikcms-sidebar-brand">NIKCMS<span class="d-block small fw-normal"><?=e($panel)?></span></span>
    </a>
<?php }; ?>
<div class="page nikcms-page">
    <aside class="navbar navbar-vertical navbar-expand-lg navbar-dark d-none d-lg-flex nikcms-sidebar" data-bs-theme="dark">
        <div class="container-fluid align-items-stretch px-0">
            <?php $renderBrand(); ?>
            <div class="nikcms-sidebar-nav flex-fill overflow-auto"><?php $renderNav(); ?></div>
            <div class="navbar-footer border-top mt-auto p-3 d-flex align-items-center justify-content-between">
                <span class="badge bg-success-lt"><?=e(t('هسته فعال'))?></span>
                <small class="text-secondary" dir="ltr">v<?=e(CORE_VERSION)?></small>
            </div>
        </div>
    </aside>
    <aside class="offcanvas offcanvas-start d-lg-none nikcms-sidebar nikcms-offcanvas" id="adminMenu" data-bs-theme="dark" tabindex="-1" aria-labelledby="admin-menu-label">
        <div class="offcanvas-header">
            <h2 class="offcanvas-title h5 mb-0" id="admin-menu-label"><?=e(t('منوی مدیریت'))?></h2>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="<?=e(t('بستن'))?>"></button>
        </div>
        <div class="offcanvas-body p-0"><?php $renderBrand(); $renderNav(); ?></div>
    </aside>
    <div class="page-wrapper nikcms-wrapper">
        <header class="navbar navbar-expand-md d-print-none nikcms-topbar">
            <div class="container-xl flex-nowrap">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <button class="btn btn-icon d-lg-none admin-menu-toggle" type="button" data-bs-toggle="offcanvas" data-bs-target="#adminMenu" aria-controls="adminMenu" aria-label="<?=e(t('منوی مدیریت'))?>"><i class="ti ti-menu-2 icon" aria-hidden="true"></i></button>
                    <div class="d-lg-none text-truncate fw-bold"><?=e($panel)?></div>
                    <div class="d-none d-lg-block text-secondary"><?=e(t('پنل مدیریت'))?></div>
                </div>
                <div class="navbar-nav flex-row align-items-center gap-2 ms-auto">
                    <a class="btn btn-icon btn-ghost-secondary" href="<?=e(url('', ['lang'=>Locale::default()]))?>" title="<?=e(t('مشاهده سایت'))?>" aria-label="<?=e(t('مشاهده سایت'))?>" target="_blank" rel="noopener"><i class="ti ti-external-link icon" aria-hidden="true"></i></a>
                    <div class="nav-item dropdown">
                        <button class="btn btn-icon btn-ghost-secondary" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="<?=e(t('انتخاب زبان'))?>"><i class="ti ti-language icon" aria-hidden="true"></i></button>
                        <div class="dropdown-menu dropdown-menu-end">
                            <?php foreach(Locale::languages() as $lc=>$meta):?><a class="dropdown-item <?=Locale::ui()===$lc?'active':''?>" href="<?=e(locale_switch_url('ui',$lc))?>" lang="<?=e($lc)?>" dir="<?=e($meta['dir'])?>"><?=e($meta['name'])?></a><?php endforeach;?>
                        </div>
                    </div>
                    <div class="nav-item dropdown">
                        <button class="nav-link py-0 px-1 border-0 bg-transparent" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="<?=e(t('حساب من'))?>">
                            <span class="avatar avatar-sm bg-primary-lt"><i class="ti ti-user icon" aria-hidden="true"></i></span>
                            <span class="d-none d-md-block ps-2 text-start"><span class="d-block"><?=e($user['display_name'])?></span><span class="d-block small text-secondary"><?=e(t(Registry::ROLES[$user['role_key']]))?></span></span>
                        </button>
                        <div class="dropdown-menu dropdown-menu-end">
                            <a class="dropdown-item" href="<?=e(url('admin/profile'))?>"><i class="ti ti-user-circle icon me-2" aria-hidden="true"></i><?=e(t('حساب من'))?></a>
                            <div class="dropdown-divider"></div>
                            <form action="<?=e(url('logout'))?>" method="post"><?=csrf_field()?><button class="dropdown-item" type="submit"><i class="ti ti-logout icon me-2" aria-hidden="true"></i><?=e(t('خروج'))?></button></form>
                        </div>
                    </div>
                </div>
            </div>
        </header>
        <div class="page-header d-print-none">
            <div class="container-xl">
                <div class="row g-2 align-items-center">
                    <div class="col">
                        <div class="page-pretitle"><?=e(t('پنل مدیریت'))?></div>
                        <h1 class="page-title"><?=e($title)?></h1>
                    </div>
                    <?php if(str_starts_with($route,'admin/layout')||$route==='admin/pages'):?>
                    <div class="col-12 col-sm-auto">
                        <div class="d-flex flex-column gap-1">
                            <span class="form-label mb-0"><?=e(t('زبان محتوا'))?></span>
                            <div class="btn-list locale-options" role="group" aria-label="<?=e(t('زبان محتوا'))?>">
                                <?php foreach(Locale::languages() as $lc=>$meta):?><a class="btn btn-sm <?=Locale::content()===$lc?'btn-primary':'btn-outline-secondary'?>" href="<?=e(url(str_starts_with($route,'admin/layout')?'admin/layout':'admin/pages',['lang'=>$lc]))?>" lang="<?=e($lc)?>"><?=e($meta['name'])?></a><?php endforeach;?>
                            </div>
                        </div>
                    </div><?php endif;?>
                </div>
            </div>
        </div>
        <main class="page-body" id="main-content"><div class="container-xl">
            <?php if($flash):?><div class="alert alert-<?=e($flash['type'])?>" role="status"><div class="d-flex"><div class="me-2"><i class="ti ti-info-circle icon alert-icon" aria-hidden="true"></i></div><div><?=e(t($flash['text']))?></div></div></div><?php endif;?>
            <?=$body?>
        </div></main>
        <footer class="footer footer-transparent d-print-none"><div class="container-xl"><div class="row align-items-center"><div class="col text-secondary"><?=e($site)?></div><div class="col-auto text-secondary" dir="ltr">NIKCMS <?=e(CORE_VERSION)?></div></div></div></footer>
    </div>
</div>
