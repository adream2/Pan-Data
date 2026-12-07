<?php
declare(strict_types=1);

namespace app\controller;

use app\service\SubmitService;
use think\Response;

class Submit extends Base
{
    public function index(): Response
    {
        if ((string) setting('submit.submit_open', '1') !== '1') {
            return $this->render('static', 'page', [
                'title' => '投稿暂未开放', 'path' => '/submit',
                'breadcrumb' => [['label' => '首页', 'url' => '/'], ['label' => '投稿']],
            ], ['pageTitle' => '投稿暂未开放', 'body' => '当前站点暂不接受用户投稿，请稍后再试。']);
        }
        return $this->render('submit', 'submit', [
            'title' => '投稿资源', 'path' => '/submit',
            'breadcrumb' => [['label' => '首页', 'url' => '/'], ['label' => '投稿']],
        ]);
    }

    public function doSubmit(): Response
    {
        $svc = new SubmitService();
        try {
            $id = $svc->submit([
                'title' => request()->post('title', ''),
                'share_url' => request()->post('share_url', ''),
                'pwd' => request()->post('pwd', ''),
                'type' => request()->post('type', 'other'),
                'note' => request()->post('note', ''),
                'website' => request()->post('website', ''),
            ], ip_hash(client_ip()));
            $row = \think\facade\Db::name('submissions')->field('status,review_note')->where('id', $id)->find();
            $status = is_array($row) ? (string) $row['status'] : 'pending';
            return json([
                'ok' => true,
                'status' => $status,
                'msg' => match ($status) {
                    'duplicate' => '该资源已收录，感谢反馈。',
                    'approved' => '投稿已通过并收录，感谢贡献。',
                    default => '投稿已收到，审核通过后会展示。',
                },
            ]);
        } catch (\Throwable $e) {
            return json(['ok' => false, 'msg' => $e->getMessage()]);
        }
    }
}
