<?php
declare(strict_types=1);

namespace app\controller;

use app\service\FeedbackService;
use app\service\SearchService;
use app\service\StatsService;
use think\Response;

class Api
{
    public function suggest(): Response
    {
        $q = trim((string) request()->get('q', ''));
        return json(['ok' => true, 'items' => (new SearchService())->suggest($q, 8)]);
    }

    /** OpenSearch 用：返回 JSON 结果 */
    public function search(): Response
    {
        $q = trim((string) request()->get('q', ''));
        $r = (new SearchService())->search(['q' => $q], 1, 20);
        return json([
            'ok' => true, 'keyword' => $q, 'total' => $r['total'],
            'items' => array_map(static fn($x) => [
                'id' => $x['id'], 'title' => $x['title'], 'url' => '/s/' . $x['id'],
                'provider' => $x['provider'], 'pwd' => $x['pwd'],
            ], $r['items']),
        ]);
    }

    public function feedback(): Response
    {
        try {
            (new FeedbackService())->submit([
                'kind' => request()->post('kind', 'other'),
                'resource_id' => request()->post('resource_id', ''),
                'detail' => request()->post('detail', ''),
                'contact' => request()->post('contact', ''),
            ], ip_hash(client_ip()));
            return json(['ok' => true, 'msg' => '反馈已收到']);
        } catch (\Throwable $e) {
            return json(['ok' => false, 'msg' => $e->getMessage()]);
        }
    }

    /** 轻量埋点：转存点击 / 分享点击 */
    public function track(): Response
    {
        $kind = (string) request()->post('kind', '');
        $rid = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) request()->post('resource_id', '')) ?? '';
        if ($kind === 'share_click' && $rid !== '') {
            StatsService::trackView($rid, $kind, ua_kind(client_ua()), ip_hash(client_ip()));
        }
        return json(['ok' => true]);
    }

}
