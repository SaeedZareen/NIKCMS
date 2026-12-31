<?php
declare(strict_types=1);
use NikCms\Catalog\ChunkedEntryUpload;
use NikCms\Catalog\EntryEnvelope;
use PHPUnit\Framework\TestCase;

final class ChunkedEntryUploadTest extends TestCase
{
    private string $storage;
    private ChunkedEntryUpload $upload;
    protected function setUp():void
    {
        $_SESSION=[];
        $this->storage=sys_get_temp_dir().'/nikcms-upload-test-'.bin2hex(random_bytes(8));
        mkdir($this->storage,0700);
        $this->upload=new ChunkedEntryUpload($this->storage);
    }
    protected function tearDown():void
    {
        $this->upload->clear();
        foreach(glob($this->storage.'/entry-chunks/*.part')?:[] as $path)unlink($path);
        if(is_dir($this->storage.'/entry-chunks'))rmdir($this->storage.'/entry-chunks');
        rmdir($this->storage);$_SESSION=[];
    }
    private function rejects(callable $action):void
    {
        try{$action();self::fail('Expected rejected upload operation.');}catch(DomainException){self::assertTrue(true);}
    }
    public function testResumeAndCompleteExactBytes():void
    {
        $one=str_repeat('x',ChunkedEntryUpload::CHUNK_BYTES);$two='next';$raw=$one.$two;$hash=hash('sha256',$raw);
        $start=$this->upload->begin(1,strlen($raw),$hash);
        self::assertSame(0,$start['offset']);
        $this->rejects(fn()=>$this->upload->append(2,$start['id'],0,hash('sha256',$one),$one));
        $this->rejects(fn()=>$this->upload->append(1,$start['id'],0,str_repeat('0',64),$one));
        $this->rejects(fn()=>$this->upload->append(1,$start['id'],ChunkedEntryUpload::CHUNK_BYTES,hash('sha256',$two),$two));
        $this->rejects(fn()=>$this->upload->completeFile(1,$start['id']));
        self::assertSame($start,$this->upload->begin(1,strlen($raw),$hash));
        $first=$this->upload->append(1,$start['id'],0,hash('sha256',$one),$one);
        self::assertSame(strlen($one),$first['offset']);
        self::assertSame($first,$this->upload->begin(1,strlen($raw),$hash));
        $this->rejects(fn()=>$this->upload->append(1,$start['id'],0,hash('sha256',$one),$one));
        $this->upload->append(1,$start['id'],strlen($one),hash('sha256',$two),$two);
        $verified=$this->upload->completeFile(1,$start['id']);
        self::assertSame($hash,$verified['digest']);self::assertSame(strlen($raw),$verified['size']);
        self::assertSame($raw,file_get_contents($verified['path']));
        $this->upload->clear();$this->rejects(fn()=>$this->upload->completeFile(1,$start['id']));
    }
    public function testExpiredAndTamperedUploadsReject():void
    {
        $raw='test';$hash=hash('sha256',$raw);
        $start=$this->upload->begin(1,strlen($raw),$hash);
        $_SESSION['entry_upload']['expires']=time()-1;
        $this->rejects(fn()=>$this->upload->append(1,$start['id'],0,$hash,$raw));
        $fresh=$this->upload->begin(1,strlen($raw),$hash);self::assertNotSame($start['id'],$fresh['id']);
        $this->upload->append(1,$fresh['id'],0,$hash,$raw);
        file_put_contents($this->storage.'/entry-chunks/'.$fresh['id'].'.part','evil');
        $this->rejects(fn()=>$this->upload->completeFile(1,$fresh['id']));
        self::assertArrayNotHasKey('entry_upload',$_SESSION);
        $this->rejects(fn()=>$this->upload->begin(1,ChunkedEntryUpload::MAX_BYTES+1,$hash));
    }
}
