<?php
declare(strict_types=1);

namespace app\controller;

use app\service\FeedbackService;
use think\Response;

class Feedback extends Base
{
    public function index(string $id): Response
    {
        $id = preg_replace('/[^a-zA-Z0-9_-]/', '', $id) ?? '';
        $r = \think\facade\Db::name('resources')->field('id,title')->where('id', $id)->find();
        return $this->render('feedback', 'feedback', [
            'title' => '反馈资源问题',
            'path' => '/s/' . $id . '/feedback',
            'breadcrumb' => [
                ['label' => '首页', 'url' => '/'],
                ['label' => is_array($r) ? mb_substr((string) $r['title'], 0, 24) : '资源', 'url' => '/s/' . $id],
                ['label' => '反馈'],
            ],
        ], ['resource' => is_array($r) ? $r : ['id' => $id, 'title' => '资源']]);
    }

    public function report(): Response
    {
        return $this->doReport();
    }

    public function doReport(): Response
    {
        $svc = new FeedbackService();
        try {
            $svc->submit([
                'kind' => request()->post('kind', 'other'),
                'resource_id' => request()->post('resource_id', ''),
                'detail' => request()->post('detail', ''),
                'contact' => request()->post('contact', ''),
            ], ip_hash(client_ip()));
            return json(['ok' => true, 'msg' => '反馈已收到，感谢帮助改进。']);
        } catch (\Throwable $e) {
            return json(['ok' => false, 'msg' => $e->getMessage()]);
        }
    }
}
