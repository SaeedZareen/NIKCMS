<?php
declare(strict_types=1);

use NikCms\Catalog\{EntryEnvelope,ImportStage};
use PHPUnit\Framework\TestCase;

final class ImportStageTest extends TestCase
{
    private string $storage;
    private ImportStage $stage;
    protected function setUp():void
    {
        $_SESSION=[];
        $this->storage=sys_get_temp_dir().'/nikcms-stage-test-'.bin2hex(random_bytes(8));mkdir($this->storage,0700);
        $this->stage=new ImportStage($this->storage);
    }
    protected function tearDown():void
    {
        $this->stage->clear();
        foreach(glob($this->storage.'/imports/*.json')?:[] as $path)unlink($path);
        if(is_dir($this->storage.'/imports'))rmdir($this->storage.'/imports');
        rmdir($this->storage);$_SESSION=[];
    }
    private function source():EntryEnvelope
    {
        $x=json_decode((string)file_get_contents(dirname(__DIR__).'/docs/catalog-seed.json'),true,flags:JSON_THROW_ON_ERROR);
        $x['products']=[['id'=>'be123100-1302-4000-8000-000000000001','status'=>'approved','version'=>1,
            'created_at'=>'2026-12-29T00:00:00Z','updated_at'=>'2026-12-29T00:00:00Z',
            'values'=>['name_fa'=>'تست','slug'=>'fixture','category'=>'category_2','short_description'=>"آزمون\n https://example.test",
                'code'=>'TEST-001','packaging'=>[],'extra'=>[0,1.0,-0.0,2.3]]]];
        $path=tempnam($this->storage,'raw-');self::assertIsString($path);
        try{file_put_contents($path,json_encode($x,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION));return EntryEnvelope::parseFile($path);}
        finally{unlink($path);}
    }
    public function testNormalizedStagePreservesDigestValuesAndRewind():void
    {
        $source=$this->source();$fingerprint=str_repeat('a',64);
        $this->stage->createNormalized($source,['fingerprint'=>$fingerprint],1);
        $path=$this->storage.'/imports/'.$_SESSION['import_stage']['id'].'.json';
        self::assertSame(0600,fileperms($path)&0777);
        self::assertSame('normalized-v1',$_SESSION['import_stage']['format']);
        $restored=$this->stage->read(1);self::assertNotNull($restored);
        self::assertSame($fingerprint,$restored['fingerprint']);
        self::assertSame($source->digest,$restored['source']->digest);
        self::assertSame($source->metadata,$restored['source']->metadata);
        self::assertSame(iterator_to_array($source->products),iterator_to_array($restored['source']->products));
        self::assertSame(iterator_to_array($source->products),iterator_to_array($this->stage->read(1)['source']->products));
        $this->stage->clear();self::assertFileDoesNotExist($path);
        self::assertNull($this->stage->read(1));
    }
    public function testTamperedStageNeverRestores():void
    {
        $source=$this->source();$this->stage->createNormalized($source,['fingerprint'=>str_repeat('b',64)],1);
        $path=$this->storage.'/imports/'.$_SESSION['import_stage']['id'].'.json';
        file_put_contents($path,"\n",FILE_APPEND);
        self::assertNull($this->stage->read(1));self::assertFileDoesNotExist($path);
    }
    public function testActorExpiryAndSourceIdentityBound():void
    {
        $source=$this->source();
        $this->stage->createNormalized($source,['fingerprint'=>str_repeat('a',64)],1);
        self::assertNull($this->stage->read(2));
        $this->stage->createNormalized($source,['fingerprint'=>str_repeat('a',64)],1);
        $_SESSION['import_stage']['expires']=time()-1;
        self::assertNull($this->stage->read(1));
        $this->stage->createNormalized($source,['fingerprint'=>str_repeat('a',64)],1);
        $_SESSION['import_stage']['source_digest']=str_repeat('0',64);
        self::assertNull($this->stage->read(1));
    }
}
