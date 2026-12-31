<?php
declare(strict_types=1);

use NikCms\Catalog\EntryEnvelope;
use PHPUnit\Framework\TestCase;

final class EntryStreamTest extends TestCase
{
    private function fixture():array
    {
        $x=json_decode((string)file_get_contents(dirname(__DIR__).'/docs/catalog-seed.json'),true,flags:JSON_THROW_ON_ERROR);
        $x['products']=[[
            'id'=>'be123100-1302-4000-8000-000000000001','status'=>'approved','version'=>1,
            'created_at'=>'2026-12-29T00:00:00Z','updated_at'=>'2026-12-29T00:00:00Z',
            'values'=>['name_fa'=>'محصول تست','slug'=>'fixture','category'=>'category_2','short_description'=>"آزمون \n \"quote\" 😀",
                'code'=>'TEST-001','packaging'=>[['id'=>'be123100-1302-4000-8000-000000000101','container_id'=>'container_can','quantity'=>1.25,'unit'=>'l']],
                'test_numbers'=>[0,-1,1.0,-0.0,9.87654321012345,PHP_INT_MAX,1e-50],
                'test_objects'=>[new stdClass(),(object)['0'=>'zero','1'=>'one']]]]];
        return $x;
    }

    private function stream(string $json):EntryEnvelope
    {
        $path=tempnam(sys_get_temp_dir(),'entry-stream-test-');
        self::assertIsString($path);
        try{self::assertSame(strlen($json),file_put_contents($path,$json));return EntryEnvelope::parseFile($path);}
        finally{unlink($path);}
    }

    public function testMatchesExistingParserAndCanRewindAfterFileRemoval():void
    {
        $x=$this->fixture();
        $draft=$x['products'][0];$draft['id']='be123100-1302-4000-8000-000000000002';$draft['status']='draft';$x['products'][]=$draft;
        // Products before metadata, with pretty whitespace, escaped Unicode and numeric types.
        $x=['products'=>$x['products']]+$x;
        $json=json_encode($x,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_PRESERVE_ZERO_FRACTION);
        $old=EntryEnvelope::parse($json);$stream=$this->stream($json);
        self::assertSame($old->digest,$stream->digest);
        self::assertSame($old->metadata,$stream->metadata);
        self::assertSame($old->revision,$stream->revision);
        self::assertSame($old->configRevision,$stream->configRevision);
        self::assertSame($old->unapproved,$stream->unapproved);
        self::assertSame($old->products,iterator_to_array($stream->products));
        self::assertSame($old->products,iterator_to_array($stream->products));
    }

    public function testEmptyArrayAcceptedAndObjectRejected():void
    {
        $x=$this->fixture();$x['products']=[];
        $valid=$this->stream(json_encode($x,JSON_THROW_ON_ERROR));
        self::assertCount(0,$valid->products);
        $x['products']=new stdClass();
        $this->expectException(DomainException::class);
        $this->stream(json_encode($x,JSON_THROW_ON_ERROR));
    }
    public function testMalformedLateAndDuplicateKeysRejected():void
    {
        $json=json_encode($this->fixture(),JSON_THROW_ON_ERROR);
        foreach([$json.'{}',substr($json,0,-1),substr($json,0,-1).',}',substr($json,0,-1).',"products":[]}',str_replace('"version":1','"version":1,"version":2',$json)] as $bad){
            try{$this->stream($bad);self::fail('Accepted malformed or duplicate-key source');}
            catch(DomainException){self::assertTrue(true);}
        }
    }
    public function testLateInvalidOrDuplicateRecordsAreRejected():void
    {
        $x=$this->fixture();
        $duplicate=$x['products'][0];$duplicate['id']='be123100-1302-4000-8000-000000000002';
        $bad=$duplicate;$bad['values']['code']='OTHER';$bad['values']['packaging'][0]['quantity']=0;
        foreach([$x['products'][0],$duplicate,$bad] as $last){
            $candidate=$x;$candidate['products'][]=$last;
            try{$this->stream(json_encode($candidate,JSON_THROW_ON_ERROR));self::fail('Accepted late invalid record');}
            catch(DomainException){self::assertTrue(true);}
        }
    }
    public function testRecordOverBoundRejected():void
    {
        $x=$this->fixture();$x['products'][0]['values']['short_description']=str_repeat('x',5*1024*1024);
        $this->expectException(DomainException::class);
        $this->stream(json_encode($x,JSON_THROW_ON_ERROR));
    }
}
