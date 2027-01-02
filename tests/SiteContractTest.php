<?php
declare(strict_types=1);
use NikCms\Site\TemplateRegistry;
use NikCms\Core\SeoLinks;
use PHPUnit\Framework\TestCase;

final class SiteContractTest extends TestCase
{
    public function testFixedPageAndLanguageSafeSlug():void
    {
        $doc=TemplateRegistry::validate('about',['title'=>'About','slug'=>'درباره-ما','body'=>'<script>stored as text</script>','arbitrary'=>'ignored']);
        self::assertSame('درباره-ما',$doc['slug']);
        self::assertArrayNotHasKey('arbitrary',$doc);
        self::assertFalse(TemplateRegistry::slug('../secret'));
    }
    public function testSharedLinksRequireCodeOwnedTemplate():void
    {
        $this->expectException(DomainException::class);
        TemplateRegistry::validate('layout',['brand'=>'Example','header'=>[['label'=>'Invalid','target'=>'javascript:alert(1)']]]);
    }
    public function testDuplicateTargetRejected():void
    {
        $this->expectException(DomainException::class);
        TemplateRegistry::validate('layout',['brand'=>'Example','header'=>[['label'=>'One','target'=>'about'],['label'=>'Two','target'=>'about']]]);
    }
    public function testStableProductLinkAndGroup():void
    {
        $id='be123100-1302-4000-8000-000000000001';
        $doc=TemplateRegistry::validate('layout',['brand'=>'Example','header'=>[['label'=>'Products','target'=>'','children'=>[['label'=>'Test','target'=>'product:'.$id]]]],'external'=>[['label'=>'Partner','url'=>'https://example.invalid/']]]);
        self::assertSame('product:'.$id,$doc['header'][0]['children'][0]['target']);
        self::assertSame('https://example.invalid/',$doc['external'][0]['url']);
    }
    public function testCatalogIsTypedMenuTargetNotEditableGenericPage():void
    {
        $doc=TemplateRegistry::validate('layout',['brand'=>'Example','header'=>[['label'=>'Products','target'=>'catalog']]]);
        self::assertSame('catalog',$doc['header'][0]['target']);
        self::assertFalse(TemplateRegistry::valid('catalog'));
    }
    public function testHomeFixedFieldsAndSocialUrlContracts():void
    {
        $base=['title'=>'Home','slug'=>'home','body'=>'Intro'];
        $doc=TemplateRegistry::validate('home',$base+['hero_id'=>'123','hero_alt'=>'Image','why_1_title'=>'A','why_1_body'=>'B']);
        self::assertSame('123',$doc['hero_id']);
        self::assertSame('B',$doc['why_1_body']);
        self::assertSame('',TemplateRegistry::validate('home',$base)['hero_id']);
        foreach([['hero_id'=>'bad'],['hero_alt'=>'Orphan alt'],['why_1_title'=>'Orphan title']] as $invalid){
            try{TemplateRegistry::validate('home',$base+$invalid);self::fail('Invalid home accepted');}catch(DomainException){self::assertTrue(true);}
        }
        $layout=TemplateRegistry::validate('layout',['brand'=>'Example','social_instagram'=>'https://www.instagram.com/example/']);
        self::assertSame('https://www.instagram.com/example/',$layout['social_instagram']);
        foreach(['https://instagram.com.example.invalid/','http://instagram.com/example/','https://someone@instagram.com/example/'] as $bad){
            try{TemplateRegistry::validate('layout',['brand'=>'Example','social_instagram'=>$bad]);self::fail('Invalid social URL accepted');}catch(DomainException){self::assertTrue(true);}
        }
    }
    public function testCollectionTargetRequiresExplicitDefinedMappingAndFiveLeaves():void
    {
        $choices=['interior'=>['label'=>'Interior fixture','filters'=>['location'=>'location_1']]];
        $doc=TemplateRegistry::validate('layout',['brand'=>'Example','collections'=>$choices,'header'=>[['label'=>'Products','target'=>'collection:interior']]]);
        self::assertSame($choices,$doc['collections']);
        self::assertSame('collection:interior',$doc['header'][0]['target']);
        foreach([['header'=>[['label'=>'No mapped collection','target'=>'collection:interior']]],['collections'=>['interior'=>['label'=>'Missing filter']]],['collections'=>['unknown'=>['label'=>'Unknown','filters'=>['category'=>'a']]]]] as $bad){
            try{TemplateRegistry::validate('layout',['brand'=>'Example']+$bad);self::fail('Invalid collection accepted');}catch(DomainException){self::assertTrue(true);}
        }
        $leaves=[];for($i=0;$i<5;$i++)$leaves[]=['label'=>'Item '.$i,'target'=>'product:be123100-1302-4000-8000-00000000000'.$i];
        $tree=static fn(array $leaf):array=>['brand'=>'Example','header'=>[['label'=>'Root','children'=>[['label'=>'Group','children'=>$leaf]]]]];
        self::assertCount(5,TemplateRegistry::validate('layout',$tree($leaves))['header'][0]['children'][0]['children']);
        $leaves[]=['label'=>'Sixth','target'=>'about'];
        $this->expectException(DomainException::class);
        TemplateRegistry::validate('layout',$tree($leaves));
    }
    public function testExternalUnsafeUrlRejected():void
    {
        $this->expectException(DomainException::class);
        TemplateRegistry::validate('layout',['brand'=>'Example','external'=>[['label'=>'Bad','url'=>'javascript:alert(1)']]]);
    }
    public function testCanonicalOriginIsExplicitAndSafe():void
    {
        self::assertSame('',SeoLinks::normalizeOrigin(''));
        self::assertSame('https://fixture.example',SeoLinks::normalizeOrigin(' HTTPS://Fixture.Example:443/ '));
        foreach(['http://fixture.example','https://user@fixture.example','https://fixture.example/path','https://fixture.example?x=1','https://fixture.example/#part','https://127.0.0.1','https://fixture.example:8080','//fixture.example','https://bad_host.example'] as $bad){
            try{SeoLinks::normalizeOrigin($bad);self::fail('Unsafe origin accepted: '.$bad);}
            catch(DomainException){self::assertTrue(true);}
        }
    }
    public function testMenuPositionsNormalizeAllSiblingLists():void
    {
        $doc=TemplateRegistry::validate('layout',['brand'=>'Example','header'=>[
            ['position'=>'2','label'=>'About','target'=>'about'],
            ['position'=>'0','label'=>'Group','target'=>'','children'=>[
                ['position'=>'5','label'=>'Second','target'=>'privacy'],
                ['position'=>'1','label'=>'First','target'=>'contact']
            ]]
        ],'footer'=>[['position'=>'1','label'=>'About','target'=>'about'],['position'=>'0','label'=>'Home','target'=>'home']],
        'external'=>[['position'=>'1','label'=>'B','url'=>'https://b.example'],['position'=>'0','label'=>'A','url'=>'https://a.example']]]);
        self::assertSame(['Group','About'],array_column($doc['header'],'label'));
        self::assertSame(['First','Second'],array_column($doc['header'][0]['children'],'label'));
        self::assertSame(['Home','About'],array_column($doc['footer'],'label'));
        self::assertSame(['A','B'],array_column($doc['external'],'label'));
        self::assertSame($doc,TemplateRegistry::validate('layout',$doc));
    }
    public function testDuplicateMixedAndInvalidMenuPositionsReject():void
    {
        $a=['label'=>'About','target'=>'about','position'=>'0'];$b=['label'=>'Home','target'=>'home'];
        foreach([[$a,$b+['position'=>'0']],[$a,$b],[$a,$b+['position'=>'4']],[$a,$b+['position'=>'bad']]] as $bad){
            try{TemplateRegistry::validate('layout',['brand'=>'Example','header'=>$bad]);self::fail('Invalid order accepted');}
            catch(DomainException){self::assertTrue(true);}
        }
    }
    public function testThreeLevelMenuNormalizesOrderAndKeepsGroupTargets():void
    {
        $doc=TemplateRegistry::validate('layout',['brand'=>'Example','header'=>[
            ['label'=>'Root','target'=>'','children'=>[
                ['label'=>'Group','target'=>'','children'=>[
                    ['position'=>'3','label'=>'About','target'=>'about'],
                    ['position'=>'0','label'=>'Home','target'=>'home']
                ]]
            ]]
        ]]);
        self::assertSame(['Home','About'],array_column($doc['header'][0]['children'][0]['children'],'label'));
        self::assertSame(['home','about'],iterator_to_array(TemplateRegistry::menuTargets($doc['header']),false));
        self::assertSame($doc,TemplateRegistry::validate('layout',$doc));
    }
    public function testFourthLevelAndDuplicateTargetsAcrossTreeReject():void
    {
        $four=['label'=>'Root','target'=>'','children'=>[['label'=>'Group','target'=>'','children'=>[['label'=>'Leaf','target'=>'','children'=>[['label'=>'Too deep','target'=>'home']]]]]]];
        $duplicate=['label'=>'Root','target'=>'home','children'=>[['label'=>'Group','target'=>'','children'=>[['label'=>'Duplicate','target'=>'home']]]]];
        foreach([$four,$duplicate] as $tree){
            try{TemplateRegistry::validate('layout',['brand'=>'Example','header'=>[$tree]]);self::fail('Invalid tree accepted');}
            catch(DomainException){self::assertTrue(true);}
        }
    }
}
