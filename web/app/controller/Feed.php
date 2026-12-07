<?php
declare(strict_types=1);

namespace app\controller;

use app\service\SeoService;
use think\Response;

class Feed
{
    public function latest(): Response
    {
        $rows = \think\facade\Db::query(
            'SELECT id,title,share_url,pwd,desc,posted_at,updated_at FROM resources
             WHERE hidden=0 ORDER BY posted_at DESC LIMIT 50'
        );
        return $this->output(
            (string) setting('site.site_name', '盘搜') . ' - 最新资源',
            SeoService::url('/'),
            '最新收录资源',
            $rows,
            'rss.xml'
        );
    }

    public function updates(): Response
    {
        $since = gmdate('Y-m-d\TH:i:s\Z', time() - 14 * 86400);
        $rows = \think\facade\Db::query(
            'SELECT id,title,share_url,pwd,desc,posted_at,updated_at FROM resources
             WHERE hidden=0 AND posted_at >= ? ORDER BY posted_at DESC LIMIT 100',
            [$since]
        );
        return $this->output(
            (string) setting('site.site_name', '盘搜') . ' - 追更',
            SeoService::url('/updates'),
            '近 14 天追更资源',
            $rows,
            'updates.xml'
        );
    }

    public function opensearch(): Response
    {
        $name = (string) setting('site.site_name', '盘搜');
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<OpenSearchDescription xmlns="http://a9.com/-/spec/opensearch/1.1/">'
            . '<ShortName>' . xe($name) . '</ShortName>'
            . '<Description>' . xe($name . ' 网盘资源搜索') . '</Description>'
            . '<InputEncoding>UTF-8</InputEncoding>'
            . '<Image width="16" height="16" type="image/x-icon">' . xe(SeoService::url('/favicon.ico')) . '</Image>'
            . '<Url type="text/html" method="get" template="' . xe(SeoService::url('/search?q={searchTerms}')) . '"/>'
            . '<Url type="application/json" method="get" template="' . xe(SeoService::url('/api/search?q={searchTerms}')) . '"/>'
            . '</OpenSearchDescription>';
        return response($xml)->contentType('application/opensearchdescription+xml; charset=utf-8');
    }

    private function output(string $title, string $link, string $desc, array $rows, string $self): Response
    {
        $format = strtolower((string) request()->get('format', 'rss'));
        $base = SeoService::url('');
        $last = !empty($rows[0]['posted_at']) ? (string) $rows[0]['posted_at'] : gmdate('Y-m-d\TH:i:s\Z');
        if ($format === 'atom') {
            $items = '';
            foreach ($rows as $r) {
                $url = SeoService::url('/s/' . $r['id']);
                $items .= '<entry><title>' . xe($r['title']) . '</title><id>' . xe($url) . '</id>'
                    . '<link href="' . xe($url) . '"/><updated>' . xe($r['posted_at'] ?? $r['updated_at']) . '</updated>'
                    . '<summary>' . xe(mb_substr((string) ($r['desc'] ?? ''), 0, 300)) . '</summary></entry>';
            }
            $xml = '<?xml version="1.0" encoding="UTF-8"?>'
                . '<feed xmlns="http://www.w3.org/2005/Atom"><title>' . xe($title) . '</title>'
                . '<id>' . xe($base . $self) . '</id><link href="' . xe($base . $self) . '"/>'
                . '<updated>' . xe($last) . '</updated>' . $items . '</feed>';
            return response($xml)->contentType('application/atom+xml; charset=utf-8');
        }
        $items = '';
        foreach ($rows as $r) {
            $url = SeoService::url('/s/' . $r['id']);
            $items .= '<item><title>' . xe($r['title']) . '</title><link>' . xe($url) . '</link>'
                . '<guid isPermaLink="true">' . xe($url) . '</guid>'
                . '<pubDate>' . xe((string) ($r['posted_at'] ?? '')) . '</pubDate>'
                . '<description>' . xe(mb_substr((string) ($r['desc'] ?? ''), 0, 300)) . '</description></item>';
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<rss version="2.0"><channel><title>' . xe($title) . '</title><link>' . xe($link) . '</link>'
            . '<description>' . xe($desc) . '</description><language>zh-CN</language>'
            . '<lastBuildDate>' . xe($last) . '</lastBuildDate>' . $items . '</channel></rss>';
        return response($xml)->contentType('application/rss+xml; charset=utf-8');
    }
}
