<?php
declare(strict_types=1);

return [
    \app\middleware\CheckInstalled::class,
    \app\middleware\DbPragma::class,
    \app\middleware\LazyMaintenance::class,
];
