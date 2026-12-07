<?php
declare(strict_types=1);

namespace app\controller\admin;

use app\service\SqlTrait;
use app\service\SubmitService;
use think\Response;

class Submit extends AdminBase
{
    use SqlTrait;

    protected string $navKey = 'submit';

    public function index(): Response
    {
        $status = (string) request()->get('status', 'pending');
        $page = max(1, (int) request()->get('page', 1));
        $per = 20;
        $where = $status !== '' ? 'WHERE status = ?' : '';
        $bind = $status !== '' ? [$status] : [];
        $total = (int) $this->one("SELECT COUNT(*) c FROM submissions $where", $bind)['c'];
        $rows = $this->rows(
            "SELECT * FROM submissions $where ORDER BY id DESC LIMIT $per OFFSET " . (($page - 1) * $per),
            $bind
        );
        $counts = [];
        foreach ($this->rows('SELECT status, COUNT(*) c FROM submissions GROUP BY status') as $r) $counts[$r['status']] = (int) $r['c'];
        return $this->render('admin/submit', '投稿审核', [
            'rows' => $rows,
            'status' => $status,
            'counts' => $counts,
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / $per)),
        ]);
    }

    public function approve(): Response
    {
        $ids = $this->postIds();
        if ($ids === []) return $this->fail('未选择投稿');
        $svc = new SubmitService();
        $ok = 0;
        foreach ($ids as $id) {
            try { if ($svc->approve($id, $this->adminId()) !== null) $ok++; } catch (\Throwable $e) {}
        }
        $this->audit('submit', "审核通过投稿 {$ok} 条");
        return $this->ok(['approved' => $ok]);
    }

    public function reject(): Response
    {
        $ids = $this->postIds();
        if ($ids === []) return $this->fail('未选择投稿');
        $note = mb_substr(trim((string) request()->post('note', '')), 0, 300);
        $svc = new SubmitService();
        foreach ($ids as $id) $svc->reject($id, $this->adminId(), $note);
        $this->audit('submit', '拒绝投稿 ' . count($ids) . ' 条');
        return $this->ok(['rejected' => count($ids)]);
    }

    public function batchDelete(): Response
    {
        $ids = $this->postIds();
        if ($ids === []) return $this->fail('未选择投稿');
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $this->exec("DELETE FROM submissions WHERE id IN ($ph)", $ids);
        $this->audit('submit', '删除投稿 ' . count($ids) . ' 条');
        return $this->ok();
    }

    /** 敏感词维护 */
    public function words(): Response
    {
        $rows = $this->rows('SELECT * FROM sensitive_words ORDER BY id DESC LIMIT 300');
        return $this->render('admin/words', '敏感词', ['rows' => $rows]);
    }

    public function wordAdd(): Response
    {
        $word = mb_substr(trim((string) request()->post('word', '')), 0, 60);
        $grp = mb_substr(trim((string) request()->post('grp', 'default')), 0, 40);
        if ($word === '') return $this->fail('词不能为空');
        $this->exec('INSERT OR IGNORE INTO sensitive_words(word,grp,enabled,created_at) VALUES(?,?,1,?)', [$word, $grp, now_utc()]);
        $this->audit('submit', '新增敏感词');
        return $this->ok();
    }

    public function wordDelete(): Response
    {
        $id = (int) request()->post('id', 0);
        $this->exec('DELETE FROM sensitive_words WHERE id = ?', [$id]);
        $this->audit('submit', '删除敏感词');
        return $this->ok();
    }

    private function postIds(): array
    {
        $raw = request()->post('ids', '');
        if (is_array($raw)) $ids = $raw;
        else $ids = array_filter(array_map('intval', explode(',', (string) $raw)));
        return array_values(array_slice(array_unique($ids), 0, 200));
    }
}
