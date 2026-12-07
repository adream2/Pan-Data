<?php
declare(strict_types=1);

return [
    'default' => 'sqlite',
    'connections' => [
        'sqlite' => [
            'type'     => 'sqlite',
            'database' => storage_path(env('DB_FILE', 'app.sqlite')),
            'prefix'   => '',
            'debug'    => env('APP_DEBUG', false),
            'deploy'   => 0,
            'rw_separate' => false,
            'params'   => [
                PDO::ATTR_TIMEOUT => 15,
            ],
        ],
    ],
];
