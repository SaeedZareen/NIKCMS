<?php
declare(strict_types=1);
namespace NikCms\Catalog;

final readonly class ImportStage
{
    public function __construct(private string $storage) {}

    /** @param array<string,mixed> $plan */
    public function create(string $json,array $plan,int $actor): void
    {
        $this->clear();
        $dir=$this->storage.'/imports';
        if (!is_dir($dir)&&!@mkdir($dir,0700,true)&&!is_dir($dir)) throw new \RuntimeException('Storage unavailable');
        foreach (glob($dir.'/*.json')?:[] as $old) if (is_file($old)&&filemtime($old)<time()-3600) @unlink($old);
        $id=bin2hex(random_bytes(24));
        $path=$dir.'/'.$id.'.json';
        if (file_put_contents($path,$json,LOCK_EX)!==strlen($json)) throw new \RuntimeException('Stage write failed');
        chmod($path,0600);
        $_SESSION['import_stage']=['id'=>$id,'actor'=>$actor,'expires'=>time()+1800,'digest'=>hash('sha256',$json),'fingerprint'=>$plan['fingerprint']];
    }

    /** @return array{source:EntryEnvelope,fingerprint:string}|null */
    public function read(int $actor): ?array
    {
        $stage=$_SESSION['import_stage']??null;
        if (!is_array($stage)||($stage['actor']??null)!==$actor||($stage['expires']??0)<time()||
            !is_string($stage['id']??null)||!preg_match('/\A[a-f0-9]{48}\z/',$stage['id'])) { $this->clear();return null; }
        $path=$this->storage.'/imports/'.$stage['id'].'.json';
        $json=is_file($path)?file_get_contents($path):false;
        if (!is_string($json)||!hash_equals($stage['digest'],hash('sha256',$json))) {$this->clear();return null;}
        return ['source'=>EntryEnvelope::parse($json),'fingerprint'=>(string)$stage['fingerprint']];
    }

    public function clear(): void
    {
        $stage=$_SESSION['import_stage']??null;
        if (is_array($stage)&&is_string($stage['id']??null)&&preg_match('/\A[a-f0-9]{48}\z/',$stage['id'])) {
            $file=$this->storage.'/imports/'.$stage['id'].'.json';
            if (is_file($file)) @unlink($file);
        }
        unset($_SESSION['import_stage']);
    }
}
