<?php
declare(strict_types=1);

define('CORE_BOOT', true);
define('CORE_ROOT', __DIR__);
define('CORE_VERSION', trim((string) file_get_contents(CORE_ROOT . '/VERSION')));

// Do not silently use older static files after a partial cPanel extraction.
$releaseFile=CORE_ROOT.'/app/asset-release.php';
$release=is_file($releaseFile)?require $releaseFile:null;
$requiredAssets=['vendor/ui/basecoat-mira.css','vendor/ui/basecoat.min.js','core.css','admin.css','tables.css','core.js','tables.js','layout-manager.css','page-builder.css','page-builder.js'];
$valid=is_string($release)&&preg_match('/^[0-9]+\.[0-9]+\.[0-9]+-[a-f0-9]{16}$/D',$release)&&str_starts_with($release,CORE_VERSION.'-');
if($valid)foreach($requiredAssets as $f)if(!is_file(CORE_ROOT.'/assets/releases/'.$release.'/'.$f)){$valid=false;break;}
if(!$valid){
    http_response_code(503);header('Content-Type: text/plain; charset=UTF-8');header('Cache-Control: no-store');
    exit('بسته کامل رابط کاربری در دسترس نیست. فایل UPDATE یا cPanel همین نسخه را به صورت کامل استخراج کنید. اطلاعات دیتابیس را حذف نکنید.');
}
define('CORE_ASSET_RELEASE',$release);
unset($releaseFile,$release,$requiredAssets,$valid,$f);


require CORE_ROOT . '/app/bootstrap.php';
Core\Kernel::run();
