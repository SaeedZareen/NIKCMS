<?php
declare(strict_types=1);

namespace Core\Http;

use Core\Core\HttpError;

if (!defined('CORE_BOOT')) { http_response_code(404); exit; }

final class Runtime
{
    public static function prepareResponse(): void
    {
        date_default_timezone_set('UTC');
        ini_set('display_errors', '0');
        foreach ([
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Content-Security-Policy' => "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; font-src 'self'; img-src 'self' data:; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'",
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
            'Cache-Control' => 'no-store',
        ] as $key => $value) {
            header($key . ': ' . $value);
        }
    }

    public static function startSession(): void
    {
        if (!is_https() && !is_local()) {
            throw new HttpError(403, 'برای استفاده امن، HTTPS را فعال کنید.');
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name('CORECMS_' . substr(hash('sha256', CORE_ROOT), 0, 12));
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => (base_path() ?: '') . '/',
            'secure' => is_https(),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        if (!session_start()) {
            throw new HttpError(503, 'امکان ایجاد نشست نیست.');
        }
    }
}
