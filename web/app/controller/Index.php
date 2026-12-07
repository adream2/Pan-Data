<?php
declare(strict_types=1);

namespace app\controller;

use think\Response;

class Index
{
    public function index(): Response
    {
        $html = render_view('home', ['title' => 'PANSOU'], 'layout');
        return Response::create($html, 'html');
    }

    /** /favicon.ico 兜底：返回 SVG 图标（Feed 与老浏览器仍按 .ico 路径请求） */
    public function favicon(): Response
    {
        $svg = @file_get_contents(app_root() . '/public/favicon.svg');
        if ($svg === false) $svg = '<svg xmlns="http://www.w3.org/2000/svg"/>';
        return Response::create($svg, 'html', 200)->contentType('image/svg+xml');
    }

    public function health(): Response
    {
        return json([
            'ok'    => true,
            'php'   => PHP_VERSION,
            'fts5'  => $this->ftsAvailable(),
            'time'  => now_utc(),
        ]);
    }

    private function ftsAvailable(): bool
    {
        try {
            \think\facade\Db::query('SELECT 1 FROM resources_fts LIMIT 1');
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
