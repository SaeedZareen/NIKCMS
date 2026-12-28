<?php
declare(strict_types=1);

namespace Core\Application;

use Core\Core\{HttpError, Migrations, View};
use Core\Http\Request;

if (!defined('CORE_BOOT')) { http_response_code(404); exit; }

final readonly class UpgradeController
{
    public function __construct(private Context $context) {}

    public function handle(Request $request, string $migration): void
    {
        if (!in_array($migration, ['001', '002', '003', '004'], true)) {
            throw new HttpError(503, 'نسخه ساختار دیتابیس با هسته هماهنگ نیست. راهنمای ارتقا را بررسی کنید.');
        }
        $ctx = $this->context;
        if ($request->route === 'login') {
            if ($request->method === 'POST') {
                csrf_verify();
                try {
                    $ctx->auth->attempt(param('username'), param('password'));
                    redirect('upgrade');
                } catch (HttpError $e) {
                    http_response_code($e->status);
                    View::show('login', ['loginError' => $e->getMessage()], 'ورود مالک', $ctx->settings, $ctx->auth);
                    return;
                }
            }
            if ($ctx->auth->user()) redirect('upgrade');
            View::show('login', [], 'ورود مالک', $ctx->settings, $ctx->auth);
            return;
        }
        if ($request->route === 'logout' && $request->method === 'POST') {
            csrf_verify();
            $ctx->auth->logout();
            redirect('login');
        }
        if ($request->route === 'upgrade' && $request->method === 'POST') {
            csrf_verify();
            $owner = $ctx->auth->user();
            if (!$owner || $owner['role_key'] !== 'owner') {
                throw new HttpError(403, 'فقط مالک می تواند ارتقا را اجرا کند.');
            }
            if (param('backup') !== '1') throw new HttpError(422, 'ابتدا بکاپ را تایید کنید.');
            Migrations::upgrade($ctx->db, $ctx->databaseName);
            $ctx->audit->event($owner['id'], 'core.upgrade', null, ['from' => $migration, 'to' => Migrations::LATEST]);
            flash('ارتقای ساختار دیتابیس با موفقیت انجام شد.');
            redirect('admin');
        }
        if ($request->route === 'upgrade' || str_starts_with($request->route, 'admin')) {
            if ($request->method !== 'GET') throw new HttpError(503, 'ابتدا ارتقا را تکمیل کنید.');
            if (!$ctx->auth->user()) redirect('login');
            View::show('upgrade', ['currentVersion' => $migration, 'targetVersion' => Migrations::LATEST], 'ارتقای سامانه', $ctx->settings, $ctx->auth);
            return;
        }
        throw new HttpError(503, 'سامانه در حال ارتقا است.');
    }
}
