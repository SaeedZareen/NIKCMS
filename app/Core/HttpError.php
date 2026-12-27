<?php
namespace Core\Core;
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
class HttpError extends \RuntimeException {
    public function __construct(public readonly int $status,string $message){parent::__construct($message);}
}
