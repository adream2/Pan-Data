<?php
declare(strict_types=1);

namespace app\service;

/** 前台投稿：校验、去重、限流、审核模式。 */
class SubmitService
{
    use SqlTrait;

    public function submit(array $input, string $ipHash): int
    {
        if ((string) setting('submit.submit_open', '1') !== '1') {
            throw new \RuntimeException('投稿暂未开放');
        }
        // honey-pot：机器人填了隐藏字段直接拒绝
        if (trim((string) ($input['website'] ?? '')) !== '') {
            throw new \RuntimeException('提交失败');
        }
        $title = mb_substr(trim((string) ($input['title'] ?? '')), 0, 200);
        $url = trim((string) ($input['share_url'] ?? ''));
        if ($title === '') throw new \RuntimeException('请填写标题');
        if (!preg_match('#^https?://[^\s]{6,500}$#i', $url)) throw new \RuntimeException('分享链接格式不正确');
        $pwd = mb_substr(trim((string) ($input['pwd'] ?? '')), 0, 40);
        $type = (string) ($input['type'] ?? 'other');
        if (!in_array($type, ['movie', 'duanju', 'course', 'ebook', 'software', 'music', 'game', 'other'], true)) {
            $type = 'other';
        }
        $category = mb_substr(trim((string) ($input['category'] ?? '')), 0, 80);
        $note = mb_substr(trim((string) ($input['note'] ?? '')), 0, 500);
        $provider = self::detectProvider($url);

        // 单 IP 每日上限
        $limit = max(1, (int) setting('limit.submit_daily', '5'));
        $window = gmdate('Y-m-d');
        $used = (int) ($this->one(
            'SELECT cnt FROM rate_counters WHERE scope="ip" AND scope_key=? AND window=? AND action="submit"',
            [$ipHash, $window]
        )['cnt'] ?? 0);
        if ($used >= $limit) throw new \RuntimeException('今日投稿次数已用完，请明天再来');
        $this->exec(
            'INSERT INTO rate_counters(scope,scope_key,window,action,cnt,updated_at) VALUES("ip",?,?,"submit",1,?)
             ON CONFLICT(scope,scope_key,window,action) DO UPDATE SET cnt=cnt+1, updated_at=excluded.updated_at',
            [$ipHash, $window, now_utc()]
        );

        // 去重：已提交或已收录
        $dup = $this->one(
            'SELECT id FROM submissions WHERE share_url = ? LIMIT 1', [$url]
        ) ?? $this->one('SELECT id FROM resources WHERE share_url = ? LIMIT 1', [$url]);
        if ($dup) {
            $this->exec(
                'INSERT INTO submissions(title,share_url,pwd,provider,type,category,note,status,ip_hash,created_at,updated_at)
                 VALUES(?,?,?,?,?,?,?,"duplicate",?,?,?)',
                [$title, $url, $pwd, $provider, $type, $category, $note, $ipHash, now_utc(), now_utc()]
            );
            return (int) $this->pdo()->lastInsertId();
        }

        $status = $this->autoStatus($title, $note, $type);
        $this->exec(
            'INSERT INTO submissions(title,share_url,pwd,provider,type,category,note,status,ip_hash,created_at,updated_at)
             VALUES(?,?,?,?,?,?,?,?,?,?,?)',
            [$title, $url, $pwd, $provider, $type, $category, $note, $status, $ipHash, now_utc(), now_utc()]
        );
        $id = (int) $this->pdo()->lastInsertId();
        if ($status === 'approved') {
            $this->approve($id, 0);
        }
        return $id;
    }

    /** 审核模式判定：all 人工 / low_auto 低风险免审 / none 全免审 */
    private function autoStatus(string $title, string $note, string $type): string
    {
        $mode = (string) setting('review.review_mode', 'all');
        if ($mode === 'none') return 'approved';
        if ($mode !== 'low_auto') return 'pending';
        $low = array_filter(array_map('trim', explode(',', (string) setting('review.review_low_auto_targets', ''))));
        if (!in_array($type, $low, true)) return 'pending';
        if ($this->hasSensitive($title . ' ' . $note)) return 'pending';
        return 'approved';
    }

    public function hasSensitive(string $text): bool
    {
        foreach ($this->rows('SELECT word FROM sensitive_words WHERE enabled = 1') as $w) {
            $word = trim((string) $w['word']);
            if ($word !== '' && mb_strpos($text, $word) !== false) return true;
        }
        return false;
    }

    public static function detectProvider(string $url): string
    {
        $h = strtolower((string) parse_url($url, PHP_URL_HOST));
        return match (true) {
            str_contains($h, 'quark.cn') => 'quark',
            str_contains($h, 'baidu.com') => 'baidu',
            str_contains($h, 'aliyundrive.com') || str_contains($h, 'alipan.com') => 'aliyun',
            str_contains($h, 'xunlei.com') => 'xunlei',
            str_contains($h, 'uc.cn') => 'uc',
            str_contains($h, '123pan.com') || str_contains($h, '123684.com') => '123pan',
            str_contains($h, '115.com') => '115',
            str_contains($h, 'lanzou') => 'lanzou',
            default => 'unknown',
        };
    }

    /** 审核通过：生成资源 id 入库，返回 resource_id */
    public function approve(int $id, int $adminId): ?string
    {
        $s = $this->one('SELECT * FROM submissions WHERE id = ?', [$id]);
        if (!$s) return null;
        if ($s['status'] === 'approved' && $s['resource_id']) return (string) $s['resource_id'];
        $rid = substr(sha1((string) $s['share_url']), 0, 12);
        $now = now_utc();
        $this->exec(
            'INSERT OR REPLACE INTO resources(id,title,core_title,type,provider,share_url,pwd,status,
             sources,mirrors_json,origin,hidden,created_at,updated_at)
             VALUES(?,?,?,?,?,?,?,"unchecked",1,"[]","submit",0,?,?)',
            [$rid, $s['title'], $s['title'], $s['type'], $s['provider'], $s['share_url'], $s['pwd'], $now, $now]
        );
        $this->exec(
            'UPDATE submissions SET status="approved", resource_id=?, reviewed_by=?, reviewed_at=?, updated_at=? WHERE id=?',
            [$rid, $adminId, $now, $now, $id]
        );
        return $rid;
    }

    public function reject(int $id, int $adminId, string $note): void
    {
        $this->exec(
            'UPDATE submissions SET status="rejected", review_note=?, reviewed_by=?, reviewed_at=?, updated_at=? WHERE id=?',
            [mb_substr($note, 0, 300), $adminId, now_utc(), now_utc(), $id]
        );
    }

    public function pendingCount(): int
    {
        return (int) $this->pdo()->query("SELECT COUNT(*) FROM submissions WHERE status='pending'")->fetchColumn();
    }
}
