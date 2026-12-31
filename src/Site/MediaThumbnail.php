<?php
declare(strict_types=1);
namespace NikCms\Site;

/** Local, content-addressed derivative cache. Source authorization and integrity
 * must be checked by MediaStore/SiteController before this service is invoked.
 */
final readonly class MediaThumbnail
{
    public const SIDE=320;
    private const MAX_PIXELS=8000000;
    private const MAX_BYTES=524288;
    public function __construct(private string $storage){}

    /** @param array<string,mixed> $record
     * @return array{content:string,mime:string,digest:string,derived:bool}
     */
    public function variant(array $record,string $original):array
    {
        $mime=(string)$record['mime'];$source=(string)$record['digest'];
        $fallback=['content'=>$original,'mime'=>$mime,'digest'=>$source,'derived'=>false];
        $w=(int)$record['width'];$h=(int)$record['height'];
        if(!in_array($mime,['image/png','image/jpeg','image/webp'],true)||!preg_match('/\A[a-f0-9]{64}\z/',$source)||
           $w<1||$h<1||max($w,$h)<=self::SIDE||$w*$h>self::MAX_PIXELS)return $fallback;
        $scale=self::SIDE/max($w,$h);$nw=max(1,(int)round($w*$scale));$nh=max(1,(int)round($h*$scale));
        $dir=$this->storage.'/media-thumbs';
        if(is_link($dir)||(!is_dir($dir)&&!@mkdir($dir,0700,true)&&!is_dir($dir)))return $fallback;
        $path=$dir.'/'.$source.'-320-v1.thumb';
        $cached=$this->cached($path,$source,$mime,$nw,$nh,strlen($original));
        if($cached!==null)return $cached;
        if(!extension_loaded('gd'))return $fallback;
        $limit=ini_parse_quantity((string)ini_get('memory_limit'));
        // Conservative estimate with bounded pixels for both bundled and system GD.
        if($limit>0&&$limit-memory_get_usage(true)<12*$w*$h+16*1024*1024)return $fallback;
        if($mime==='image/jpeg'&&(str_contains($original,"ICC_PROFILE\0")||!$this->normalJpegOrientation($original)))return $fallback;
        if($mime==='image/png'&&(str_contains($original,'acTL')||str_contains($original,'iCCP')||str_contains($original,'eXIf')))return $fallback;
        $lockPath=$path.'.lock';
        if(is_link($lockPath))return $fallback;
        $lock=@fopen($lockPath,'c');if($lock===false)return $fallback;
        try{
            if(!@chmod($lockPath,0600)||!flock($lock,LOCK_EX|LOCK_NB))return $fallback;
            $cached=$this->cached($path,$source,$mime,$nw,$nh,strlen($original));
            if($cached!==null)return $cached;
            $bytes=$this->create($original,$mime,$w,$h,$nw,$nh);
            if($bytes===null||!$this->valid($bytes,$mime,$nw,$nh,strlen($original)))return $fallback;
            $digest=hash('sha256',$bytes);
            $header=json_encode(['source'=>$source,'digest'=>$digest,'mime'=>$mime,'width'=>$nw,'height'=>$nh],JSON_THROW_ON_ERROR)."\n";
            $tmp=@tempnam($dir,'thumb-');
            if($tmp===false)return $fallback;
            try{
                $payload=$header.$bytes;
                if(@file_put_contents($tmp,$payload,LOCK_EX)!==strlen($payload)||!@chmod($tmp,0600)||!@rename($tmp,$path))return $fallback;
            }finally{if(is_file($tmp))@unlink($tmp);}
            return ['content'=>$bytes,'mime'=>$mime,'digest'=>$digest,'derived'=>true];
        }catch(\Throwable $e){error_log('NIKCMS thumbnail unavailable: '.get_class($e));return $fallback;}
        finally{flock($lock,LOCK_UN);fclose($lock);}
    }

    /** @return array{content:string,mime:string,digest:string,derived:true}|null */
    private function cached(string $path,string $source,string $mime,int $w,int $h,int $originalBytes):?array
    {
        if(!is_file($path)||is_link($path))return null;
        $file=@fopen($path,'rb');if($file===false)return null;
        try{
            $line=fgets($file,1025);
            if($line===false||!str_ends_with($line,"\n"))return null;
            $meta=json_decode($line,true,16,JSON_THROW_ON_ERROR);
            if(!is_array($meta)||($meta['source']??null)!==$source||($meta['mime']??null)!==$mime||
                ($meta['width']??null)!==$w||($meta['height']??null)!==$h||!is_string($meta['digest']??null))return null;
            $bytes=stream_get_contents($file,self::MAX_BYTES+1);
            if(!is_string($bytes)||!$this->valid($bytes,$mime,$w,$h,$originalBytes)||!hash_equals($meta['digest'],hash('sha256',$bytes)))return null;
            return ['content'=>$bytes,'mime'=>$mime,'digest'=>$meta['digest'],'derived'=>true];
        }catch(\JsonException){return null;}
        finally{fclose($file);}
    }

    private function valid(string $bytes,string $mime,int $w,int $h,int $originalBytes):bool
    {
        if($bytes===''||strlen($bytes)>self::MAX_BYTES||strlen($bytes)>=$originalBytes)return false;
        $info=@getimagesizefromstring($bytes);
        return is_array($info)&&$info[0]===$w&&$info[1]===$h&&($info['mime']??null)===$mime;
    }

    private function normalJpegOrientation(string $original):bool
    {
        // Do not make a rotated camera preview if EXIF handling is unavailable.
        if(!function_exists('exif_read_data'))return false;
        $fp=fopen('php://temp','w+b');if($fp===false)return false;
        try{
            if(fwrite($fp,$original)!==strlen($original)||!rewind($fp))return false;
            $exif=@exif_read_data($fp,'IFD0',true,false);
            return (int)($exif['IFD0']['Orientation']??1)===1;
        }finally{fclose($fp);}
    }

    private function create(string $original,string $mime,int $w,int $h,int $nw,int $nh):?string
    {
        if($mime==='image/webp'&&!function_exists('imagewebp'))return null;
        // Avoid flattening animation or discarding a WebP ICC/EXIF profile.
        if($mime==='image/webp'&&substr($original,12,4)==='VP8X'&&(ord($original[20]??"\0")&0x2a)!==0)return null;
        $src=@imagecreatefromstring($original);
        if($src===false||imagesx($src)!==$w||imagesy($src)!==$h)return null;
        $dst=@imagecreatetruecolor($nw,$nh);
        if($dst===false)return null;
        if($mime!=='image/jpeg'){
            imagealphablending($dst,false);imagesavealpha($dst,true);
            $transparent=imagecolorallocatealpha($dst,0,0,0,127);
            if($transparent===false||!imagefill($dst,0,0,$transparent))return null;
        }
        imagecopyresampled($dst,$src,0,0,0,0,$nw,$nh,$w,$h);
        ob_start();
        try{
            $ok=match($mime){'image/jpeg'=>@imagejpeg($dst,null,82),'image/png'=>@imagepng($dst,null,6),'image/webp'=>@imagewebp($dst,null,82),default=>false};
            $data=ob_get_contents();
        }finally{ob_end_clean();}
        return $ok&&is_string($data)?$data:null;
    }
}
