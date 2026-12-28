<?php
declare(strict_types=1);

namespace Core\Http;

use Core\Application\Context;
use Core\Core\{HttpError, View};
use Throwable;

if (!defined('CORE_BOOT')) { http_response_code(404); exit; }

final class ErrorResponder
{
    public static function show(Throwable $error, ?Context $context, bool $isAdmin): void
    {
        if ($error instanceof HttpError) {
            $status = $error->status;
            $message = t($error->getMessage());
        } else {
            // No SQL, credentials, request payload or exception message in logs/output.
            error_log('NIKCMS internal error: ' . get_class($error) . ' ' . $error->getCode());
            $status = 500;
            $message = t('خطای داخلی رخ داد؛ لاگ PHP را بررسی کنید.');
        }
        http_response_code($status);
        try {
            View::show('error', ['status' => $status, 'message' => $message], 'خطا', $context?->settings, $context?->auth, $isAdmin);
        } catch (Throwable) {
            echo '<!doctype html><meta charset="utf-8"><p dir="rtl">' . e($message) . '</p>';
        }
    }
}
