<?php
declare(strict_types=1);

use NikCms\Core\Kernel;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

ini_set('display_errors','0');
ini_set('session.use_strict_mode','1');
ini_set('session.use_only_cookies','1');
session_name('NIKCMSNEXT');
$requestSecure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' && $_SERVER['HTTPS'] !== '';
$base = rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME']??'/index.php')),'/');
session_set_cookie_params(['lifetime'=>0,'path'=>$base.'/', 'secure'=>$requestSecure,'httponly'=>true,'samesite'=>'Strict']);
session_start();
require dirname(__DIR__).'/vendor/autoload.php';

try {
    $request=Request::createFromGlobals();
    $path=parse_url($request->getRequestUri(),PHP_URL_PATH);
    if (!in_array($path, [$base.'/', $base.'/index.php'], true)) {
        $response=new Response('صفحه مورد نظر یافت نشد.',404,['Content-Type'=>'text/plain; charset=UTF-8']);
    } else {
        $response=(new Kernel(dirname(__DIR__),$base))->handle($request);
    }
} catch (\Symfony\Component\HttpFoundation\Exception\BadRequestException) {
    $response=new Response('درخواست نامعتبر است.',400,['Content-Type'=>'text/plain; charset=UTF-8']);
} catch (\Throwable $e) {
    error_log('NIKCMS request failed: '.get_class($e));
    $response=new Response('سامانه موقتا در دسترس نیست.',503,['Content-Type'=>'text/plain; charset=UTF-8']);
}
foreach ([
    'Cache-Control'=>'no-store',
    'X-Content-Type-Options'=>'nosniff',
    'X-Frame-Options'=>'DENY',
    'Referrer-Policy'=>'same-origin',
    'Permissions-Policy'=>'camera=(), microphone=(), geolocation=()',
    'Content-Security-Policy'=>"default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'; object-src 'none'",
] as $key=>$value) $response->headers->set($key,$value);
$response->send();
