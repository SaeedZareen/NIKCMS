<?php
declare(strict_types=1);
namespace NikCms\Catalog;

/** Session-owned, hashed private stage; normalized large files never re-run SAX on GET/commit. */
final readonly class ImportStage
{
    private const MAX_NORMALIZED_BYTES=64*1024*1024;
    private const MAX_LINE_BYTES=8*1024*1024;
    public function __construct(private string $storage) {}

    /** @param array<string,mixed> $plan */
    public function create(string $json,array $plan,int $actor): void
    {
        if(strlen($json)>EntryEnvelope::MAX_BYTES)throw new \DomainException('اندازه فایل از سقف بررسی مستقیم بیشتر است.');
        $id=$this->newId();
        $path=$this->path($id);
        $fp=$this->openNew($path);
        try{
            if(fwrite($fp,$json)!==strlen($json)||!fflush($fp))throw new \RuntimeException('Stage write failed');
        }catch(\Throwable $e){fclose($fp);@unlink($path);throw $e;}
        fclose($fp);
        $this->install($id,$actor,hash('sha256',$json),(string)$plan['fingerprint'],'raw-v1');
    }

    /** @param array<string,mixed> $plan */
    public function createNormalized(EntryEnvelope $source,array $plan,int $actor):void
    {
        $id=$this->newId();$path=$this->path($id);$fp=$this->openNew($path);
        $ctx=hash_init('sha256');$size=0;
        try{
            $header=['source_digest'=>$source->digest,'revision'=>$source->revision,'config_revision'=>$source->configRevision,
                'metadata'=>$source->metadata,'approved'=>count($source->products),'unapproved'=>$source->unapproved];
            $write=static function(mixed $value)use($fp,$ctx,&$size):void{
                $line=json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION)."\n";
                $size+=strlen($line);
                if(strlen($line)>self::MAX_LINE_BYTES||$size>self::MAX_NORMALIZED_BYTES)throw new \DomainException('اندازه اطلاعات پردازش شده از سقف ذخیره پیش نمایش بیشتر است.');
                if(fwrite($fp,$line)!==strlen($line))throw new \RuntimeException('Stage write failed');
                hash_update($ctx,$line);
            };
            $write($header);
            foreach($source->products as $product)$write($product);
            if(!fflush($fp))throw new \RuntimeException('Stage flush failed');
        }catch(\Throwable $e){fclose($fp);@unlink($path);throw $e;}
        fclose($fp);
        $this->install($id,$actor,hash_final($ctx),(string)$plan['fingerprint'],'normalized-v1',$source->digest);
    }

    /** @return array{source:EntryEnvelope,fingerprint:string}|null */
    public function read(int $actor): ?array
    {
        $stage=$_SESSION['import_stage']??null;
        if(!is_array($stage)||($stage['actor']??null)!==$actor||($stage['expires']??0)<time()||
            !is_string($stage['id']??null)||!preg_match('/\A[a-f0-9]{48}\z/',$stage['id'])||
            !is_string($stage['digest']??null)||!is_string($stage['fingerprint']??null)){
            $this->clear();return null;
        }
        $path=$this->path($stage['id']);
        if(!is_file($path)||is_link($path)){$this->clear();return null;}
        $fp=fopen($path,'rb');if($fp===false)throw new \RuntimeException('Stage unavailable');
        try{
            if(!flock($fp,LOCK_SH))throw new \RuntimeException('Stage lock failed');
            $stat=fstat($fp);$size=$stat['size']??0;
            $format=$stage['format']??'raw-v1';
            if($format==='raw-v1'){
                if($size<1||$size>EntryEnvelope::MAX_BYTES)throw new \DomainException('پیش نمایش معتبر نیست.');
                $json=stream_get_contents($fp,EntryEnvelope::MAX_BYTES+1);
                if(!is_string($json)||strlen($json)!==$size||!hash_equals($stage['digest'],hash('sha256',$json)))throw new \DomainException('پیش نمایش تغییر کرده است.');
                $source=EntryEnvelope::parse($json);
            }elseif($format==='normalized-v1'){
                if($size<1||$size>self::MAX_NORMALIZED_BYTES)throw new \DomainException('پیش نمایش معتبر نیست.');
                $ctx=hash_init('sha256');$read=0;
                $next=static function()use($fp,$ctx,&$read):mixed{
                    $line=fgets($fp,self::MAX_LINE_BYTES+1);
                    if($line===false||!str_ends_with($line,"\n"))throw new \DomainException('پیش نمایش ناقص است.');
                    $read+=strlen($line);hash_update($ctx,$line);
                    return json_decode($line,true,128,JSON_THROW_ON_ERROR);
                };
                $header=$next();
                if(!is_array($header)||!is_int($header['approved']??null)||$header['approved']<0||$header['approved']>1000||
                    !is_string($stage['source_digest']??null)||($header['source_digest']??null)!==$stage['source_digest'])throw new \DomainException('پیش نمایش معتبر نیست.');
                $products=new EntryProductSpool(true);
                for($i=0;$i<$header['approved'];$i++){
                    $record=$next();
                    if(!is_array($record)||!is_string($record['id']??null)||!is_array($record['values']??null)||
                        !is_string($record['hash']??null)||!hash_equals($record['hash'],hash('sha256',json_encode($record['values'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION))))throw new \DomainException('رکورد پیش نمایش معتبر نیست.');
                    $products->append($record);
                }
                if($read!==$size||fgetc($fp)!==false||!hash_equals($stage['digest'],hash_final($ctx)))throw new \DomainException('پیش نمایش تغییر کرده است.');
                $source=EntryEnvelope::restoreVerifiedStage($header,$products);
            }else throw new \DomainException('پیش نمایش معتبر نیست.');
            return ['source'=>$source,'fingerprint'=>$stage['fingerprint']];
        }catch(\DomainException|\JsonException){$this->clear();return null;}
        finally{flock($fp,LOCK_UN);fclose($fp);}
    }

    public function clear(): void
    {
        $stage=$_SESSION['import_stage']??null;
        if(is_array($stage)&&is_string($stage['id']??null)&&preg_match('/\A[a-f0-9]{48}\z/',$stage['id'])){
            $file=$this->path($stage['id']);if(is_file($file)&&!is_link($file))@unlink($file);
        }
        unset($_SESSION['import_stage']);
    }

    private function newId():string
    {
        $dir=$this->storage.'/imports';
        if(!is_dir($dir)&&!@mkdir($dir,0700,true)&&!is_dir($dir))throw new \RuntimeException('Storage unavailable');
        foreach(glob($dir.'/*.json')?:[] as $old)if(is_file($old)&&!is_link($old)&&filemtime($old)<time()-3600)@unlink($old);
        return bin2hex(random_bytes(24));
    }
    /** @return resource */
    private function openNew(string $path)
    {
        $fp=fopen($path,'xb');
        if($fp===false)throw new \RuntimeException('Stage unavailable');
        if(!chmod($path,0600)){fclose($fp);@unlink($path);throw new \RuntimeException('Stage permissions failed');}
        return $fp;
    }
    private function path(string $id):string{return $this->storage.'/imports/'.$id.'.json';}
    private function install(string $id,int $actor,string $digest,string $fingerprint,string $format,?string $sourceDigest=null):void
    {
        $this->clear();
        $_SESSION['import_stage']=['id'=>$id,'actor'=>$actor,'expires'=>time()+1800,'digest'=>$digest,'fingerprint'=>$fingerprint,'format'=>$format,'source_digest'=>$sourceDigest];
    }
}
