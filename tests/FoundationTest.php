<?php
declare(strict_types=1);

use NikCms\Core\{Kernel,Theme};
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use PHPUnit\Framework\TestCase;
use Opis\JsonSchema\Validator;

final class FoundationTest extends TestCase
{
    public function testStylesAreExplicitAndRestricted(): void
    {
        self::assertCount(8,Theme::ALL);
        self::assertSame('mira',Theme::DEFAULT);
        foreach (Theme::ALL as $theme) self::assertTrue(Theme::valid($theme));
        self::assertFalse(Theme::valid('../mira'));
        self::assertFalse(Theme::valid(''));
    }

    public function testLogoutIsPostOnly(): void
    {
        $context=new RequestContext();
        $context->setMethod('GET');
        $this->expectException(MethodNotAllowedException::class);
        (new UrlMatcher(Kernel::routes(),$context))->match('/logout');
    }

    public function testEntryReferenceSchemaMatchesSeed(): void
    {
        $root=dirname(__DIR__);
        $schema=json_decode((string)file_get_contents($root.'/docs/fixture-schema.json'),false,flags:JSON_THROW_ON_ERROR);
        $data=json_decode((string)file_get_contents($root.'/docs/catalog-seed.json'),false,flags:JSON_THROW_ON_ERROR);
        self::assertTrue((new Validator())->validate($data,$schema)->isValid());
        self::assertCount(29,$data->fields);
        self::assertCount(10,get_object_vars($data->lists));
        self::assertCount(0,$data->products);
    }
}
