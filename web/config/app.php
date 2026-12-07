<?php
declare(strict_types=1);

return [
    'app_host'    => env('APP_HOST', '127.0.0.1'),
    'default_timezone' => 'Asia/Shanghai',
    'lang'        => 'zh-cn',
    'app_debug'   => env('APP_DEBUG', false),
    'app_trace'   => env('APP_TRACE', false),
    'app_namespace' => 'app',
    'view_path'   => root_path() . 'view' . DIRECTORY_SEPARATOR,
];
