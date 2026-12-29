<?php
declare(strict_types=1);
use NikCms\Catalog\EntryEnvelope;
use PHPUnit\Framework\TestCase;

final class CatalogContractTest extends TestCase
{
    /** @return array<string,mixed> */
    private function fixture(): array
    {
        $x=json_decode((string)file_get_contents(dirname(__DIR__).'/docs/catalog-seed.json'),true,flags:JSON_THROW_ON_ERROR);
        $x['products']=[[
            'id'=>'be123100-1302-4000-8000-000000000001','status'=>'approved','version'=>1,
            'created_at'=>'2026-12-29T00:00:00Z','updated_at'=>'2026-12-29T00:00:00Z',
            'values'=>['name_fa'=>'محصول تست','slug'=>'fixture','category'=>'category_2','short_description'=>'آزمون',
              'code'=>'TEST-001','packaging'=>[['id'=>'be123100-1302-4000-8000-000000000101','container_id'=>'container_can','quantity'=>1,'unit'=>'l']]]
        ]];
        return $x;
    }
    public function testApprovedProductPreservesTechnicalValues(): void
    {
        $x=$this->fixture();$parsed=EntryEnvelope::parse(json_encode($x,JSON_THROW_ON_ERROR));
        self::assertCount(1,$parsed->products);
        self::assertSame($x['products'][0]['values'],$parsed->products[0]['values']);
    }
    public function testEquivalentContainerQuantityRejected(): void
    {
        $x=$this->fixture();
        $x['products'][0]['values']['packaging'][]=['id'=>'be123100-1302-4000-8000-000000000102','container_id'=>'container_can','quantity'=>1000,'unit'=>'ml'];
        $this->expectException(DomainException::class);
        EntryEnvelope::parse(json_encode($x,JSON_THROW_ON_ERROR));
    }
    public function testDraftExcluded(): void
    {
        $x=$this->fixture();$x['products'][0]['status']='draft';
        $parsed=EntryEnvelope::parse(json_encode($x,JSON_THROW_ON_ERROR));
        self::assertCount(0,$parsed->products);self::assertSame(1,$parsed->unapproved);
    }
}
