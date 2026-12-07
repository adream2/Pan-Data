<?php
declare(strict_types=1);

namespace app\controller;

use app\service\GeoService;
use think\Response;

class Geo
{
    public function llms(): Response
    {
        $body = (string) setting('geo.llms_enable', '1') === '1'
            ? GeoService::llms()
            : "# Disallowed\n\nllms.txt is disabled on this site.\n";
        return response($body)->contentType('text/plain; charset=utf-8');
    }
}
