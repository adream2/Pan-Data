<?php
declare(strict_types=1);

namespace app\controller;

use app\service\SeoService;
use think\Response;

/** 前台控制器公共渲染入口 */
abstract class Base
{
    protected function render(string $tpl, string $page, array $ctx = [], array $extra = []): Response
    {
        $meta = SeoService::meta($page, $ctx);
        $data = array_merge($meta, $extra, [
            'title' => $meta['title'],
            'description' => $meta['description'],
            'keywords' => $meta['keywords'],
            'canonical' => $meta['canonical'],
            'jsonLd' => SeoService::jsonLd($page, $ctx),
            'q' => (string) ($ctx['q'] ?? ''),
            'breadcrumb' => $ctx['breadcrumb'] ?? [],
        ]);
        return Response::create(render_view($tpl, $data, 'layout'), 'html');
    }
}
