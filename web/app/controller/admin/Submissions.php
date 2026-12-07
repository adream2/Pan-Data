<?php
declare(strict_types=1);

namespace app\controller\admin;

use think\facade\View;
use think\Response;

/** 投稿审核：三档模式语义 + 单条/批量处理 */
class Submissions extends AdminBase
{
    public function index(): Response
    {
        $this->guard();
        $mode = cfg_get('review_mode');
        $pending = sdb()->query('SELECT * FROM submissions WHERE status = \'pending\' ORDER BY id DESC LIMIT 200')->fetchAll();
        $riskMap = ['low' => 'success', 'medium' => 'warning', 'high' => 'danger', 'blocked' => 'dark'];
        $rows = [];
        foreach ($pending as $sub) {
            $mod = mod_check((string) $sub['title'], (string) ($sub['note'] ?? ''));
            $sub['risk'] = $mod['level'];
            $sub['reasons'] = implode('；', $mod['reasons']);
            $sub['riskCls'] = $riskMap[$mod['level']] ?? 'secondary';
            $rows[] = $sub;
        }
        return $this->layout('submissions', [
            'rows' => $rows, 'mode' => $mode,
            'modeLabel' => ['all' => '全部人工审核', 'low_auto' => '低风险自动通过', 'none' => '免审'][$mode] ?? $mode,
        ], '投稿审核');
    }

    public function act(): Response
    {
        $this->guard();
        csrf_check();
        $action = (string) input('post.action', '');

        if ($action === 'review') {
            $id = (int) input('post.id', 0);
            $decision = (string) input('post.decision', 'reject');
            $stmt = sdb()->prepare('SELECT * FROM submissions WHERE id = ? AND status = \'pending\'');
            $stmt->execute([$id]);
            $sub = $stmt->fetch();
            if (!$sub) {
                flash('投稿不存在或已处理', 'err');
                return $this->go('/admin/submissions');
            }
            if ($decision === 'approve') {
                $this->approveOne($sub);
                flash('已通过并入库');
            } else {
                sdb()->prepare('UPDATE submissions SET status = ?, reviewed_at = ?, reject_reason = ? WHERE id = ?')
                    ->execute(['rejected', now_iso(), trim((string) input('post.reason', '')), $id]);
                flash('已拒绝');
            }
        } elseif ($action === 'review_bulk') {
            $ids = array_filter(array_map('intval', (array) input('post.ids/a', [])));
            $decision = (string) input('post.decision', '');
            $n = 0;
            if ($ids !== [] && in_array($decision, ['approve', 'reject'], true)) {
                $place = implode(',', array_fill(0, count($ids), '?'));
                $stmtB = sdb()->prepare('SELECT * FROM submissions WHERE id IN (' . $place . ") AND status = 'pending'");
                $stmtB->execute(array_values($ids));
                foreach ($stmtB->fetchAll() as $sub) {
                    if ($decision === 'approve') {
                        $this->approveOne($sub);
                    } else {
                        sdb()->prepare("UPDATE submissions SET status = 'rejected', reviewed_at = ? WHERE id = ?")
                            ->execute([now_iso(), $sub['id']]);
                    }
                    $n++;
                }
            }
            flash($n > 0 ? "已批量处理 {$n} 条" : '没有选中待审投稿');
        }
        return $this->go('/admin/submissions');
    }

    private function approveOne(array $sub): void
    {
        $provider = mod_provider_of((string) $sub['share_url']) ?? 'unknown';
        $rid = 's' . substr(sha1((string) $sub['share_url']), 0, 15);
        repo_upsert([
            'id' => $rid,
            'title' => (string) $sub['title'],
            'core_title' => (string) $sub['title'],
            'type' => mod_type_guess((string) $sub['title']),
            'provider' => $provider,
            'share_url' => (string) $sub['share_url'],
            'pwd' => $sub['pwd'],
            'status' => 'unchecked',
            'channel' => 'submission',
            'desc' => (string) ($sub['note'] ?? ''),
            'posted_at' => now_iso(),
        ], 'submit');
        sdb()->prepare("UPDATE submissions SET status = 'approved', reviewed_at = ?, resource_id = ? WHERE id = ?")
            ->execute([now_iso(), $rid, $sub['id']]);
    }
}
