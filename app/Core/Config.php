<?php
namespace Core\Core;
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
final class Config {
    public const FILE=CORE_ROOT.'/storage/config.php';
    public static function installed():bool{return is_file(self::FILE);}
    public static function load():array{
        if(!self::installed())throw new HttpError(503,'نصب لازم است.');
        $c=require self::FILE;if(!is_array($c)||!isset($c['db'],$c['secret']))throw new HttpError(503,'تنظیمات نصب معتبر نیست.');
        return $c;
    }
    public static function write(array $v):void{
        if(self::installed())throw new HttpError(409,'سامانه قبلا نصب شده است.');
        $tmp=CORE_ROOT.'/storage/config-'.bin2hex(random_bytes(12)).'.php';
        $php="<?php\nif(!defined('CORE_BOOT')){http_response_code(404);exit;}\nreturn ".var_export($v,true).";\n";
        try{if(file_put_contents($tmp,$php,LOCK_EX)!==strlen($php))throw new HttpError(503,'پوشه storage قابل نوشتن نیست.');chmod($tmp,0600);if(!rename($tmp,self::FILE))throw new HttpError(503,'ذخیره تنظیمات نصب ناموفق بود.');}
        finally{if(is_file($tmp))unlink($tmp);}
    }
}
