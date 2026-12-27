<?php
declare(strict_types=1);

namespace Core\Application;

use Core\Core\{Installer, Locale, View};
use Core\Http\Request;

if (!defined('CORE_BOOT')) { http_response_code(404); exit; }

final class SetupController
{
    public function handle(Request $request): void
    {
        Locale::boot($request->route);
        if (!in_array($request->route, ['install', ''], true)) {
            redirect('install');
        }
        if ($request->method === 'POST') {
            csrf_verify();
            Installer::create();
            redirect('login');
        }
        View::show('install', ['requirements' => Installer::requirements()], 'راه اندازی اولیه');
    }
}
