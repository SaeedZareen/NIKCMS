<?php
declare(strict_types=1);

namespace Core\Http;

use Closure;
use Core\Core\Registry;

if (!defined('CORE_BOOT')) { http_response_code(404); exit; }

final readonly class Route
{
    public Closure $handler;

    public function __construct(public string $method, public string $path, callable $handler, public ?string $permission)
    {
        if (!in_array($method, ['GET', 'POST'], true) || Request::normalizeRoute($path) !== $path) {
            throw new \LogicException('Invalid route: ' . $method . ' ' . $path);
        }
        if ($permission !== null && !array_key_exists($permission, Registry::PERMISSIONS)) {
            throw new \LogicException('Unknown route permission: ' . $permission);
        }
        $this->handler = Closure::fromCallable($handler);
    }
}
