<?php
declare(strict_types=1);

namespace app\controller\admin;

use think\facade\View;
use think\Response;

/** 举报处理：按资源汇总队列 + 标失效/自动换源 + 重排 + 忽略（逻辑平移 admin_extra_actions） */
class Reports extends AdminBase
{
    public function index(): Response
    {
        $this->guard();
        return $this->layout('reports', [
            'queue' => health_review_queue(50),
        ], '举报处理');
    }

    public function act(): Response
    {
        $this->guard();
        csrf_check();
        $action = (string) input('post.action', '');
        $rid = (string) input('post.resource_id', '');

        if ($action === 'report_invalidate' && $rid !== '') {
            sdb()->prepare("UPDATE resources SET status = 'invalid', checked_at = ?, updated_at = ? WHERE id = ?")
                ->execute([now_iso(), now_iso(), $rid]);
            sdb()->prepare("UPDATE reports SET status = 'resolved' WHERE resource_id = ? AND status = 'open'")
                ->execute([$rid]);
            $switched = health_promote_mirror($rid);
            flash($switched ? '已标记失效，并切换到备用来源' : '已标记失效');
        } elseif ($action === 'report_requeue' && $rid !== '') {
            health_requeue($rid);
            sdb()->prepare("UPDATE reports SET status = 'resolved' WHERE resource_id = ? AND status = 'open'")
                ->execute([$rid]);
            flash('已重新排队，等下次巡检复核');
        } elseif ($action === 'report_ignore_all' && $rid !== '') {
            sdb()->prepare("UPDATE reports SET status = 'rejected' WHERE resource_id = ? AND status = 'open'")
                ->execute([$rid]);
            flash('已忽略该资源的全部待处理举报');
        } elseif ($action === 'report_handle') {
            $status = (string) input('post.status', 'rejected') === 'resolved' ? 'resolved' : 'rejected';
            sdb()->prepare('UPDATE reports SET status = ? WHERE id = ?')
                ->execute([$status, (int) input('post.id', 0)]);
            flash($status === 'resolved' ? '已处理' : '已忽略该举报');
        }
        return $this->go('/admin/reports');
    }
}
