<?php
declare(strict_types=1);

namespace app\controller;

use app\BaseController;
use think\facade\View;
use think\Response;

/**
 * 前台控制器（逻辑平移自 web/public/index.php，行为对齐）。
 * 埋点：stats3_track() 每个 PV 入口都调；search_track/stats3_search_extra 在搜索时调。
 */
class Index extends BaseController
{
    /* ---------------- 公共渲染 ---------------- */

    protected function render(string $tpl, array $data, array $meta): Response
    {
        // 原版 Tailwind 纯 PHP 视图；layout 内部自取 notice/flash
        $content = render_view($tpl, $data);
        $html = render_view('layout', [
            'content'     => $content,
            'title'       => $meta['title'],
            'description' => $meta['description'],
            'canonical'   => $meta['canonical'],
            'robots'      => $meta['robots'],
            'ogType'      => $meta['ogType'] ?? 'website',
            'jsonld'      => $meta['jsonld'] ?? [],
            'siteHeading' => $meta['siteHeading'] ?? false,
        ]);
        return Response::create($html, 'html');
    }

    protected function notFound(): Response
    {
        http_response_code(404);
        $siteName = (string) setting('site_name', (string) cfg('site_name'));
        $content = '<div class="mx-auto max-w-3xl px-2 py-16 text-center">
  <p class="text-4xl font-semibold text-gray-300">404</p>
  <p class="mt-2 text-sm text-gray-500">页面不存在，或者资源已下架</p>
  <p class="mt-4"><a class="btn-primary" href="/">回首页</a></p>
</div>';
        $html = render_view('layout', [
            'content'     => $content,
            'title'       => '404 页面不存在 - ' . $siteName,
            'description' => '页面不存在。',
            'canonical'   => null,
            'robots'      => 'noindex, follow',
            'ogType'      => 'website',
            'jsonld'      => [],
            'siteHeading' => false,
        ]);
        return response($html, 404, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    /* ---------------- 首页 / 搜索（同一列表视图，H1 区分） ---------------- */

    public function home(): Response
    {
        return $this->searchCommon('', '', '', 'new');
    }

    public function search(): Response
    {
        $q = trim((string) input('get.q', ''));
        $type = (string) input('get.type', '');
        $provider = (string) input('get.provider', '');
        $sort = (string) input('get.sort', 'new');
        return $this->searchCommon($q, $type, $provider, $sort);
    }

    protected function searchCommon(string $q, string $type, string $provider, string $sort): Response
    {
        $page = max(1, (int) input('get.page', 1));
        stats3_track($q === '' && $type === '' && $provider === '' ? 'home' : 'search');

        $filters = ['q' => $q, 'type' => $type, 'provider' => $provider, 'sort' => $sort];
        if (cfg_get('show_invalid') !== '1') {
            $filters['hide_invalid'] = true;
        }
        if (cfg_get('show_unchecked') !== '1') {
            $filters['only_valid'] = true;
        }
        $res = repo_search($filters, $page, cfg_get_int('search_page_size') ?: 20);
        $facets = repo_facets(['type' => $type]);
        $stats = repo_stats();

        $isHome = ($q === '' && $type === '' && $provider === '');
        $zeroHit = ($q !== '' && (int) $res['total'] === 0);
        $synHit = 0;
        if ($q !== '') {
            // 口径沿用：真人 + 非站长；零结果与同义词触发进 search_logs 扩展列
            search_track($q);
            $plan = alias_enabled() ? alias_plan($q) : ['hits' => []];
            $synHit = count($plan['hits'] ?? []);
            stats3_search_extra($q, $zeroHit, $synHit);
        }

        $siteName = (string) setting('site_name', (string) cfg('site_name'));
        $siteDesc = (string) setting('site_desc', (string) cfg('site_slogan'));

        if ($q !== '') {
            $title = $q . ' 网盘资源搜索 - ' . $res['total'] . ' 条结果 - ' . $siteName;
            $description = '关于「' . $q . '」的网盘分享共 ' . number_format((int) $res['total'])
                . ' 条，覆盖夸克、百度、阿里、迅雷、UC 等平台，支持按平台、类型与集数筛选。';
        } elseif ($isHome) {
            $title = $siteName . ' - ' . $siteDesc;
            $description = $siteName . '：' . $siteDesc . '。已收录 ' . number_format((int) $stats['total'])
                . ' 条资源，覆盖影视、短剧、课程、电子书、软件、音乐，自动巡检链接有效性。';
        } else {
            $title = ($type !== '' ? ui_type_name($type) : '全部') . '资源'
                . ($provider !== '' ? ' · ' . ui_provider_name($provider) : '') . ' - ' . $siteName;
            $description = '浏览' . ($provider !== '' ? ui_provider_name($provider) . '网盘的' : '')
                . ($type !== '' ? ui_type_name($type) : '全部') . '类资源，共 ' . number_format((int) $res['total'])
                . ' 条，可按最新发布、来源最多、集数最多排序。';
        }

        $seoMeta = seo_meta_for([
            'route' => $isHome ? 'home' : 'search',
            'q' => $q, 'type' => $type, 'provider' => $provider,
            'sort' => $sort, 'page' => $page,
        ]);
        $jsonld = [seo_jsonld_website()];
        $listName = $q !== '' ? '「' . $q . '」的搜索结果' : '最新收录';
        $jsonld[] = seo_jsonld_itemlist((array) ($res['items'] ?? []), $listName);

        return $this->render('list', [
            'q' => $q, 'type' => $type, 'provider' => $provider,
            'res' => $res, 'facets' => $facets, 'stats' => $stats,
            'isHome' => $isHome, 'zeroHit' => $zeroHit,
            'aliasNote' => $synHit > 0,
            'hotWords' => $isHome ? top_searches(stats_hot_days(), cfg_get_int('search_hot_words')) : [],
            'landing' => null,
            'basePath' => '/search',
            'rootPath' => $isHome,
        ], [
            'title' => $title,
            'description' => $description,
            'canonical' => $seoMeta['canonical'],
            'robots' => $seoMeta['robots'],
            'ogType' => 'website',
            'jsonld' => $jsonld,
            'siteHeading' => $isHome,
        ]);
    }

    /* ---------------- 详情 ---------------- */

    public function detail301(): Response
    {
        $rid = (string) input('get.id', '');
        if ($rid === '') {
            return $this->notFound();
        }
        return redirect(surl('s/' . $rid), 301);
    }

    public function detail(string $id): Response
    {
        $row = repo_get($id);
        if ($row === null) {
            return $this->notFound();
        }
        stats3_track('detail');
        click_track((string) $row['id']);

        $versions = repo_versions((string) $row['core_title'], 12);
        $related = repo_search(['q' => mb_substr((string) $row['core_title'], 0, 12)], 1, 7)['items'];
        $channelMore = repo_channel_more((string) $row['channel'], (string) $row['id'], 6);
        $mirrors = repo_clean_mirrors(
            (array) (json_decode((string) ($row['mirrors_json'] ?? '[]'), true) ?: []),
            (string) $row['share_url']
        );

        $siteName = (string) setting('site_name', (string) cfg('site_name'));
        $cleanTitle = ui_clean_title((string) $row['title']);
        $titleShort = mb_strlen($cleanTitle) > 34 ? mb_substr($cleanTitle, 0, 34) . '…' : $cleanTitle;
        $title = $titleShort . ' 网盘资源 - ' . ui_provider_name((string) $row['provider']) . ' - ' . $siteName;

        $descParts = [$cleanTitle, ui_type_name((string) $row['type']) . '类网盘分享'];
        if ((string) $row['year'] !== '') {
            $descParts[] = $row['year'] . ' 年';
        }
        if ((int) ($row['episode'] ?? 0) > 0) {
            $descParts[] = ((int) $row['complete'] === 1 ? '全' : '更新至 ') . (int) $row['episode'] . ' 集';
        }
        $descParts[] = '平台 ' . ui_provider_name((string) $row['provider']);
        if (count($versions) > 1) {
            $descParts[] = '共 ' . count($versions) . ' 个来源可切换';
        }
        $statusMap = ['valid' => '有效', 'invalid' => '已失效', 'unchecked' => '待巡检'];
        $description = mb_substr(implode('，', $descParts), 0, 150)
            . '。当前链接状态：' . ($statusMap[(string) $row['status']] ?? '未知') . '。';

        $seoMeta = seo_meta_for(['route' => 'detail', 'id' => (string) $row['id']]);
        $crumb = [['name' => '首页', 'url' => seo_abs('/')]];
        $lf = seo_landing_slug_for_type((string) $row['type']);
        if ($lf !== null) {
            $spec = seo_landing($lf);
            $crumb[] = ['name' => (string) $spec['h1'], 'url' => seo_abs('/' . $lf)];
        }
        $crumb[] = ['name' => $cleanTitle, 'url' => seo_detail_url((string) $row['id'])];
        $jsonld = [seo_jsonld_website(), seo_jsonld_breadcrumb($crumb), [
            '@context' => 'https://schema.org',
            '@type' => 'WebPage',
            'name' => $title,
            'url' => seo_detail_url((string) $row['id']),
            'description' => $description,
            'inLanguage' => 'zh-CN',
            'dateModified' => (string) ($row['updated_at'] ?? $row['posted_at'] ?? gmdate('c')),
            'isPartOf' => ['@type' => 'WebSite', 'name' => $siteName, 'url' => seo_abs('/')],
        ]];

        // GEO 事实性摘要（方案 §6-3）：AI 引擎最爱引用的可验证事实段
        $facts = [
            'title' => $cleanTitle,
            'type' => ui_type_name((string) $row['type']),
            'provider' => ui_provider_name((string) $row['provider']),
            'status' => $statusMap[(string) $row['status']] ?? '未知',
            'channel' => (string) $row['channel'],
            'posted' => (string) ($row['posted_at'] ?? ''),
            'checked' => (string) ($row['checked_at'] ?? ''),
            'episode' => (int) ($row['episode'] ?? 0),
            'complete' => (int) $row['complete'],
            'sources' => (int) $row['sources'],
        ];

        return $this->render('detail', [
            'row' => $row, 'versions' => $versions, 'related' => $related,
            'channelMore' => $channelMore, 'facts' => $facts, 'cleanTitle' => $cleanTitle,
            'mirrors' => $mirrors,
        ], [
            'title' => $title,
            'description' => $description,
            'canonical' => $seoMeta['canonical'],
            'robots' => $seoMeta['robots'],
            'ogType' => 'article',
            'jsonld' => $jsonld,
            'siteHeading' => false,
        ]);
    }

    /* ---------------- 分类落地页 ---------------- */

    public function landing(string $slug): Response
    {
        $spec = seo_landing($slug);
        if ($spec === null) {
            return $this->notFound();
        }
        stats3_track('category');
        $page = max(1, (int) input('get.page', 1));
        $filters = $spec['filter'];
        if (cfg_get('show_invalid') !== '1') {
            $filters['hide_invalid'] = true;
        }
        if (cfg_get('show_unchecked') !== '1') {
            $filters['only_valid'] = true;
        }
        $res = repo_search($filters, $page, cfg_get_int('search_page_size') ?: 20);
        $facets = repo_facets((array) $spec['filter']);
        $stats = repo_stats();

        $siteName = (string) setting('site_name', (string) cfg('site_name'));
        $seoMeta = seo_meta_for(['route' => 'landing', 'slug' => $slug, 'page' => $page]);
        $jsonld = [seo_jsonld_website(), seo_jsonld_collection(
            (string) $spec['h1'], (string) $spec['desc'], seo_abs('/' . $slug), (int) $res['total']
        ), seo_jsonld_itemlist((array) ($res['items'] ?? []), (string) $spec['h1'])];
        if (!empty($spec['faq'])) {
            $jsonld[] = seo_jsonld_faq($spec['faq']);
        }

        return $this->render('list', [
            'q' => '', 'type' => (string) ($spec['filter']['type'] ?? ''), 'provider' => '',
            'res' => $res, 'facets' => $facets, 'stats' => $stats,
            'isHome' => false, 'zeroHit' => false, 'aliasNote' => false, 'hotWords' => [],
            'landing' => $spec,
            'basePath' => '/' . $slug,
            'rootPath' => false,
        ], [
            'title' => $spec['title'] . ($page > 1 ? ' - 第 ' . $page . ' 页' : '') . ' - ' . $siteName,
            'description' => (string) $spec['desc'],
            'canonical' => $seoMeta['canonical'],
            'robots' => $seoMeta['robots'],
            'ogType' => 'website',
            'jsonld' => $jsonld,
            'siteHeading' => false,
        ]);
    }

    /* ---------------- 频道 ---------------- */

    public function channels(): Response
    {
        stats3_track('channel');
        $channels = repo_channels(200);
        $siteName = (string) setting('site_name', (string) cfg('site_name'));
        $total = array_sum(array_map(fn($c) => (int) $c['resources'], $channels));
        $title = '来源频道列表 - ' . count($channels) . ' 个公开频道 - ' . $siteName;
        $description = '本站内容来自 ' . count($channels) . ' 个公开 Telegram 频道，合计收录 '
            . number_format($total) . ' 条网盘分享。每个频道可查看收录量、平台构成与更新节奏。';
        $seoMeta = seo_meta_for(['route' => 'channels']);
        $jsonld = [seo_jsonld_website(), seo_jsonld_collection('来源频道列表', $description, seo_abs('/channels'), $total), seo_jsonld_breadcrumb([
            ['name' => '首页', 'url' => seo_abs('/')],
            ['name' => '来源频道', 'url' => seo_abs('/channels')],
        ])];
        return $this->render('channels', [
            'channels' => $channels,
            'totalResources' => repo_stats()['total'],
        ], [
            'title' => $title, 'description' => $description,
            'canonical' => $seoMeta['canonical'], 'robots' => $seoMeta['robots'],
            'ogType' => 'website', 'jsonld' => $jsonld, 'siteHeading' => false,
        ]);
    }

    public function channel(string $name): Response
    {
        $slug = repo_channel_slug($name);
        $ch = repo_channel($slug);
        if ($ch === null) {
            return $this->notFound();
        }
        stats3_track('channel');
        $page = max(1, (int) input('get.page', 1));
        $res = repo_channel_search($slug, $page, cfg_get_int('search_page_size') ?: 20);
        $siteName = (string) setting('site_name', (string) cfg('site_name'));
        $types = repo_channel_types($slug);
        $title = '@' . $slug . ' 频道资源 - ' . number_format((int) $res['total']) . ' 条网盘分享 - ' . $siteName;
        $description = '@' . $slug . ' 频道收录的 ' . number_format((int) $res['total']) . ' 条网盘分享，覆盖 '
            . (int) $ch['platforms'] . ' 个平台，内容以'
            . ui_type_name((string) (repo_channel_lead_type($types, (int) $res['total'])['type'] ?? 'other'))
            . '为主，最近更新 ' . ui_rel_time((string) $ch['latest']) . '。';
        $seoMeta = seo_meta_for(['route' => 'channel', 'channel' => $slug, 'page' => $page]);
        $jsonld = [seo_jsonld_website(), seo_jsonld_collection('@' . $slug . ' 频道资源', $description, seo_abs('/c/' . $slug), (int) $res['total']),
            seo_jsonld_itemlist((array) ($res['items'] ?? []), '@' . $slug . ' 频道资源'),
            seo_jsonld_breadcrumb([
                ['name' => '首页', 'url' => seo_abs('/')],
                ['name' => '来源频道', 'url' => seo_abs('/channels')],
                ['name' => '@' . $slug, 'url' => seo_abs('/c/' . $slug)],
            ])];
        // 原版频道页三段式：channel_head + 裸列表 + channel_foot
        $content = render_view('channel_head', [
            'ch'               => $ch,
            'channelName'      => $slug,
            'channelTypes'     => $types,
            'channelProviders' => repo_channel_providers($slug),
            'total'            => $res['total'],
        ]) . render_view('list', [
            'q'        => '', 'type' => '', 'provider' => '',
            'res'      => $res,
            'facets'   => repo_facets(), 'stats' => repo_stats(),
            'isHome'   => false, 'hotWords' => [], 'landing' => null,
            'basePath' => '/c/' . $slug, 'rootPath' => false,
            'bareList' => true, 'bareLabel' => '@' . $slug . ' 的资源',
        ]) . render_view('channel_foot', [
            'allChannels' => repo_channels(200),
            'current'     => $slug,
        ]);
        return Response::create(render_view('layout', [
            'content'     => $content,
            'title'       => $title,
            'description' => $description,
            'canonical'   => $seoMeta['canonical'],
            'robots'      => $seoMeta['robots'],
            'ogType'      => 'website',
            'jsonld'      => $jsonld,
            'siteHeading' => false,
        ]), 'html');
    }

    /* ---------------- 追更日历 ---------------- */

    public function updates(): Response
    {
        stats3_track('updates');
        $days = (int) input('get.days', 7);
        if (!in_array($days, [7, 14, 30], true)) {
            $days = 7;
        }
        $rows = repo_updates($days, 500);
        $siteName = (string) setting('site_name', (string) cfg('site_name'));
        $seoMeta = seo_meta_for(['route' => 'updates', 'days' => $days]);
        return $this->render('updates', [
            'rows' => $rows, 'days' => $days, 'totalToday' => repo_today_updates(),
        ], [
            'title' => '追更日历 - 最近更新的剧集 - ' . $siteName,
            'description' => '按日期查看最近 ' . $days . ' 天更新的剧集与短剧，标注最新集数、来源数与平台数，追剧不用逐个翻。',
            'canonical' => $days === 7 ? $seoMeta['canonical'] : null,
            'robots' => $days === 7 ? $seoMeta['robots'] : 'noindex, follow',
            'ogType' => 'website', 'jsonld' => [seo_jsonld_website()], 'siteHeading' => false,
        ]);
    }

    /* ---------------- 投稿 ---------------- */

    public function submit(): Response
    {
        stats3_track('submit');
        return $this->render('submit', [
            'done' => false, 'error' => '', 'closed' => cfg_get('submit_open') !== '1',
            'reviewMode' => cfg_get('review_mode'),
        ], [
            'title' => '投稿 - ' . (string) setting('site_name', (string) cfg('site_name')),
            'description' => '向本站投稿网盘分享链接，匿名即可，通过审核后展示。',
            'canonical' => null, 'robots' => 'noindex, follow',
            'ogType' => 'website', 'jsonld' => [seo_jsonld_website()], 'siteHeading' => false,
        ]);
    }

    public function submitPost(): Response
    {
        $error = '';
        $done = false;
        csrf_check();
        $maxPerHour = cfg_get_int('submit_max_per_hour');
        if (cfg_get('submit_open') !== '1') {
            $error = '投稿暂时关闭';
        } elseif ($maxPerHour > 0 && !rate_limit('submit', $maxPerHour, 3600)) {
            $error = '投稿太频繁，休息一下再来';
        } else {
            $t = trim((string) input('post.title', ''));
            $shareUrl = trim((string) input('post.share_url', ''));
            $pwd = mod_clean_pwd(input('post.pwd'));
            $note = mb_substr(trim((string) input('post.note', '')), 0, 300);
            $contact = mb_substr(trim((string) input('post.contact', '')), 0, 80);
            $provider = mod_provider_of($shareUrl);

            if (mb_strlen($t) < 2) {
                $error = '标题至少 2 个字';
            } elseif ($provider === null) {
                $error = '只支持主流网盘分享链接（夸克 / 百度 / 阿里 / 迅雷 / UC / 123 等）';
            } else {
                $mod = mod_check($t, $note);
                $isDup = false;
                if (cfg_get_bool('submit_dup_skip')) {
                    $dup = sdb()->prepare('SELECT id FROM resources WHERE share_url = ?');
                    $isDup = $dup->execute([$shareUrl]) && $dup->fetchColumn() !== false;
                }
                if ($isDup) {
                    $error = '这条链接已经在库里了';
                } elseif ($mod['level'] === 'blocked') {
                    $error = '内容不符合收录要求：' . implode('；', $mod['reasons']);
                } else {
                    $mode = cfg_get('review_mode');
                    $allowed = array_filter(array_map('trim', explode(',', cfg_get('review_low_auto_targets'))));
                    $lowOk = $mode === 'low_auto' && $mod['level'] === 'low'
                        && ($allowed === [] || in_array(mod_type_guess($t), $allowed, true));
                    if ($mode === 'none' || $lowOk) {
                        $rid = 's' . substr(sha1($shareUrl), 0, 15);
                        repo_upsert([
                            'id' => $rid, 'title' => $t, 'core_title' => $t,
                            'type' => mod_type_guess($t), 'provider' => $provider,
                            'share_url' => $shareUrl, 'pwd' => $pwd,
                            'status' => 'unchecked', 'channel' => 'submission',
                            'desc' => $note, 'posted_at' => now_iso(),
                        ], 'submit');
                        sdb()->prepare('INSERT INTO submissions(title, share_url, pwd, note, contact, ip, status, created_at, reviewed_at, resource_id)
                            VALUES(?,?,?,?,?,?,?,?,?,?)')
                            ->execute([$t, $shareUrl, $pwd, $note, $contact,
                                stats_client_ip(), 'approved', now_iso(), now_iso(), $rid]);
                    } else {
                        sdb()->prepare('INSERT INTO submissions(title, share_url, pwd, note, contact, ip, status, created_at)
                            VALUES(?,?,?,?,?,?,?,?)')
                            ->execute([$t, $shareUrl, $pwd, $note, $contact,
                                stats_client_ip(), 'pending', now_iso()]);
                    }
                    $done = true;
                }
            }
        }
        return $this->render('submit', [
            'done' => $done, 'error' => $error, 'closed' => cfg_get('submit_open') !== '1',
            'reviewMode' => cfg_get('review_mode'),
        ], [
            'title' => '投稿 - ' . (string) setting('site_name', (string) cfg('site_name')),
            'description' => '向本站投稿网盘分享链接。',
            'canonical' => null, 'robots' => 'noindex, follow',
            'ogType' => 'website', 'jsonld' => [seo_jsonld_website()], 'siteHeading' => false,
        ]);
    }

    /* ---------------- 举报（详情页表单 POST） ---------------- */

    public function report(): Response
    {
        csrf_check();
        $rid = (string) input('post.resource_id', '');
        $ok = false;
        $msg = '举报已提交，感谢反馈';
        if ($rid !== '' && rate_limit('report', 10, 3600)) {
            $rep = report_create($rid, (string) input('post.kind', 'invalid'), (string) input('post.note', ''));
            if (!empty($rep['switched'])) {
                $msg = '该链接已失效，已自动切换到备用来源';
            } elseif (!empty($rep['auto_invalid'])) {
                $msg = '感谢反馈，该资源已标记失效';
            }
            $ok = true;
        } elseif ($rid === '') {
            $msg = '参数缺失';
        } else {
            $msg = '举报太频繁，稍后再试';
        }
        flash($msg, $ok ? 'ok' : 'err');
        return redirect(seo_detail_path($rid));
    }

    /* ---------------- JSON 搜索接口 ---------------- */

    public function apiSearch(): Response
    {
        return json(repo_search([
            'q' => (string) input('get.q', ''),
            'type' => (string) input('get.type', ''),
            'provider' => (string) input('get.provider', ''),
        ], max(1, (int) input('get.page', 1)), cfg_get_int('search_page_size') ?: 20));
    }

    /* ---------------- OpenSearch 自动发现 ---------------- */

    public function opensearch(): Response
    {
        $site = seo_base();
        $name = (string) setting('site_name', (string) cfg('site_name'));
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<OpenSearchDescription xmlns="http://a9.com/-/spec/opensearch/1.1/">'
            . '<ShortName>' . seo_xml($name) . '</ShortName>'
            . '<Description>' . seo_xml($name . ' 网盘资源搜索') . '</Description>'
            . '<InputEncoding>UTF-8</InputEncoding>'
            . '<Url type="text/html" template="' . seo_xml($site . '/search?q={searchTerms}') . '"/>'
            . '</OpenSearchDescription>';
        return response($xml, 200, ['Content-Type' => 'application/opensearchdescription+xml; charset=utf-8']);
    }
}
