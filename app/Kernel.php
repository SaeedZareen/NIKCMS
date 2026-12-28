<?php
declare(strict_types=1);

namespace Core;

use Core\Application\{Context, SetupController, UpgradeController};
use Core\Core\{Config, HttpError, Migrations, Registry, Router};
use Core\Http\{ErrorResponder, Request, Runtime};

if (!defined('CORE_BOOT')) { http_response_code(404); exit; }

final class Kernel
{
    public static function run(): void
    {
        Runtime::prepareResponse();
        $context = null;
        $admin = false;
        try {
            Runtime::startSession();
            $request = Request::capture();
            if (!Config::installed()) {
                (new SetupController())->handle($request);
                return;
            }
            if ($request->route === 'install') throw new HttpError(404, 'نصب قبلا انجام شده است.');

            $context = Context::connect($request);
            $migration = Migrations::installedVersion($context->db);
            if ($migration !== Migrations::LATEST) {
                (new UpgradeController($context))->handle($request, $migration);
                return;
            }
            if ($request->route === 'upgrade') {
                if ($request->method !== 'GET') throw new HttpError(409, 'ارتقا قبلا انجام شده است.');
                redirect('admin');
            }

            $admin = str_starts_with($request->route, 'admin') && $context->auth->user() !== null;
            $router = new Router();
            Registry::register($router, $context);
            $router->run($request->method, $request->route, $context->auth);
        } catch (\Throwable $error) {
            ErrorResponder::show($error, $context, $admin);
        }
    }
}
