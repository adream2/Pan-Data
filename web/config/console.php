<?php
// +----------------------------------------------------------------------
// | 控台配置
// +----------------------------------------------------------------------
return [
    // 指令定义
    'commands' => [
        'init'            => app\command\Init::class,
        'sync'            => app\command\Sync::class,
        'crawl'           => app\command\Crawl::class,
        'backup:db'       => app\command\Backup::class,
        'reset:password'  => app\command\ResetPassword::class,
        'diagnose'        => app\command\Diagnose::class,
    ],
];
