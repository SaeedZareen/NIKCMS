<?php
declare(strict_types=1);
namespace NikCms\Catalog;

/** Private transport only. No catalog writes or approval until a complete verified preview. */
final readonly class ChunkedEntryUpload
{
    public const CHUNK_BYTES=262144;
    public const MAX_BYTES=53*1024*1024;
    public const TTL=1800;
    public function __construct(private string $storage){}

    /** @return array{id:string,offset:int,size:int,chunk_bytes:int} */
    public function begin(int $actor,int $size,string $digest):array
    {
        if($size<1||$size>self::MAX_BYTES||!self::validDigest($digest))throw new \DomainException('اندازه یا شناسه فایل معتبر نیست.');
        $state=$this->active($actor);
        if($state!==null&&$state['size']===$size&&hash_equals($state['digest'],$digest)){
            $this->renew($state);
            return $this->progress($state);
        }
        $this->clear();
        $dir=$this->storage.'/entry-chunks';
        if(!is_dir($dir)&&!@mkdir($dir,0700,true)&&!is_dir($dir))throw new \RuntimeException('Upload storage unavailable');
        foreach(glob($dir.'/*.part')?:[] as $old)if(is_file($old)&&!is_link($old)&&filemtime($old)<time()-3600)@unlink($old);
        $id=bin2hex(random_bytes(24));$path=$this->path($id);
        $file=fopen($path,'xb');if($file===false)throw new \RuntimeException('Cannot start upload');
        fclose($file);if(!chmod($path,0600)){@unlink($path);throw new \RuntimeException('Upload permissions failed');}
        $state=['id'=>$id,'actor'=>$actor,'size'=>$size,'digest'=>$digest,'expires'=>time()+self::TTL];
        $_SESSION['entry_upload']=$state;
        return $this->progress($state);
    }

    /** @return array{id:string,offset:int,size:int,chunk_bytes:int} */
    public function append(int $actor,string $id,int $offset,string $digest,string $bytes):array
    {
        $state=$this->requireState($actor,$id);
        if($offset<0||$offset>=$state['size']||$offset%self::CHUNK_BYTES!==0||strlen($bytes)!==min(self::CHUNK_BYTES,$state['size']-$offset)||!self::validDigest($digest)||!hash_equals($digest,hash('sha256',$bytes)))throw new \DomainException('قطعه یا هش فایل معتبر نیست.');
        $fp=fopen($this->path($id),'r+b');if($fp===false)throw new \RuntimeException('Upload unavailable');
        try{
            if(!flock($fp,LOCK_EX))throw new \RuntimeException('Upload lock unavailable');
            $stat=fstat($fp);
            if($stat===false||$stat['size']!==$offset)throw new \DomainException('موقعیت انتقال تغییر کرده است؛ انتقال را دوباره ادامه دهید.');
            if(fseek($fp,$offset)!==0)throw new \RuntimeException('Upload seek failed');
            $written=0;$length=strlen($bytes);
            while($written<$length){
                $n=fwrite($fp,substr($bytes,$written));
                if($n===false||$n===0){ftruncate($fp,$offset);throw new \RuntimeException('Upload write failed');}
                $written+=$n;
            }
            if(!fflush($fp)){ftruncate($fp,$offset);throw new \RuntimeException('Upload flush failed');}
        }finally{flock($fp,LOCK_UN);fclose($fp);}
        $this->renew($state);
        return $this->progress($state);
    }

    /** @return array{path:string,digest:string,size:int} */
    public function completeFile(int $actor,string $id):array
    {
        $state=$this->requireState($actor,$id);
        $path=$this->path($id);
        $fp=fopen($path,'rb');if($fp===false)throw new \RuntimeException('Upload unavailable');
        try{
            if(!flock($fp,LOCK_SH))throw new \RuntimeException('Upload lock unavailable');
            $stat=fstat($fp);
            if($stat===false||$stat['size']!==$state['size'])throw new \DomainException('انتقال فایل هنوز کامل نشده است.');
            $ctx=hash_init('sha256');
            $read=hash_update_stream($ctx,$fp);
            $digest=hash_final($ctx);
        }finally{flock($fp,LOCK_UN);fclose($fp);}
        if($read!==$state['size']||!hash_equals($state['digest'],$digest)){
            $this->clear();throw new \DomainException('هش نهایی فایل مطابقت ندارد؛ فایل را دوباره منتقل کنید.');
        }
        $this->renew($state);
        return ['path'=>$path,'digest'=>$digest,'size'=>$read];
    }

    public function clear():void
    {
        $s=$_SESSION['entry_upload']??null;
        if(is_array($s)&&is_string($s['id']??null)&&preg_match('/\A[a-f0-9]{48}\z/',$s['id'])){
            $path=$this->path($s['id']);if(is_file($path)&&!is_link($path))@unlink($path);
        }
        unset($_SESSION['entry_upload']);
    }

    /** @return array{id:string,actor:int,size:int,digest:string,expires:int}|null */
    private function active(int $actor):?array
    {
        $s=$_SESSION['entry_upload']??null;
        if(!is_array($s)||($s['actor']??null)!==$actor||($s['expires']??0)<time()||!is_string($s['id']??null)||!preg_match('/\A[a-f0-9]{48}\z/',$s['id'])||!is_int($s['size']??null)||$s['size']<1||$s['size']>self::MAX_BYTES||!is_string($s['digest']??null)||!self::validDigest($s['digest']))return null;
        $path=$this->path($s['id']);clearstatcache(true,$path);
        if(!is_file($path)||is_link($path))return null;
        $offset=filesize($path);
        if($offset===false||$offset>$s['size']||($offset!==$s['size']&&$offset%self::CHUNK_BYTES!==0))return null;
        return $s;
    }
    /** @return array{id:string,actor:int,size:int,digest:string,expires:int} */
    private function requireState(int $actor,string $id):array
    {
        $state=$this->active($actor);
        if($state===null||!hash_equals($state['id'],$id))throw new \DomainException('انتقال یافت نشد یا منقضی شده است.');
        return $state;
    }
    /** @param array{id:string,actor:int,size:int,digest:string,expires:int} $s */
    private function renew(array $s):void
    {
        $s['expires']=time()+self::TTL;$_SESSION['entry_upload']=$s;touch($this->path($s['id']));
    }
    /** @param array{id:string,actor:int,size:int,digest:string,expires:int} $s @return array{id:string,offset:int,size:int,chunk_bytes:int} */
    private function progress(array $s):array
    {
        $path=$this->path($s['id']);clearstatcache(true,$path);$size=filesize($path);
        if($size===false)throw new \RuntimeException('Upload size unavailable');
        return ['id'=>$s['id'],'offset'=>$size,'size'=>$s['size'],'chunk_bytes'=>self::CHUNK_BYTES];
    }
    private function path(string $id):string{return $this->storage.'/entry-chunks/'.$id.'.part';}
    private static function validDigest(string $hash):bool{return preg_match('/\A[a-f0-9]{64}\z/',$hash)===1;}
}
