<?php
declare(strict_types=1);
define('CORE_BOOT',true);
define('CORE_ROOT',__DIR__);
define('CORE_VERSION','0.3.1');
require CORE_ROOT.'/app/bootstrap.php';
Core\Kernel::run();
