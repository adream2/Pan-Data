<?php
declare(strict_types=1);

namespace app\service;

/** SEO 元信息与结构化数据。只产出会被转义的标签内容，不产出任意代码。 */
class SeoService
{
    /** 生成 title / description / canonical / keywords */
    public static function meta(string $page, array $ctx = []): array
    {
        $siteName = (string) setting('site.site_name', '盘搜');
        $rawTitle = (string) ($ctx['title'] ?? match ($page) {
            'home' => $siteName . ' - 网盘资源搜索',
            'search' => '搜索：' . (string) ($ctx['q'] ?? ''),
            'detail' => (string) ($ctx['resource']['title'] ?? ''),
            default => (string) ($ctx['title'] ?? $siteName),
        });
        $tpl = (string) setting('seo.title_tpl', '{title} - ' . $siteName);
        $title = strtr($tpl, [
            '{title}' => $rawTitle,
            '{site}' => $siteName,
            '{type}' => type_label((string) ($ctx['type'] ?? 'other')),
            '{year}' => (string) ($ctx['year'] ?? ''),
            '{keyword}' => (string) ($ctx['q'] ?? ''),
        ]);
        if ($title === '') $title = $siteName;

        $descTpl = trim((string) setting('seo.desc_tpl', ''));
        if ($descTpl !== '') {
            $desc = strtr($descTpl, [
                '{title}' => $rawTitle,
                '{desc}' => (string) ($ctx['desc'] ?? ''),
                '{site}' => $siteName,
                '{keyword}' => (string) ($ctx['q'] ?? ''),
            ]);
        } else {
            $desc = match ($page) {
                'detail' => mb_substr((string) ($ctx['resource']['desc'] ?? '') ?: ($rawTitle . ' - ' . $siteName), 0, 150),
                'search' => "在{$siteName}搜索「{$ctx['q']}」，快速找到夸克网盘、百度网盘等资源。",
                default => (string) setting('site.site_desc', '网盘资源聚合搜索'),
            };
        }

        return [
            'title' => $title,
            'description' => mb_substr($desc, 0, 200),
            'keywords' => (string) setting('seo.keywords', ''),
            'canonical' => self::url((string) ($ctx['path'] ?? '')),
        ];
    }

    /** JSON-LD：WebSite / SearchAction / BreadcrumbList / Dataset / FAQPage */
    public static function jsonLd(string $page, array $ctx = []): array
    {
        $site = (string) setting('site.site_name', '盘搜');
        $base = self::url('');
        $out = [[
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => $site,
            'url' => $base,
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => $base . '/search?q={search_term_string}',
                'query-input' => 'required name=search_term_string',
            ],
        ]];

        if ($page === 'detail' && !empty($ctx['resource'])) {
            $r = $ctx['resource'];
            $out[] = [
                '@context' => 'https://schema.org',
                '@type' => 'Dataset',
                'name' => (string) $r['title'],
                'description' => mb_substr((string) ($r['desc'] ?? ''), 0, 200),
                'url' => self::url('/s/' . $r['id']),
                'dateModified' => (string) ($r['updated_at'] ?? ''),
                'keywords' => implode(',', array_filter([
                    type_label((string) ($r['type'] ?? '')),
                    provider_label((string) ($r['provider'] ?? '')),
                    (string) ($r['year'] ?? ''),
                ])),
            ];
        }

        if ($page === 'faq') {
            $faq = json_decode((string) setting('geo.faq_json', '[]'), true);
            if (is_array($faq) && $faq !== []) {
                $out[] = [
                    '@context' => 'https://schema.org',
                    '@type' => 'FAQPage',
                    'mainEntity' => array_map(static fn($x) => [
                        '@type' => 'Question',
                        'name' => (string) ($x['q'] ?? ''),
                        'acceptedAnswer' => ['@type' => 'Answer', 'text' => (string) ($x['a'] ?? '')],
                    ], $faq),
                ];
            }
        }

        if (!empty($ctx['breadcrumb'])) {
            $out[] = [
                '@context' => 'https://schema.org',
                '@type' => 'BreadcrumbList',
                'itemListElement' => array_map(static fn($b, $i) => [
                    '@type' => 'ListItem',
                    'position' => $i + 1,
                    'name' => (string) $b['label'],
                    'item' => self::url((string) ($b['url'] ?? '')),
                ], $ctx['breadcrumb'], array_keys($ctx['breadcrumb'])),
            ];
        }
        return $out;
    }

    /** 绝对 URL */
    public static function url(string $path = ''): string
    {
        $base = trim((string) setting('seo.canonical_base', ''));
        if ($base === '') {
            $base = trim((string) setting('site.site_url', ''));
        }
        if ($base === '') {
            $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
            $base = $host !== '' ? ((str_contains($host, 'http') ? '' : 'http://') . $host) : '';
        }
        $base = rtrim($base, '/');
        return $base . ($path === '' ? '/' : ('/' . ltrim($path, '/')));
    }
}
