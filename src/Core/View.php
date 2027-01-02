<?php
declare(strict_types=1);
namespace NikCms\Core;

use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;
use Symfony\Component\Security\Csrf\CsrfTokenManager;

final class View
{
    private Environment $twig;

    public function __construct(string $root, CsrfTokenManager $csrf, private string $base)
    {
        $this->twig = new Environment(new FilesystemLoader($root.'/templates'), [
            'autoescape'=>'html', 'strict_variables'=>true, 'cache'=>false,
        ]);
        $path=$root.'/public/assets/build.json';
        $manifest=is_file($path) ? json_decode((string)file_get_contents($path), true) : [];
        $hash=is_array($manifest) && is_string($manifest['hash'] ?? null) ? $manifest['hash'] : 'dev';
        $this->twig->addGlobal('asset_hash', $hash);
        $this->twig->addGlobal('version', trim((string)file_get_contents($root.'/VERSION')));
        $this->twig->addGlobal('themes', Theme::ALL);
        $this->twig->addFunction(new TwigFunction('csrf', fn(string $id): string => $csrf->getToken($id)->getValue()));
        $this->twig->addFunction(new TwigFunction('url', fn(string $route, array $params = []): string => $this->url($route,$params)));
        $this->twig->addFunction(new TwigFunction('asset', fn(string $file): string => $this->base.'/assets/'.$file.'?v='.$hash));
        $this->twig->addFunction(new TwigFunction('icon', static function(string $name) use($root): string {
            // Only source-authored, whitelisted names; SVGs built from Lucide package.
            if (!in_array($name,['layout-dashboard','palette','log-out','menu','shield-check','box','check-circle','settings','globe','file-text','arrow-up-right','search','phone'],true)) throw new \InvalidArgumentException('Invalid icon');
            $svg = file_get_contents($root.'/public/assets/vendor/icons/'.$name.'.svg');
            if ($svg === false) throw new \RuntimeException('Missing build assets');
            return str_replace('<svg ', '<svg aria-hidden="true" focusable="false" ', $svg);
        }, ['is_safe'=>['html']]));
    }

    /** @param array<string,string> $params */
    public function url(string $route, array $params=[]): string
    {
        return $this->base.'/index.php?'.http_build_query(['r'=>$route]+$params, '', '&', PHP_QUERY_RFC3986);
    }

    /** @param array<string,mixed> $context */
    public function render(string $template, array $context = [], int $status=200): Response
    {
        return new Response($this->twig->render($template, $context + [
            'theme'=>Theme::DEFAULT, 'title'=>'NIKCMS', 'user'=>null, 'route'=>'', 'message'=>'', 'site'=>'NIKCMS',
        ]), $status, ['Content-Type'=>'text/html; charset=UTF-8']);
    }
}
