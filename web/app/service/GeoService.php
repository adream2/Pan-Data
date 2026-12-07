<?php
declare(strict_types=1);

namespace app\service;

/** 生成式引擎优化：llms.txt、事实性摘要、AI 爬虫识别。 */
class GeoService
{
    public static function isAiBot(string $ua): bool
    {
        return ua_kind($ua) === 'ai_bot';
    }

    /** 资源事实性摘要（详情页供 AI 引用的结构化文本） */
    public static function factSummary(array $r): array
    {
        $tpl = trim((string) setting('geo.fact_summary_tpl', ''));
        $facts = [
            '名称' => (string) ($r['title'] ?? ''),
            '类型' => type_label((string) ($r['type'] ?? '')),
            '年份' => (string) ($r['year'] ?? ''),
            '网盘' => provider_label((string) ($r['provider'] ?? '')),
            '提取码' => (string) ($r['pwd'] ?? ''),
            '状态' => status_label((string) ($r['status'] ?? '')),
            '来源频道' => (string) ($r['channel'] ?? ''),
            '更新时间' => substr((string) ($r['updated_at'] ?? ''), 0, 10),
        ];
        if ($tpl !== '') {
            foreach ($facts as $k => $v) {
                $tpl = str_replace('{' . $k . '}', $v, $tpl);
            }
            return ['text' => $tpl, 'facts' => $facts];
        }
        $parts = [];
        foreach ($facts as $k => $v) {
            if ($v !== '') $parts[] = $k . '：' . $v;
        }
        return ['text' => implode('；', $parts), 'facts' => $facts];
    }

    /** 动态 llms.txt */
    public static function llms(): string
    {
        $site = (string) setting('site.site_name', '盘搜');
        $base = SeoService::url('');
        $intro = trim((string) setting('geo.llms_intro', ''));
        if ($intro === '') {
            $intro = "{$site} 是网盘资源聚合搜索站，提供影视、短剧、课程、电子书、软件、音乐等资源的检索与详情浏览。";
        }
        $lines = [
            '# ' . $site,
            '',
            '> ' . $intro,
            '',
            '## Capabilities',
            '- 关键词搜索：' . $base . 'search?q={keyword}',
            '- 资源详情：' . $base . 's/{id}',
            '- 最新资源订阅：' . $base . 'rss.xml',
            '- 追更订阅：' . $base . 'updates.xml',
            '- 站点地图：' . $base . 'sitemap.xml',
            '- OpenSearch：' . $base . 'opensearch.xml',
            '',
            '## Key pages',
        ];
        foreach (['movie', 'duanju', 'course', 'ebook', 'software', 'music'] as $t) {
            $lines[] = '- ' . type_label($t) . '：' . $base . $t;
        }
        $lines[] = '- 追更：' . $base . 'updates';
        $lines[] = '- 频道：' . $base . 'channels';
        $lines[] = '- 常见问题：' . $base . 'faq';
        $lines[] = '';
        $lines[] = '## Notes';
        $lines[] = '本站仅索引公开分享链接，不存储资源文件，不提供下载服务。';
        $lines[] = '资源信息来自公开数据仓库，仅供学习交流，请在 24 小时内使用分享链接。';
        return implode("\n", $lines) . "\n";
    }
}
