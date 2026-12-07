<?php
declare(strict_types=1);

namespace app\service;

/** 前台反馈：失效/违规/信息错误/其他，含自动失效与自动换源。 */
class FeedbackService
{
    use SqlTrait;

    private const KINDS = ['invalid', 'illegal', 'wrong_info', 'other'];

    public function submit(array $input, string $ipHash): int
    {
        $kind = (string) ($input['kind'] ?? 'other');
        if (!in_array($kind, self::KINDS, true)) throw new \RuntimeException('反馈类型无效');
        $resourceId = trim((string) ($input['resource_id'] ?? ''));
        if ($resourceId === '' || strlen($resourceId) > 40) throw new \RuntimeException('资源标识无效');
        $detail = mb_substr(trim((string) ($input['detail'] ?? '')), 0, 500);
        $contact = mb_substr(trim((string) ($input['contact'] ?? '')), 0, 200);

        // 防刷：同 IP + 同资源 + 同类型 1 小时内不重复
        $since = gmdate('Y-m-d\TH:i:s\Z', time() - 3600);
        $exists = $this->one(
            'SELECT id FROM feedback WHERE ip_hash=? AND resource_id=? AND kind=? AND created_at>=? LIMIT 1',
            [$ipHash, $resourceId, $kind, $since]
        );
        if ($exists) throw new \RuntimeException('已收到反馈，请勿重复提交');

        $now = now_utc();
        $this->exec(
            'INSERT INTO feedback(kind,resource_id,detail,contact,status,ip_hash,created_at,updated_at)
             VALUES(?,?,?,?,"open",?,?,?)',
            [$kind, $resourceId, $detail, $contact, $ipHash, $now, $now]
        );
        $id = (int) $this->pdo()->lastInsertId();
        if ($kind === 'invalid') $this->autoInvalid($resourceId, $ipHash);
        return $id;
    }

    /** 举报自动失效 + 自动换源 */
    private function autoInvalid(string $resourceId, string $ipHash): void
    {
        $threshold = (int) setting('review.report_auto_invalid', '2');
        if ($threshold <= 0) return;
        $n = (int) $this->one(
            'SELECT COUNT(DISTINCT ip_hash) c FROM feedback
             WHERE resource_id=? AND kind="invalid" AND status IN ("open","processing","resolved")',
            [$resourceId]
        )['c'];
        if ($n < $threshold) return;
        $r = $this->one('SELECT * FROM resources WHERE id = ?', [$resourceId]);
        if (!$r || $r['status'] === 'invalid') return;

        $newUrl = ''; $newPwd = null; $newProvider = '';
        if ((string) setting('review.report_auto_switch', '1') === '1') {
            $mirrors = json_decode((string) ($r['mirrors_json'] ?? '[]'), true);
            if (is_array($mirrors)) {
                foreach ($mirrors as $m) {
                    if (!is_array($m) || ($m['status'] ?? '') === 'invalid') continue;
                    $u = trim((string) ($m['share_url'] ?? ''));
                    if ($u !== '' && preg_match('#^https?://#i', $u)) {
                        $newUrl = $u;
                        $newPwd = $m['pwd'] ?? null;
                        $newProvider = (string) ($m['provider'] ?? 'unknown');
                        break;
                    }
                }
            }
        }
        if ($newUrl !== '') {
            $this->exec(
                'UPDATE resources SET share_url=?, pwd=?, provider=?, status="unchecked",
                 checked_at=NULL, updated_at=? WHERE id=?',
                [$newUrl, $newPwd, $newProvider, now_utc(), $resourceId]
            );
            $this->log('换源：' . $resourceId . ' 由 ' . provider_label((string) $r['provider']) .
                ' 切换至 ' . provider_label($newProvider), $ipHash);
        } else {
            $this->exec('UPDATE resources SET status="invalid", updated_at=? WHERE id=?', [now_utc(), $resourceId]);
            $this->log('自动标记失效：' . $resourceId, $ipHash);
        }
    }

    private function log(string $msg, string $ipHash): void
    {
        $this->exec(
            'INSERT INTO logs(kind,ok,message,ip_hash,created_at) VALUES("feedback",1,?,?,?)',
            [$msg, $ipHash, now_utc()]
        );
    }

    public function process(int $id, int $adminId, string $note): void
    {
        $this->setStatus($id, 'processing', $adminId, $note);
    }

    public function resolve(int $id, int $adminId, string $note): void
    {
        $this->setStatus($id, 'resolved', $adminId, $note);
    }

    public function ignore(int $id, int $adminId, string $note): void
    {
        $this->setStatus($id, 'ignored', $adminId, $note);
    }

    private function setStatus(int $id, string $status, int $adminId, string $note): void
    {
        $this->exec(
            'UPDATE feedback SET status=?, handle_note=?, handled_by=?, handled_at=?, updated_at=? WHERE id=?',
            [$status, mb_substr($note, 0, 500), $adminId, now_utc(), now_utc(), $id]
        );
    }

    public function openCount(): int
    {
        return (int) $this->pdo()->query("SELECT COUNT(*) FROM feedback WHERE status='open'")->fetchColumn();
    }
}
