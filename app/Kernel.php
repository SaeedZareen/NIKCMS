<?php
namespace Core;
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
use Core\Core\{Auth,Audit,Config,Database,HttpError,Installer,Migrations,Registry,Router,Settings,View,Locale};
use Core\Modules\{Admin,Content,Layout};
final class Kernel {
    public static function run():void{
        date_default_timezone_set('UTC');ini_set('display_errors','0');
        header('X-Content-Type-Options: nosniff');header('X-Frame-Options: DENY');header('Referrer-Policy: strict-origin-when-cross-origin');
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; font-src 'self'; img-src 'self' data:; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'");
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');header('Cache-Control: no-store');
        $settings=null;$auth=null;$isAdmin=false;
        try{
            if(!is_https()&&!is_local())throw new HttpError(403,'برای استفاده امن، HTTPS را فعال کنید.');
            ini_set('session.use_strict_mode','1');ini_set('session.use_only_cookies','1');
            session_name('CORECMS_'.substr(hash('sha256',CORE_ROOT),0,12));
            session_set_cookie_params(['lifetime'=>0,'path'=>(base_path()?:'').'/','secure'=>is_https(),'httponly'=>true,'samesite'=>'Strict']);
            if(!session_start())throw new HttpError(503,'امکان ایجاد نشست نیست.');
            $route=Router::requested();if(!Config::installed())Locale::boot($route);$method=$_SERVER['REQUEST_METHOD']??'GET';
            if(!in_array($method,['GET','POST'],true))throw new HttpError(405,'روش درخواست مجاز نیست.');
            if(!Config::installed()){
                if($route!=='install'&&$route!=='')redirect('install');
                if($method==='POST'){csrf_verify();Installer::create();redirect('login');}
                View::show('install',['requirements'=>Installer::requirements()],'راه اندازی اولیه');return;
            }
            if($route==='install')throw new HttpError(404,'نصب قبلا انجام شده است.');
            $cfg=Config::load();$db=Database::connect($cfg['db']);
            $settings=new Settings($db);Locale::boot($route,$settings);$audit=new Audit($db);$auth=new Auth($db,$audit,$cfg['secret']);
            $migration=Migrations::installedVersion($db);
            if($migration!==Migrations::LATEST){
                if(!in_array($migration,['001','002'],true))throw new HttpError(503,'نسخه ساختار دیتابیس با هسته هماهنگ نیست. راهنمای ارتقا را بررسی کنید.');
                if($route==='login'){
                    if($method==='POST'){csrf_verify();try{$auth->attempt(param('username'),param('password'));redirect('upgrade');}catch(HttpError $e){http_response_code($e->status);View::show('login',['loginError'=>$e->getMessage()],'ورود مالک',$settings,$auth);return;}}
                    if($auth->user())redirect('upgrade');
                    View::show('login',[],'ورود مالک',$settings,$auth);return;
                }
                if($route==='logout'&&$method==='POST'){csrf_verify();$auth->logout();redirect('login');}
                if($route==='upgrade'&&$method==='POST'){
                    csrf_verify();$owner=$auth->user();
                    if(!$owner||$owner['role_key']!=='owner')throw new HttpError(403,'فقط مالک می تواند ارتقا را اجرا کند.');
                    if(param('backup')!=='1')throw new HttpError(422,'ابتدا بکاپ را تایید کنید.');
                    Migrations::upgrade($db,$cfg['db']['database']);
                    $audit->event($owner['id'],'core.upgrade',null,['from'=>$migration,'to'=>Migrations::LATEST]);
                    flash('ارتقای ساختار دیتابیس با موفقیت انجام شد.');redirect('admin');
                }
                if($route==='upgrade'||str_starts_with($route,'admin')){if($method!=='GET')throw new HttpError(503,'ابتدا ارتقا را تکمیل کنید.');if(!$auth->user())redirect('login');View::show('upgrade',['currentVersion'=>$migration,'targetVersion'=>Migrations::LATEST],'ارتقای سامانه',$settings,$auth);return;}
                throw new HttpError(503,'سامانه در حال ارتقا است.');
            }
            if($route==='upgrade'){if($method!=='GET')throw new HttpError(409,'ارتقا قبلا انجام شده است.');redirect('admin');}
            $isAdmin=str_starts_with($route,'admin')&&$auth->user()!==null;
            $router=new Router();
            $admin=new Admin($db,$settings,$auth,$audit);$content=new Content($db,$settings,$auth,$audit);
            Registry::register($router,$admin,$content,new Layout($db,$settings,$auth,$audit));
            $router->run($method,$route,$auth);
        }catch(HttpError $x){
            http_response_code($x->status);
            // Never disclose secrets. Keep validation errors meaningful.
            try{View::show('error',['status'=>$x->status,'message'=>t($x->getMessage())],'خطا',$settings,$auth,$isAdmin);}catch(\Throwable){echo '<!doctype html><meta charset="utf-8"><p dir="rtl">'.e(t($x->getMessage())).'</p>';}
        }catch(\Throwable $x){
            error_log('Core CMS internal error: '.get_class($x).' '.$x->getCode());
            http_response_code(500);
            try{View::show('error',['status'=>500,'message'=>t('خطای داخلی رخ داد؛ لاگ PHP را بررسی کنید.')],'خطا',$settings,$auth,$isAdmin);}catch(\Throwable){echo '<!doctype html><meta charset="utf-8"><p dir="rtl">خطای داخلی</p>';}
        }
    }
}
