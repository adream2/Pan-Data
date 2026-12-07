<?php
declare(strict_types=1);

namespace app\controller;

use app\BaseController;

/** RSS/Atom feed（§12.4-12）：全站最新 + 追更 */
class Feed extends BaseController
{
    public function latest(): \think\Response
    {
        return $this->atom(repo_search([], 1, 30)['items'] ?? [],
            (string) setting('site_name', (string) cfg('site_name')) . ' - 最新收录', 'latest');
    }

    public function updates(): \think\Response
    {
        $rows = repo_updates(7, 50);
        $items = [];
        foreach ($rows as $group) {
            $first = $group['items'][0] ?? null;
            if ($first) {
                $items[] = $first;
            }
        }
        return $this->atom($items,
            (string) setting('site_name', (string) cfg('site_name')) . ' - 追更日历', 'updates');
    }

    protected function atom(array $items, string $title, string $tag): \think\Response
    {
        $base = seo_base();
        $self = $base . '/' . ($tag === 'latest' ? 'rss.xml' : 'updates.xml');
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<feed xmlns="http://www.w3.org/2005/Atom">'
            . '<title>' . seo_xml($title) . '</title>'
            . '<link href="' . seo_xml($base) . '"/>'
            . '<link rel="self" href="' . seo_xml($self) . '"/>'
            . '<id>' . seo_xml($base . '/' . $tag) . '</id>'
            . '<updated>' . gmdate('c') . '</updated>';
        foreach ($items as $r) {
            $url = seo_detail_url((string) $r['id']);
            $xml .= '<entry><title>' . seo_xml(ui_clean_title((string) $r['title'])) . '</title>'
                . '<link href="' . seo_xml($url) . '"/>'
                . '<id>' . seo_xml($url) . '</id>'
                . '<updated>' . seo_xml((string) ($r['updated_at'] ?? $r['posted_at'] ?? gmdate('c'))) . '</updated>'
                . '<summary>' . seo_xml(mb_substr(ui_clean_desc((string) ($r['desc'] ?? '')), 0, 120)) . '</summary>'
                . '</entry>';
        }
        $xml .= '</feed>';
        return response($xml, 200, ['Content-Type' => 'application/atom+xml; charset=utf-8']);
    }
}
