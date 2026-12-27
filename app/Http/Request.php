<?php
declare(strict_types=1);

namespace Core\Http;

use Core\Core\HttpError;

if (!defined('CORE_BOOT')) { http_response_code(404); exit; }

final readonly class Request
{
    public function __construct(public string $method, public string $route) {}

    public static function capture(): self
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if (!in_array($method, ['GET', 'POST'], true)) {
            header('Allow: GET, POST');
            throw new HttpError(405, 'روش درخواست مجاز نیست.');
        }

        return new self($method, self::route());
    }

    public static function route(): string
    {
        if (isset($_GET['r'])) {
            return self::normalizeRoute(Input::query('r'));
        }
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
        if (!is_string($path)) {
            throw new HttpError(404, 'مسیر معتبر نیست.');
        }
        $base = base_path();
        if ($base !== '' && str_starts_with($path, $base . '/')) {
            $path = substr($path, strlen($base));
        }
        $route = trim($path, '/');
        return self::normalizeRoute($route === 'index.php' ? '' : $route);
    }

    public static function normalizeRoute(string $route): string
    {
        $route = trim($route, '/');
        if (strlen($route) > 200 || ($route !== '' && !preg_match('~^[a-z0-9-]+(?:/[a-z0-9-]+)*$~D', $route))) {
            throw new HttpError(404, 'مسیر معتبر نیست.');
        }
        return $route;
    }
}
