<?php
declare(strict_types=1);

namespace think;

require dirname(__DIR__) . '/vendor/autoload.php';

$http = (new App())->http;
$response = $http->run();
$response->send();
$http->end($response);
