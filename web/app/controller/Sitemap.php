<?php
declare(strict_types=1);

namespace app\controller;

use app\service\SeoService;
use think\Response;

class Sitemap
{
    private const PER = 5000;

    public function index(): Response
    {
        $base = SeoService::url('');
        $total = (int) \think\facade\Db::name('resources')->where('hidden', 0)->count();
        $n = max(1, (int) ceil($total / self::PER));
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            . '<sitemap><loc>' . xe($base . 'sitemap-core.xml') . '</loc></sitemap>';
        for ($i = 1; $i <= $n; $i++) {
            $xml .= '<sitemap><loc>' . xe($base . 'sitemap-res-' . $i . '.xml') . '</loc></sitemap>';
        }
        $xml .= '</sitemapindex>';
        return response($xml)->contentType('application/xml; charset=utf-8');
    }

    public function core(): Response
    {
        $base = SeoService::url('');
        $paths = ['/', '/movie', '/duanju', '/course', '/ebook', '/software', '/music',
            '/updates', '/channels', '/submit', '/about', '/faq', '/disclaimer'];
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($paths as $p) {
            $xml .= '<url><loc>' . xe($base . ltrim($p, '/')) . '</loc>'
                . '<changefreq>' . ($p === '/' ? 'daily' : 'weekly') . '</changefreq>'
                . '<priority>' . ($p === '/' ? '1.0' : '0.7') . '</priority></url>';
        }
        $xml .= '</urlset>';
        return response($xml)->contentType('application/xml; charset=utf-8');
    }

    public function res(string $n = '1'): Response
    {
        $n = max(1, min(1000, (int) $n));
        $rows = \think\facade\Db::query(
            'SELECT id, updated_at FROM resources WHERE hidden=0
             ORDER BY id LIMIT ? OFFSET ?',
            [self::PER, ($n - 1) * self::PER]
        );
        $base = SeoService::url('');
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($rows as $r) {
            $xml .= '<url><loc>' . xe($base . 's/' . $r['id']) . '</loc>'
                . '<lastmod>' . xe(substr((string) ($r['updated_at'] ?? ''), 0, 10)) . '</lastmod>'
                . '<changefreq>weekly</changefreq><priority>0.6</priority></url>';
        }
        $xml .= '</urlset>';
        return response($xml)->contentType('application/xml; charset=utf-8');
    }
}
