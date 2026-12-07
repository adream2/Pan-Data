<?php
declare(strict_types=1);

return [
    'commands' => [
        \app\command\Init::class,
        \app\command\Sync::class,
        \app\command\FtsRebuild::class,
        \app\command\StatsAggregate::class,
        \app\command\StatsPrune::class,
        \app\command\Backup::class,
        \app\command\Diagnose::class,
        \app\command\AdminResetPassword::class,
        \app\command\SubmitModerate::class,
        \app\command\TransferProcess::class,
        \app\command\AccountResetDaily::class,
        \app\command\PromoSelect::class,
    ],
];
