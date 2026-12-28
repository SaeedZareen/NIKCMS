<?php
namespace Core\Core;
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
final class Registry {
    public const PERMISSIONS=[
        'dashboard.view'=>'مشاهده داشبورد','profile.manage'=>'مدیریت حساب شخصی','settings.view'=>'مشاهده تنظیمات','settings.manage'=>'اصلاح تنظیمات سایت',
        'users.view'=>'مشاهده کاربران','users.manage'=>'مدیریت کاربران','audit.view'=>'مشاهده رویدادها','system.view'=>'مشاهده وضعیت سیستم',
        'content.view'=>'مشاهده محتوا','content.edit'=>'ایجاد و ویرایش پیش نویس','content.publish'=>'انتشار و لغو انتشار','layout.view'=>'مشاهده چیدمان سایت','layout.edit'=>'ویرایش پیش نویس چیدمان','layout.publish'=>'انتشار چیدمان سایت','catalog.view'=>'مشاهده محصولات','catalog.edit'=>'ویرایش محصولات','catalog.import'=>'ایمپورت محصولات'
    ];
    public const ROLES=['owner'=>'مالک سامانه','admin'=>'مدیر محتوا و سایت','editor'=>'ویرایشگر محتوا','viewer'=>'مشاهده گر'];
    public static function rolePermissions():array{return [
        'owner'=>array_keys(self::PERMISSIONS),
        'admin'=>['dashboard.view','profile.manage','settings.view','settings.manage','audit.view','system.view','content.view','content.edit','content.publish','layout.view','layout.edit','layout.publish','catalog.view','catalog.edit','catalog.import'],
        'editor'=>['dashboard.view','profile.manage','content.view','content.edit','catalog.view','catalog.edit'],
        'viewer'=>['dashboard.view','profile.manage','content.view','catalog.view']
    ];}
    // Trusted module registry: only files shipped with a release are loaded.
    public const MODULES=[
        'core'=>['label'=>'هسته و داشبورد','version'=>CORE_VERSION],
        'accounts'=>['label'=>'حساب و دسترسی','version'=>CORE_VERSION],
        'settings'=>['label'=>'تنظیمات برند و سایت','version'=>CORE_VERSION],
        'content'=>['label'=>'محتوای پایه و نسخه ها','version'=>CORE_VERSION],
        'system'=>['label'=>'رویدادها و سلامت سیستم','version'=>CORE_VERSION],
        'catalog'=>['label'=>'کاتالوگ محصولات','version'=>CORE_VERSION],
        'media'=>['label'=>'کتابخانه رسانه','version'=>CORE_VERSION],
        'layout'=>['label'=>'مدیریت چیدمان و منوها','version'=>CORE_VERSION]
    ];
    public static function nav():array{return [
        ['admin','داشبورد','dashboard.view'],['admin/pages','صفحات پایه','content.view'],['admin/media','کتابخانه رسانه','content.view'],['admin/catalog','محصولات','catalog.view'],['admin/layout','چیدمان و منوها','layout.view'],['admin/theme','ظاهر و تایپوگرافی','settings.view'],['admin/languages','زبان ها','settings.view'],['admin/settings','تنظیمات سایت','settings.view'],
        ['admin/users','کاربران و نقش ها','users.view'],['admin/audit','رویدادها','audit.view'],['admin/system','وضعیت سیستم','system.view'],['admin/profile','حساب من','profile.manage']
    ];}
    public static function modules(\Core\Application\Context $context): array {
        return [
            new \Core\Modules\Admin\AuthModule($context),
            new \Core\Modules\Admin\DashboardModule($context),
            new \Core\Modules\Admin\SettingsModule($context),
            new \Core\Modules\Admin\AccountsModule($context),
            new \Core\Modules\Content($context->db,$context->settings,$context->auth,$context->audit),
            new \Core\Modules\Media($context),
            new \Core\Modules\Catalog($context),
            new \Core\Modules\Layout($context->db,$context->settings,$context->auth,$context->audit),
        ];
    }
    public static function register(Router $router,\Core\Application\Context $context):void{
        foreach(self::modules($context) as $module){
            if(!$module instanceof \Core\Modules\Module) throw new \LogicException('Invalid module contract');
            $module->register($router);
        }
    }
}
