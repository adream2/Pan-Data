<?php
declare(strict_types=1);

namespace app\controller;

use app\BaseController;

/** sitemap：索引式（core + 详情分片 5000/片），lastmod 用真实资源时间 */
class Sitemap extends BaseController
{
    protected function xml(string $body): \think\Response
    {
        return response('<?xml version="1.0" encoding="UTF-8"?>' . $body, 200,
            ['Content-Type' => 'application/xml; charset=utf-8']);
    }

    public function index(): \think\Response
    {
        $base = seo_base();
        $out = '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        $out .= '<sitemap><loc>' . seo_xml($base . '/sitemap-core.xml') . '</loc></sitemap>';
        for ($i = 1; $i <= seo_sitemap_chunk_count(); $i++) {
            $out .= '<sitemap><loc>' . seo_xml($base . '/sitemap-res-' . $i . '.xml') . '</loc></sitemap>';
        }
        $out .= '</sitemapindex>';
        return $this->xml($out);
    }

    public function core(): \think\Response
    {
        $out = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach (seo_sitemap_core() as $u) {
            $out .= '<url><loc>' . seo_xml((string) $u['loc']) . '</loc>'
                . (!empty($u['lastmod']) ? '<lastmod>' . seo_xml((string) $u['lastmod']) . '</lastmod>' : '')
                . '</url>';
        }
        $out .= '</urlset>';
        return $this->xml($out);
    }

    public function res(string $n): \think\Response
    {
        // 超范围的分片号返回空 urlset 而不是 404——404 的 sitemap 会让爬虫更快放弃
        $rows = seo_sitemap_resources((int) $n);
        $out = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($rows as $r) {
            $out .= '<url><loc>' . seo_xml((string) $r['loc']) . '</loc>'
                . (!empty($r['lastmod']) ? '<lastmod>' . seo_xml((string) $r['lastmod']) . '</lastmod>' : '')
                . '</url>';
        }
        $out .= '</urlset>';
        return $this->xml($out);
    }
}
