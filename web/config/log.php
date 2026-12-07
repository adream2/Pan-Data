<?php
declare(strict_types=1);

return [
    'default' => 'file',
    'level'   => ['error', 'warning', 'info'],
    'channels'  => [
        'file' => [
            'type'   => 'file',
            'path'   => storage_path('logs'),
            'prefix' => 'web3_',
            'apart_level' => ['error', 'warning'],
        ],
    ],
];
