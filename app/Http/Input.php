<?php
declare(strict_types=1);

namespace Core\Http;

use Core\Core\HttpError;

if (!defined('CORE_BOOT')) { http_response_code(404); exit; }

/** Input boundaries reject arrays and malformed revision tokens. */
final class Input
{
    public static function text(array $source, string $key, string $default = ''): string
    {
        $value = $source[$key] ?? $default;
        if (!is_string($value)) {
            throw new HttpError(400, 'ورودی نامعتبر است.');
        }
        return $value;
    }

    public static function post(string $key, string $default = ''): string
    {
        return self::text($_POST, $key, $default);
    }

    public static function query(string $key, string $default = ''): string
    {
        return self::text($_GET, $key, $default);
    }

    public static function revisionValue(string $value): int
    {
        if (!preg_match('/^(0|[1-9][0-9]{0,8})$/D', $value)) {
            throw new HttpError(422, 'نسخه نامعتبر است.');
        }
        return (int) $value;
    }

    public static function revision(string $key = 'revision', string $default = ''): int
    {
        return self::revisionValue(self::post($key, $default));
    }

    public static function boolean(string $value): bool
    {
        return match ($value) {
            '0' => false,
            '1' => true,
            default => throw new HttpError(422, 'وضعیت نمایش نامعتبر است.'),
        };
    }
}
