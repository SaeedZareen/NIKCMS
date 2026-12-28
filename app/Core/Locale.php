<?php
namespace Core\Core;
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
final class Locale{
    private const DEFAULT_LANGS=['fa'=>['name'=>'فارسی','dir'=>'rtl','script'=>'arabic'],'en'=>['name'=>'English','dir'=>'ltr','script'=>'latin'],'ar'=>['name'=>'العربية','dir'=>'rtl','script'=>'arabic'],'ru'=>['name'=>'Русский','dir'=>'ltr','script'=>'latin']];
    private static ?array $registry=null;
    public static function languages():array{
        if(self::$registry!==null)return self::$registry;
        $f=CORE_ROOT.'/app/Lang/manifest.json';$raw=is_file($f)?json_decode(file_get_contents($f),true):null;$out=self::DEFAULT_LANGS;
        if(is_array($raw))foreach(array_slice($raw,0,32,true) as $code=>$meta){
            if(is_string($code)&&preg_match('/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})?$/D',$code)&&is_array($meta)&&is_string($meta['name']??null)&&(function_exists('mb_strlen')?mb_strlen($meta['name']):strlen($meta['name']))<=60&&in_array($meta['dir']??null,['ltr','rtl'],true)&&in_array($meta['script']??null,['arabic','latin'],true)&&is_file(CORE_ROOT.'/app/Lang/'.$code.'.json'))$out[$code]=$meta;
        }
        return self::$registry=$out;
    }
    private static string $ui='fa',$content='fa',$default='fa',$render='fa';
    private static array $enabled=['fa'];private static array $dictionaries=[];
    public static function boot(string $route,?Settings $settings=null):void{
        $all=array_keys(self::languages());
        $enabled=$settings?->get('enabled_locales',['fa'])??['fa'];self::$enabled=is_array($enabled)?array_values(array_intersect($all,$enabled)):['fa'];if(!self::$enabled)self::$enabled=['fa'];
        $default=$settings?->get('default_locale','fa')??'fa';self::$default=in_array($default,self::$enabled,true)?$default:self::$enabled[0];
        $admin=str_starts_with($route,'admin')||in_array($route,['login','logout','upgrade','install'],true)||($route===''&&$settings===null)||($route==='layout/logo'&&isset($_GET['preview']));
        $ui=$_GET['ui']??($_SESSION['ui_locale']??'fa');
        if(!is_string($ui)||!isset(self::languages()[$ui]))$ui='fa';
        if($admin&&isset($_GET['ui']))$_SESSION['ui_locale']=$ui;
        self::$ui=$ui;
        $lang=$_GET['lang']??self::$default;
        if(!is_string($lang)||!isset(self::languages()[$lang]))throw new HttpError(404,'زبان معتبر نیست.');
        if(!$admin&&!in_array($lang,self::$enabled,true))throw new HttpError(404,'زبان فعال نیست.');
        self::$content=$lang;self::$render=$admin?$ui:$lang;
    }
    public static function content():string{return self::$content;}
    public static function ui():string{return self::$ui;}
    public static function active():string{return self::$render;}
    public static function default():string{return self::$default;}
    public static function enabled():array{return self::$enabled;}
    public static function direction():string{return self::languages()[self::$render]['dir'];}
    public static function useContent():void{self::$render=self::$content;}
    public static function useUi():void{self::$render=self::$ui;}
    public static function translate(string $key,array $vars=[]):string{
        $lang=self::$render;
        if(!isset(self::$dictionaries[$lang])){
            $file=CORE_ROOT.'/app/Lang/'.$lang.'.json';$raw=is_file($file)?file_get_contents($file):'{}';$v=json_decode($raw?:'{}',true);self::$dictionaries[$lang]=is_array($v)?$v:[];
        }
        $trim=trim($key);$text=self::$dictionaries[$lang][$key]??self::$dictionaries[$lang][$trim]??$key;if($trim!==$key&&isset(self::$dictionaries[$lang][$trim])&&!isset(self::$dictionaries[$lang][$key]))$text=substr($key,0,strlen($key)-strlen(ltrim($key))).$text.substr($key,strlen(rtrim($key)));
        if(!is_string($text))$text=$key;
        return $vars?strtr($text,$vars):$text;
    }
    public static function forContent(string $key):string{$old=self::$render;self::$render=self::$content;try{return self::translate($key);}finally{self::$render=$old;}}
    public static function dictionary():array{
        $keys=['نوع مقصد','بدون مقصد','صفحه اصلی','صفحه سایت','پیوند بیرونی','انتخاب صفحه','(پیش نویس)','صفحه انتخاب شده','آدرس بیرونی','جابجایی با کشیدن','عنوان پیوند','انتقال به بالا','انتقال به پایین','حذف پیوند','زیرمنوها (','افزودن زیرمنو','پیوندی تعریف نشده است.','عنوان دکمه','عنوان گروه زیرمنو (اختیاری)','گروه زیرمنو','کنتراست متن قابل قبول است.','کنتراست متن ناکافی است.','خروجی جدول','ستون ها','فیلتر پیشرفته','بازنشانی جدول','کپی','چاپ جدول','CSV','Excel','نمایش جزئیات','جستجو در جدول','انتخاب کنید','حذف','افزودن ردیف','نوع فایل','نام رسانه','انتخاب رسانه','لینک خارجی','کتابخانه رسانه','مشاهده رسانه','نوع ظرف','مقدار','واحد','نام فام','کد','سوال','پاسخ','فایل JSON معتبر انتخاب کنید.','اطلاعات کاتالوگ نامعتبر است.','حجم یک محصول بیشتر از ظرفیت مجاز است. تنظیمات بارگذاری PHP را بررسی کنید.','حجم فایل JSON بیشتر از ظرفیت مجاز است.'];
        $out=[];foreach($keys as $k)$out[$k]=self::translate($k);return $out;
    }
}
