<?php
declare(strict_types=1);

namespace Core\Core;

use Core\Http\{Request, Route};

if (!defined('CORE_BOOT')) { http_response_code(404); exit; }

final class Router
{
    /** @var array<string,Route> */
    private array $routes = [];

    public function add(string $method, string $route, callable $handler, ?string $permission = null): void
    {
        $method = strtoupper($method);
        $key = $method . ' ' . $route;
        if (isset($this->routes[$key])) throw new \LogicException('Conflicting route ' . $key);
        $this->routes[$key] = new Route($method, $route, $handler, $permission);
    }

    /** Route and permission manifest for audit and automated contract checks. */
    public function manifest(): array
    {
        return array_map(static fn(Route $route) => $route->permission, $this->routes);
    }

    public function run(string $method, string $route, ?Auth $auth): void
    {
        $key = $method . ' ' . $route;
        if (!isset($this->routes[$key])) {
            if ($method === 'GET' && preg_match('~^page/([a-z0-9-]+)$~D', $route, $matches) && isset($this->routes['GET page'])) {
                $key = 'GET page';
                $_GET['slug'] = $matches[1];
            } else {
                $allowed = [];
                foreach (['GET', 'POST'] as $candidate) {
                    if (isset($this->routes[$candidate . ' ' . $route])) $allowed[] = $candidate;
                }
                if ($allowed) {
                    header('Allow: ' . implode(', ', $allowed));
                    throw new HttpError(405, 'روش درخواست مجاز نیست.');
                }
                throw new HttpError(404, 'صفحه پیدا نشد.');
            }
        }
        $definition = $this->routes[$key];
        if ($definition->permission !== null) {
            if (!$auth || !$auth->user()) redirect('login');
            if (!$auth->can($definition->permission)) throw new HttpError(403, 'دسترسی لازم را ندارید.');
        }
        // Every mutation crosses this gate, including login.
        if ($method === 'POST') csrf_verify();
        ($definition->handler)();
    }

    public static function requested(): string
    {
        return Request::route();
    }
}
