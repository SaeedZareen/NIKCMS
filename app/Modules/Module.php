<?php
declare(strict_types=1);
namespace Core\Modules;
use Core\Core\Router;
if (!defined('CORE_BOOT')) { http_response_code(404); exit; }
interface Module { public function register(Router $router): void; }
