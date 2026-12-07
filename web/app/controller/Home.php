<?php
declare(strict_types=1);

namespace app\controller;

use app\service\GeoService;
use app\service\SearchService;
use app\service\StatsService;
use think\Response;

class Home extends Base
{
    private SearchService $search;

    public function __construct()
    {
        $this->search = new SearchService();
    }

    public function index(): Response
    {
        $per = max(6, min(50, (int) setting('search.page_size', '20')));
        $result = $this->search->search(['hide_invalid' => false], 1, $per);
        $days = max(1, (int) setting('stats.hot_days', '7'));
        return $this->render('home', 'home', [
            'title' => (string) setting('site.site_name', '盘搜'),
            'path' => '/',
        ], [
            'items' => $result['items'],
            'hotWords' => $this->search->hotWords($days, (int) setting('search.hot_words', '7')),
            'facets' => $this->search->facets(),
            'overview' => StatsService::resourceOverview(),
            'hideHeaderSearch' => true,
        ]);
    }

    public function search(): Response
    {
        $q = trim((string) (request()->get('q', '')));
        $page = max(1, (int) request()->get('page', 1));
        $filters = [
            'q' => $q,
            'type' => (string) request()->get('type', ''),
            'provider' => (string) request()->get('provider', ''),
            'year' => (int) request()->get('year', 0),
            'sort' => (string) request()->get('sort', ''),
            'only_valid' => (int) request()->get('only_valid', 0),
            'hide_invalid' => (int) request()->get('hide_invalid', 0),
            'duanju' => (int) request()->get('duanju', 0),
        ];
        $per = max(6, min(50, (int) setting('search.page_size', '20')));
        $result = $this->search->search($filters, $page, $per);
        StatsService::trackSearch($q, $result['total'], ua_kind(client_ua()), ip_hash(client_ip()));

        $qs = http_build_query(array_filter(['q' => $q, 'type' => $filters['type'],
            'provider' => $filters['provider'], 'year' => $filters['year'] ?: null,
            'sort' => $filters['sort'], 'duanju' => $filters['duanju'] ?: null,
            'only_valid' => $filters['only_valid'] ?: null]));
        return $this->render('search', 'search', [
            'q' => $q,
            'type' => $filters['type'],
            'title' => $q !== '' ? "搜索：{$q}" : '全部资源',
            'path' => '/search?' . $qs,
            'breadcrumb' => [['label' => '首页', 'url' => '/'], ['label' => '搜索结果']],
        ], [
            'result' => $result,
            'filters' => $filters,
            'baseUrl' => '/search?' . $qs,
            'facets' => $this->search->facets(['type' => $filters['type'], 'provider' => $filters['provider']]),
        ]);
    }

    public function detail(string $id): Response
    {
        $id = preg_replace('/[^a-zA-Z0-9_-]/', '', $id) ?? '';
        $r = \think\facade\Db::name('resources')->where('id', $id)->find();
        if (!$r || (int) ($r['hidden'] ?? 0) === 1) {
            return response('404 Not Found', 404)->contentType('text/plain');
        }
        StatsService::trackView($id, 'detail', ua_kind(client_ua()), ip_hash(client_ip()));
        // 按需拉新：真人访问且该资源无有效链接时入队；静默失败，不阻塞页面
        (new \app\service\HousekeepingService())->onDetail($id);
        $row = is_array($r) ? $r : (method_exists($r, 'toArray') ? $r->toArray() : []);
        $mirrors = json_decode((string) ($row['mirrors_json'] ?? '[]'), true);
        $fact = GeoService::factSummary($row);
        $versions = $this->search->versions((string) ($row['core_title'] ?? ''), 12);
        $type = (string) ($row['type'] ?? 'other');

        // 无感拉新：该资源已有有效拉新链接时，主链接替换为我们的链接（过期自动回退原始链接）
        $promoLink = (new \app\service\PromoLinkService())->activeLink($id);
        return $this->render('detail', 'detail', [
            'resource' => $row,
            'title' => (string) $row['title'],
            'desc' => (string) ($row['desc'] ?? ''),
            'type' => $type,
            'year' => (string) ($row['year'] ?? ''),
            'path' => '/s/' . $id,
            'breadcrumb' => [
                ['label' => '首页', 'url' => '/'],
                ['label' => type_label($type), 'url' => '/' . $type],
                ['label' => mb_substr((string) $row['title'], 0, 30)],
            ],
        ], [
            'r' => $row,
            'mirrors' => is_array($mirrors) ? $mirrors : [],
            'versions' => $versions,
            'fact' => $fact,
            'promoLink' => $promoLink,
        ]);
    }

