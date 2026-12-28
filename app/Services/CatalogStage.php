<?php
declare(strict_types=1);
namespace Core\Services;
use Core\Core\HttpError;
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
/** Ephemeral upload, bound to authenticated owner's session and exact reviewed plan. */
final class CatalogStage {
    private const PREFIX="<?php exit; ?>\n";
    public static function limit():int{
        $raw=trim((string)ini_get('memory_limit'));$n=(int)$raw;
        $bytes=$n<0?256*1024*1024:$n*match(strtolower(substr($raw,-1))){'g'=>1073741824,'m'=>1048576,'k'=>1024,default=>1};
        return min(32*1024*1024,max(1024*1024,(int)floor(($bytes-memory_get_usage(true))/6)));
    }
    private static function path(string $id):string{
        if(!valid_uuid($id))throw new HttpError(422,'پیش نمایش ایمپورت تغییر کرده است.');
        return CORE_ROOT.'/storage/catalog-stage-'.$id.'.php';
    }
    public static function upload(array $f):string{
        if(($f['error']??null)!==UPLOAD_ERR_OK||!is_string($f['tmp_name']??null)||!is_uploaded_file($f['tmp_name']))throw new HttpError(422,'فایل JSON معتبر انتخاب کنید.');
        $size=filesize($f['tmp_name']);if($size===false||$size<1||$size>self::limit())throw new HttpError(422,'حجم فایل JSON بیشتر از ظرفیت مجاز است.');
        $raw=file_get_contents($f['tmp_name']);if(!is_string($raw)||strlen($raw)!==$size)throw new HttpError(422,'فایل JSON معتبر انتخاب کنید.');return $raw;
    }
    public static function create(string $raw,string $actor,string $fingerprint):string{
        self::clear();$now=time();
        // Keep expired stages bounded even if the original browser never returns.
        foreach(glob(CORE_ROOT.'/storage/catalog-stage-*.php')?:[] as $p){if(is_file($p)&&filemtime($p)<$now-1800)@unlink($p);}
        $id=uuid();$path=self::path($id);
        $fp=fopen($path,'xb');if(!$fp)throw new HttpError(503,'ذخیره موقت ایمپورت ممکن نیست.');
        try{$data=self::PREFIX.$raw;if(fwrite($fp,$data)!==strlen($data))throw new HttpError(503,'ذخیره موقت ایمپورت ممکن نیست.');}catch(\Throwable $e){fclose($fp);@unlink($path);throw $e;}
        fclose($fp);chmod($path,0600);
        $_SESSION['catalog_stage']=['id'=>$id,'actor'=>$actor,'expires'=>$now+1800,'hash'=>hash('sha256',$raw),'fingerprint'=>$fingerprint];return $id;
    }
    public static function read(string $id,string $actor):array{
        $s=$_SESSION['catalog_stage']??null;
        if(!is_array($s)||$s['actor']!==$actor||!hash_equals($s['id'],$id)||$s['expires']<time())throw new HttpError(409,'پیش نمایش ایمپورت تغییر کرده است.');
        $path=self::path($id);$size=is_file($path)?filesize($path):false;
        if($size===false||$size>self::limit()+strlen(self::PREFIX))throw new HttpError(409,'پیش نمایش ایمپورت تغییر کرده است.');
        $bytes=file_get_contents($path);if(!is_string($bytes)||!str_starts_with($bytes,self::PREFIX))throw new HttpError(409,'پیش نمایش ایمپورت تغییر کرده است.');
        $raw=substr($bytes,strlen(self::PREFIX));if(!hash_equals($s['hash'],hash('sha256',$raw)))throw new HttpError(409,'پیش نمایش ایمپورت تغییر کرده است.');
        return [$raw,$s['fingerprint']];
    }
    public static function clear():void{
        $id=$_SESSION['catalog_stage']['id']??null;
        if(is_string($id)&&valid_uuid($id))@unlink(self::path($id));unset($_SESSION['catalog_stage']);
    }
}
