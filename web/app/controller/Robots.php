<?php
declare(strict_types=1);

namespace app\controller;

use app\service\SeoService;
use think\Response;

class Robots
{
    public function index(): Response
    {
        $custom = trim((string) setting('seo.robots_txt', ''));
        if ($custom !== '') {
            return response($custom . "\n")->contentType('text/plain; charset=utf-8');
        }
        $base = SeoService::url('');
        $lines = [
            'User-agent: *',
            'Allow: /',
            'Disallow: /install',
            'Disallow: /admin',
            'Disallow: /api/',
            'Disallow: /s/*/feedback',
            '',
        ];
        if ((string) setting('geo.geo_ai_robots_on', '1') === '1') {
            foreach (['GPTBot', 'ClaudeBot', 'PerplexityBot', 'Bytespider', 'CCBot'] as $bot) {
                $lines[] = 'User-agent: ' . $bot;
                $lines[] = 'Allow: /';
                $lines[] = '';
            }
        }
        if ((string) setting('seo.sitemap_enable', '1') === '1') {
            $lines[] = 'Sitemap: ' . $base . 'sitemap.xml';
        }
        return response(implode("\n", $lines) . "\n")->contentType('text/plain; charset=utf-8');
    }
}