    /** 旧链接 /detail?id=xxx → /s/xxx */
    public function detail301(): Response
    {
        $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) request()->get('id', '')) ?? '';
        if ($id === '') return response('404 Not Found', 404)->contentType('text/plain');
        return redirect('/s/' . $id, 301);
    }

    public function landing(string $type = ''): Response
    {
        if ($type === '') $type = trim((string) request()->pathinfo(), '/');
        if (!in_array($type, ['movie', 'duanju', 'course', 'ebook', 'software', 'music'], true)) {
            return response('404 Not Found', 404)->contentType('text/plain');
        }
        $page = max(1, (int) request()->get('page', 1));
        $per = max(6, min(50, (int) setting('search.page_size', '20')));
        $result = $this->search->search(['type' => $type, 'duanju' => $type === 'duanju' ? 1 : 0], $page, $per);
        $label = type_label($type);
        return $this->render('landing', 'landing', [
            'type' => $type,
            'title' => $label . '资源',
            'path' => '/' . $type,
            'breadcrumb' => [['label' => '首页', 'url' => '/'], ['label' => $label]],
        ], [
            'result' => $result, 'type' => $type, 'label' => $label,
            'baseUrl' => '/' . $type,
        ]);
    }

    public function channels(): Response
    {
        $rows = \think\facade\Db::query(
            'SELECT channel k, COUNT(*) c FROM resources WHERE hidden=0 AND channel != ""
             GROUP BY channel ORDER BY c DESC LIMIT 100'
        );
        return $this->render('channels', 'channels', [
            'title' => '频道导航', 'path' => '/channels',
            'breadcrumb' => [['label' => '首页', 'url' => '/'], ['label' => '频道']],
        ], ['channels' => $rows]);
    }

    public function channel(string $slug): Response
    {
        $slug = preg_replace('/[^a-zA-Z0-9_-]/', '', $slug) ?? '';
        if ($slug === '') return response('404 Not Found', 404)->contentType('text/plain');
        $page = max(1, (int) request()->get('page', 1));
        $per = max(6, min(50, (int) setting('search.page_size', '20')));
        $total = (int) \think\facade\Db::name('resources')
            ->where('channel', $slug)->where('hidden', 0)->count();
        $items = \think\facade\Db::query(
            'SELECT * FROM resources WHERE channel=? AND hidden=0 ORDER BY posted_at DESC LIMIT ? OFFSET ?',
            [$slug, $per, ($page - 1) * $per]
        );
        return $this->render('landing', 'channel', [
            'title' => $slug . ' - 频道', 'path' => '/channel/' . $slug,
            'breadcrumb' => [['label' => '首页', 'url' => '/'], ['label' => '频道', 'url' => '/channels'], ['label' => $slug]],
        ], [
            'result' => ['items' => $items, 'total' => $total, 'page' => $page,
                'pages' => (int) ceil($total / $per), 'per' => $per],
            'type' => '', 'label' => $slug, 'baseUrl' => '/channel/' . $slug,
        ]);
    }

    public function updates(): Response
    {
        $items = $this->search->updates(14, 200);
        return $this->render('updates', 'updates', [
            'title' => '追更列表', 'path' => '/updates',
            'breadcrumb' => [['label' => '首页', 'url' => '/'], ['label' => '追更']],
        ], ['items' => $items]);
    }

    public function page(string $name): Response
    {
        $pages = [
            'about' => ['关于本站', (string) setting('site.site_desc', '网盘资源聚合搜索')],
            'faq' => ['常见问题', '本站收录公开分享链接，搜索后进入详情页复制提取码。分享链接有效期由平台决定，请以页面标注为准。'],
            'disclaimer' => ['免责声明', '本站仅提供信息检索服务，不存储、不上传、不下载任何资源。资源版权归原作者所有，如有侵权请联系我们处理。'],
        ];
        if (!isset($pages[$name])) return response('404 Not Found', 404)->contentType('text/plain');
        [$title, $body] = $pages[$name];
        return $this->render('static', $name === 'faq' ? 'faq' : 'page', [
            'title' => $title, 'path' => '/' . $name,
            'breadcrumb' => [['label' => '首页', 'url' => '/'], ['label' => $title]],
        ], ['pageTitle' => $title, 'body' => $body]);
    }
}
