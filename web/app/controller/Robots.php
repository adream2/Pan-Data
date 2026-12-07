<?php
declare(strict_types=1);

namespace app\controller;

use app\BaseController;

/** 动态 robots.txt：AI 爬虫策略走设置（geo_ai_robots_on） */
class Robots extends BaseController
{
    public function index(): \think\Response
    {
        $base = seo_base();
        $lines = [];
        $lines[] = 'User-agent: *';
        $lines[] = 'Disallow: /admin';
        $lines[] = 'Disallow: /storage/';
        $lines[] = '';

        if (cfg_get_bool('geo_ai_robots_on')) {
            foreach (['GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'PerplexityBot', 'Perplexity-User',
                'ClaudeBot', 'Claude-User', 'anthropic-ai', 'Google-Extended', 'Applebot-Extended',
                'Bytespider', 'Amazonbot', 'CCBot'] as $bot) {
                $lines[] = 'User-agent: ' . $bot;
                $lines[] = 'Allow: /';
                $lines[] = 'Disallow: /admin';
            }
            $lines[] = '';
        }

        $lines[] = 'Sitemap: ' . $base . '/sitemap.xml';
        return response(implode("\n", $lines) . "\n", 200,
            ['Content-Type' => 'text/plain; charset=utf-8']);
    }
}
