<?php
declare(strict_types=1);
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function base_path():string{
    $p=str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME']??'/index.php'));
    return $p==='/'||$p==='.'?'':rtrim($p,'/');
}
function url(string $route='',array $params=[]):string{
    $p=base_path().'/index.php';
    if(!isset($params['lang'])&&class_exists('Core\Core\Locale')&&Core\Core\Locale::content()!==Core\Core\Locale::default())$params['lang']=Core\Core\Locale::content();
    return $p.($route!==''||$params?'?'.http_build_query(['r'=>$route]+$params,'','&',PHP_QUERY_RFC3986):'');
}
function asset(string $path):string{return base_path().'/assets/releases/'.CORE_ASSET_RELEASE.'/'.$path;}
function redirect(string $route,array $params=[]):never{header('Location: '.url($route,$params),true,303);exit;}
function csrf():string{if(empty($_SESSION['_csrf']))$_SESSION['_csrf']=bin2hex(random_bytes(32));return $_SESSION['_csrf'];}
function csrf_field():string{return '<input type="hidden" name="_csrf" value="'.e(csrf()).'">';}
function csrf_verify():void{
    if(!is_string($_POST['_csrf']??null)||!hash_equals(csrf(),$_POST['_csrf']))throw new Core\Core\HttpError(403,'درخواست معتبر نیست؛ صفحه را تازه کنید.');
}
function flash(string $text,string $type='success'):void{$_SESSION['_flash']=['text'=>t($text),'type'=>$type];}
function pull_flash():?array{$f=$_SESSION['_flash']??null;unset($_SESSION['_flash']);return $f;}
function param(string $key,string $default=''):string{return Core\Http\Input::post($key,$default);}
function qparam(string $key,string $default=''):string{return Core\Http\Input::query($key,$default);}
function normalize(string $v):string{return trim(strtr($v,array_combine(preg_split('//u','۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩',-1,PREG_SPLIT_NO_EMPTY),str_split('01234567890123456789'))+["\u{200C}"=>' ',"\u{0647}\u{0654}"=>'ه',"\u{06C0}"=>'ه']));}
function validate_text(string $v,int $min,int $max,string $label):string{$v=normalize($v);if(!mb_check_encoding($v,'UTF-8')||mb_strlen($v)<$min||mb_strlen($v)>$max)throw new Core\Core\HttpError(422,t('مقدار {field} معتبر نیست.',['{field}'=>t($label)]));return $v;}
function validate_password(string $v):string{if(strlen($v)<12||strlen($v)>72||str_contains($v,"\0"))throw new Core\Core\HttpError(422,'رمز عبور باید 12 تا 72 بایت باشد.');return $v;}
function uuid():string{$b=random_bytes(16);$b[6]=chr(ord($b[6])&15|64);$b[8]=chr(ord($b[8])&63|128);return vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex($b),4));}
function valid_uuid(string $v):bool{return (bool)preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D',$v);}
function is_https():bool{return (!empty($_SERVER['HTTPS'])&&strtolower((string)$_SERVER['HTTPS'])!=='off')||($_SERVER['SERVER_PORT']??'')==='443';}
function is_local():bool{return in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)&&in_array(explode(':',$_SERVER['HTTP_HOST']??'')[0],['localhost','127.0.0.1'],true);}
function json_value(mixed $v):string{return json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);}
function display_time(?string $utc,string $zone='Asia/Tehran'):string{if(!$utc)return '—';try{return (new DateTimeImmutable($utc,new DateTimeZone('UTC')))->setTimezone(new DateTimeZone($zone))->format('Y/m/d H:i');}catch(Throwable){return $utc;}}
function t(string $key,array $vars=[]):string{return Core\Core\Locale::translate($key,$vars);}
function locale_switch_url(string $kind,string $locale):string{
    $params=[];foreach(['id','slug','mode','from'] as $key){if(isset($_GET[$key])&&is_string($_GET[$key]))$params[$key]=$_GET[$key];}
    $params[$kind]=$locale;return url(Core\Core\Router::requested(),$params);
}

/** One local Lucide sprite; brand marks are supplied by Simple Icons. */
function ui_icon(string $name,string $class='icon'):string{
    $map=['dashboard'=>'layout-dashboard','file-description'=>'file-text','list-details'=>'list','user-edit'=>'user-round-pen','user-circle'=>'circle-user','menu-2'=>'menu','world'=>'globe','language'=>'languages','logout'=>'log-out','device-floppy'=>'save','dots'=>'ellipsis','grid-dots'=>'grid-3x3','edit'=>'square-pen','info-circle'=>'info','alert-circle'=>'circle-alert','layout-navbar'=>'panel-top','layout-bottombar'=>'panel-bottom','layout-sidebar'=>'panel-right','browser'=>'app-window','file-type-csv'=>'file-text','player-play'=>'play','palette'=>'palette','arrow-up'=>'arrow-up','arrow-down'=>'arrow-down','chevron-up'=>'chevron-up','chevron-down'=>'chevron-down','trash'=>'trash-2','user-plus'=>'user-round-plus','check'=>'check','search'=>'search'];
    $brands=['brand-instagram'=>'instagram','brand-linkedin'=>'linkedin','brand-whatsapp'=>'whatsapp','brand-aparat'=>'aparat'];
    if(isset($brands[$name]))return '<img class="'.e($class).' brand-icon" src="'.e(asset('vendor/ui/brands/'.$brands[$name].'.svg')).'" width="16" height="16" alt="" aria-hidden="true">';
    $name=$map[$name]??$name;
    if(!preg_match('/^[a-z0-9-]+$/D',$name))$name='circle-help';
    return '<svg class="'.e($class).'" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><use href="'.e(asset('vendor/ui/lucide-core.svg').'#'.$name).'"></use></svg>';
}
