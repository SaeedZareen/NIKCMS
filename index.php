<?php
declare(strict_types=1);

define('CORE_BOOT', true);
define('CORE_ROOT', __DIR__);
define('CORE_VERSION', trim((string) file_get_contents(CORE_ROOT . '/VERSION')));

require CORE_ROOT . '/app/bootstrap.php';
Core\Kernel::run();
