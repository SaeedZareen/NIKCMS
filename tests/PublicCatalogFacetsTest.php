<?php
declare(strict_types=1);

use NikCms\Catalog\PublicCatalogFacets;
use PHPUnit\Framework\TestCase;

final class PublicCatalogFacetsTest extends TestCase
{
    public function testSelectOnlyKnownMatchingSourceOptions():void
    {
        $choices=['category'=>['options'=>['category_1'=>'Category'],'limited'=>false],
            'location'=>['options'=>['location_1'=>'Inside'],'limited'=>false]];
        $result=PublicCatalogFacets::predicate(['category'=>'category_1','location'=>'location_1'],$choices);
        self::assertSame(['category_1','category_1','Category','location_1','location_1','Inside'],$result['params']);
        self::assertStringContainsString('JSON_CONTAINS',$result['sql']);
        self::assertStringNotContainsString('category_1',$result['sql']);
        self::assertSame(['sql'=>'','params'=>[]],PublicCatalogFacets::predicate(['category'=>''],$choices));
        foreach([['category'=>'missing'],['category'=>"category_1'"],['quality'=>'category_1']] as $invalid){
            try{PublicCatalogFacets::predicate($invalid,$choices);self::fail('Unverified filter accepted');}
            catch(DomainException){self::assertTrue(true);}
        }
    }
}
