<?php
declare(strict_types=1);
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
spl_autoload_register(function(string $class):void {
    if(!preg_match('/^Core\\\\[A-Za-z0-9_\\\\]+$/D',$class))return;
    $path=CORE_ROOT.'/app/'.str_replace('\\','/',substr($class,5)).'.php';
    if(is_file($path))require $path;
});
require CORE_ROOT.'/app/helpers.php';
