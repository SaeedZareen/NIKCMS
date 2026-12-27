<?php
namespace Core\Core;
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
final class Registry {
    public const PERMISSIONS=[
        'dashboard.view'=>'مشاهده داشبورد','profile.manage'=>'مدیریت حساب شخصی','settings.view'=>'مشاهده تنظیمات','settings.manage'=>'اصلاح تنظیمات سایت',
        'users.view'=>'مشاهده کاربران','users.manage'=>'مدیریت کاربران','audit.view'=>'مشاهده رویدادها','system.view'=>'مشاهده وضعیت سیستم',
        'content.view'=>'مشاهده محتوا','content.edit'=>'ایجاد و ویرایش پیش نویس','content.publish'=>'انتشار و لغو انتشار','layout.view'=>'مشاهده چیدمان سایت','layout.edit'=>'ویرایش پیش نویس چیدمان','layout.publish'=>'انتشار چیدمان سایت'
    ];
    public const ROLES=['owner'=>'مالک سامانه','admin'=>'مدیر محتوا و سایت','editor'=>'ویرایشگر محتوا','viewer'=>'مشاهده گر'];
    public static function rolePermissions():array{return [
        'owner'=>array_keys(self::PERMISSIONS),
        'admin'=>['dashboard.view','profile.manage','settings.view','settings.manage','audit.view','system.view','content.view','content.edit','content.publish','layout.view','layout.edit','layout.publish'],
        'editor'=>['dashboard.view','profile.manage','content.view','content.edit'],
        'viewer'=>['dashboard.view','profile.manage','content.view']
    ];}
    // Trusted module registry: only files shipped with a release are loaded.
    public const MODULES=[
        'core'=>['label'=>'هسته و داشبورد','version'=>'0.3.1'],
        'accounts'=>['label'=>'حساب و دسترسی','version'=>'0.3.1'],
        'settings'=>['label'=>'تنظیمات برند و سایت','version'=>'0.3.1'],
        'content'=>['label'=>'محتوای پایه و نسخه ها','version'=>'0.3.1'],
        'system'=>['label'=>'رویدادها و سلامت سیستم','version'=>'0.3.1'],
        'layout'=>['label'=>'مدیریت چیدمان و منوها','version'=>'0.3.1']
    ];
    public static function nav():array{return [
        ['admin','داشبورد','dashboard.view'],['admin/pages','صفحات پایه','content.view'],['admin/layout','چیدمان و منوها','layout.view'],['admin/theme','ظاهر و تایپوگرافی','settings.view'],['admin/languages','زبان ها','settings.view'],['admin/settings','تنظیمات سایت','settings.view'],
        ['admin/users','کاربران و نقش ها','users.view'],['admin/audit','رویدادها','audit.view'],['admin/system','وضعیت سیستم','system.view'],['admin/profile','حساب من','profile.manage']
    ];}
    public static function register(Router $router,\Core\Modules\Admin $admin,\Core\Modules\Content $content,\Core\Modules\Layout $layout):void{
        $admin->register($router);$content->register($router);$layout->register($router);
    }
}
