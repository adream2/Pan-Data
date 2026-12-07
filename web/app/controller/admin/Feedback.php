<?php
declare(strict_types=1);

namespace app\controller\admin;

use app\service\FeedbackService;
use app\service\SqlTrait;
use think\Response;

class Feedback extends AdminBase
{
    use SqlTrait;

    protected string $navKey = 'feedback';

    public function index(): Response
    {
        $status = (string) request()->get('status', 'open');
        $page = max(1, (int) request()->get('page', 1));
        $per = 20;
        $where = $status !== '' ? 'WHERE f.status = ?' : '';
        $bind = $status !== '' ? [$status] : [];
        $total = (int) $this->one("SELECT COUNT(*) c FROM feedback f $where", $bind)['c'];
        $rows = $this->rows(
            "SELECT f.*, r.title FROM feedback f LEFT JOIN resources r ON r.id = f.resource_id
             $where ORDER BY f.id DESC LIMIT $per OFFSET " . (($page - 1) * $per),
            $bind
        );
        $counts = [];
        foreach ($this->rows('SELECT status, COUNT(*) c FROM feedback GROUP BY status') as $r) $counts[$r['status']] = (int) $r['c'];
        return $this->render('admin/feedback', '反馈处理', [
            'rows' => $rows, 'status' => $status, 'counts' => $counts,
            'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $per)),
        ]);
    }

    public function process(): Response
    {
        return $this->change('process', '处理中');
    }

    public function resolve(): Response
    {
        return $this->change('resolve', '已解决');
    }

    public function ignore(): Response
    {
        return $this->change('ignore', '已忽略');
    }

    private function change(string $method, string $label): Response
    {
        $id = (int) request()->post('id', 0);
        $note = mb_substr(trim((string) request()->post('note', '')), 0, 300);
        if ($id <= 0) return $this->fail('无效记录');
        $svc = new FeedbackService();
        $svc->$method($id, $this->adminId(), $note);
        $this->audit('feedback', "{$label}反馈 #{$id}");
        return $this->ok();
    }
}
