<?php
declare(strict_types=1);

return [
    'default' => 'file',
    'stores'  => [
        'file' => [
            'type'   => 'file',
            'path'   => storage_path('cache'),
            'prefix' => 'pansou_',
            'expire' => 3600,
        ],
    ],
];
