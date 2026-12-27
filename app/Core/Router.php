<?php
namespace Core\Core;
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
final class Router {
    private array $routes=[];
    public function add(string $method,string $route,callable $handler,?string $permission=null):void{
        $method=strtoupper($method);$key=$method.' '.$route;
        if(isset($this->routes[$key]))throw new \LogicException('Conflicting route '.$key);
        $this->routes[$key]=[$handler,$permission];
    }
    public function run(string $method,string $route,?Auth $auth):void{
        $key=$method.' '.$route;
        if(!isset($this->routes[$key])){
            if(preg_match('~^page/([a-z0-9-]+)$~D',$route,$m)&&$method==='GET'&&isset($this->routes['GET page'])){$key='GET page';$_GET['slug']=$m[1];}
            else throw new HttpError(404,'صفحه پیدا نشد.');
        }
        [$call,$permission]=$this->routes[$key];
        if($permission!==null){if(!$auth||!$auth->user())redirect('login');if(!$auth->can($permission))throw new HttpError(403,'دسترسی لازم را ندارید.');}
        if($method==='POST')csrf_verify();
        $call();
    }
    public static function requested():string{
        if(isset($_GET['r']))$route=qparam('r');else{
            $path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)??'/';
            $base=base_path();if($base!==''&&str_starts_with($path,$base.'/'))$path=substr($path,strlen($base));
            $route=trim($path,'/');if($route==='index.php')$route='';
        }
        $route=trim($route,'/');
        if(strlen($route)>200||($route!==''&&!preg_match('~^[a-z0-9-]+(?:/[a-z0-9-]+)*$~D',$route)))throw new HttpError(404,'مسیر معتبر نیست.');
        return $route;
    }
}
