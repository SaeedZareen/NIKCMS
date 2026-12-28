<?php
declare(strict_types=1);
namespace Core\Modules\Admin;
use Core\Application\Context;
use Core\Core\{View, HttpError};
use Core\Modules\Module;
if (!defined('CORE_BOOT')) { http_response_code(404); exit; }

abstract class Controller implements Module {
    public function __construct(protected readonly Context $context) {}
    protected function view(string $template, array $data = [], string $title = ''): void {
        View::show($template, $data, $title, $this->context->settings, $this->context->auth, true);
    }
    protected function actor(): string {
        $user=$this->context->auth->user();
        if (!$user) throw new HttpError(401,'ابتدا وارد شوید.');
        return $user['id'];
    }
}
