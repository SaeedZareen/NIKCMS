<?php
declare(strict_types=1);
use NikCms\Site\TemplateRegistry;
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
}
