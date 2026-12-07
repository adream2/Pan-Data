<?php
declare(strict_types=1);

namespace app\service;

/** 统计采集与报表。采集方法必须静默失败，绝不阻塞主流程。 */
class StatsService
{
    use SqlTrait;

    // ---------- 采集（请求链路调用） ----------

    public static function trackSearch(string $keyword, int $resultCnt, string $uaKind = '', string $ipHash = ''): void
    {
        try {
            $self = new self();
            if (!$self->enabled($uaKind, $ipHash)) return;
            $keyword = mb_substr(trim($keyword), 0, 100);
            if ($keyword === '') return;
            $self->exec(
                'INSERT INTO search_logs(keyword,result_cnt,ua_kind,ip_hash,created_at) VALUES(?,?,?,?,?)',
                [$keyword, $resultCnt, $uaKind ?: ua_kind(client_ua()), $ipHash ?: ip_hash(client_ip()), now_utc()]
            );
            $self->bumpDay('search', $keyword);
        } catch (\Throwable $e) {
            // 统计失败静默
        }
    }

    public static function trackView(string $resourceId, string $kind, string $uaKind = '', string $ipHash = ''): void
    {
        try {
            $self = new self();
            if (!$self->enabled($uaKind, $ipHash)) return;
            $self->exec(
                'INSERT INTO page_views(resource_id,kind,ip_hash,ua_kind,created_at) VALUES(?,?,?,?,?)',
                [$resourceId, $kind, $ipHash ?: ip_hash(client_ip()), $uaKind ?: ua_kind(client_ua()), now_utc()]
            );
            $self->bumpDay($kind === 'detail' ? 'detail' : $kind, $resourceId);
        } catch (\Throwable $e) {
        }
    }

    public static function trackTransfer(int $transferId, string $status): void
    {
        try {
            $self = new self();
            $metric = $status === 'success' ? 'transfer_active' : 'transfer_failed';
            $self->bumpDay($metric, (string) $transferId);
        } catch (\Throwable $e) {
        }
    }

    private function enabled(string $uaKind, string $ipHash): bool
    {
        if ((string) setting('stats.enabled', '1') !== '1') return false;
        if ($uaKind === '' ) $uaKind = ua_kind(client_ua());
        if ((string) setting('stats.exclude_bots', '1') === '1' && $uaKind !== 'human') return false;
        if ($ipHash === '') $ipHash = ip_hash(client_ip());
        if ((string) setting('stats.exclude_self', '1') === '1') {
            foreach (array_filter(array_map('trim', explode(',', (string) setting('stats.exclude_ips', '')))) as $ip) {
                if (ip_hash($ip) === $ipHash) return false;
            }
        }
        return true;
    }

    private function bumpDay(string $metric, string $refKey): void
    {
        $day = gmdate('Y-m-d');
        $this->exec(
            'INSERT INTO stats_daily(day,metric,ref_key,cnt) VALUES(?,?,?,1)
             ON CONFLICT(day,metric,ref_key) DO UPDATE SET cnt = cnt + 1',
            [$day, $metric, $refKey]
        );
    }

    // ---------- 报表（后台读取） ----------

    public function topKeywords(int $days = 7, int $limit = 20, bool $zeroOnly = false): array
    {
        $since = gmdate('Y-m-d', time() - max(1, $days) * 86400);
        $where = "metric = 'search' AND day >= ? AND ref_key != ''";
        if ($zeroOnly) $where .= " AND ref_key IN (SELECT keyword FROM search_logs GROUP BY keyword HAVING MAX(result_cnt)=0)";
        return $this->rows(
            "SELECT ref_key k, SUM(cnt) c FROM stats_daily WHERE $where
             GROUP BY ref_key ORDER BY c DESC LIMIT " . max(1, min(100, $limit)),
            [$since]
        );
    }

    public function topDetails(int $days = 7, int $limit = 20): array
    {
        $since = gmdate('Y-m-d', time() - max(1, $days) * 86400);
        return $this->rows(
            "SELECT sd.ref_key id, r.title, SUM(sd.cnt) c
             FROM stats_daily sd LEFT JOIN resources r ON r.id = sd.ref_key
             WHERE sd.metric = 'detail' AND sd.day >= ? AND sd.ref_key != ''
             GROUP BY sd.ref_key ORDER BY c DESC LIMIT " . max(1, min(100, $limit)),
            [$since]
        );
    }

    public function dailyTrend(int $days = 7, string $metric = 'search'): array
    {
        $since = gmdate('Y-m-d', time() - max(1, $days) * 86400);
        return $this->rows(
            'SELECT day, SUM(cnt) c FROM stats_daily WHERE metric = ? AND day >= ? GROUP BY day ORDER BY day',
            [$metric, $since]
        );
    }

    public function funnel(int $days = 7): array
    {
        $since = gmdate('Y-m-d', time() - max(1, $days) * 86400);
        $row = $this->one(
            "SELECT
               SUM(CASE WHEN metric='search' THEN cnt ELSE 0 END) search,
               SUM(CASE WHEN metric='detail' THEN cnt ELSE 0 END) detail,
               SUM(CASE WHEN metric='transfer_active' THEN cnt ELSE 0 END) success,
               SUM(CASE WHEN metric='share_click' THEN cnt ELSE 0 END) share
             FROM stats_daily WHERE day >= ?",
            [$since]
        ) ?: [];
        // 无感拉新漏斗：搜索 → 详情页 → 生成拉新链接 → 点击分享链接
        return array_map('intval', array_intersect_key($row, array_flip(['search', 'detail', 'success', 'share'])));
    }

    public function accountHealth(int $days = 7): array
    {
        return $this->rows(
            'SELECT a.id, a.label, a.weight, a.daily_limit, a.used_today, a.status,
                    (SELECT COUNT(*) FROM transfers t WHERE t.account_id = a.id AND t.status = "success") ok,
                    (SELECT COUNT(*) FROM transfers t WHERE t.account_id = a.id AND t.status = "failed") bad
             FROM pan_accounts a ORDER BY a.weight DESC LIMIT 50'
        );
    }

    public function referrers(int $days = 7): array
    {
        // 明细不存 referrer，暂以频道维度近似，避免新增字段
        $since = gmdate('Y-m-d', time() - max(1, $days) * 86400);
        return $this->rows(
            "SELECT r.channel k, SUM(sd.cnt) c FROM stats_daily sd
             JOIN resources r ON r.id = sd.ref_key
             WHERE sd.metric='detail' AND sd.day >= ? AND r.channel != ''
             GROUP BY r.channel ORDER BY c DESC LIMIT 20",
            [$since]
        );
    }

    /** 明细聚合进 stats_daily，按天幂等覆盖 */
    public function aggregate(int $days = 1): array
    {
        $since = gmdate('Y-m-d', time() - max(1, $days) * 86400) . ' 00:00:00';
        $this->exec(
            'INSERT INTO stats_daily(day,metric,ref_key,cnt)
             SELECT substr(created_at,1,10), "search", keyword, COUNT(*)
             FROM search_logs WHERE created_at >= ? GROUP BY 1,2,3
             ON CONFLICT(day,metric,ref_key) DO UPDATE SET cnt = excluded.cnt',
            [$since]
        );
        $this->exec(
            'INSERT INTO stats_daily(day,metric,ref_key,cnt)
             SELECT substr(created_at,1,10), kind, resource_id, COUNT(*)
             FROM page_views WHERE created_at >= ? GROUP BY 1,2,3
             ON CONFLICT(day,metric,ref_key) DO UPDATE SET cnt = excluded.cnt',
            [$since]
        );
        return ['ok' => true, 'since' => $since];
    }

    /** 首页 hero 展示的站点概况：今日新增/更新、已核验、资源总量（均不含隐藏资源） */
    public static function resourceOverview(): array
    {
        try {
            $self = new self();
            $today = gmdate('Y-m-d');
            $row = $self->one(
                "SELECT
                   SUM(CASE WHEN posted_at >= ? THEN 1 ELSE 0 END) AS today_new,
                   SUM(CASE WHEN updated_at >= ? AND (posted_at IS NULL OR posted_at < ?) THEN 1 ELSE 0 END) AS today_updated,
                   SUM(CASE WHEN checked_at IS NOT NULL THEN 1 ELSE 0 END) AS verified,
                   COUNT(*) AS total
                 FROM resources WHERE hidden = 0",
                [$today, $today, $today]
            ) ?? [];
            return [
                'today_new' => (int) ($row['today_new'] ?? 0),
                'today_updated' => (int) ($row['today_updated'] ?? 0),
                'verified' => (int) ($row['verified'] ?? 0),
                'total' => (int) ($row['total'] ?? 0),
            ];
        } catch (\Throwable $e) {
            return ['today_new' => 0, 'today_updated' => 0, 'verified' => 0, 'total' => 0];
        }
    }

    public function prune(): int
    {
        $days = max(7, (int) setting('stats.retention_days', '90'));
        $before = gmdate('Y-m-d\TH:i:s\Z', time() - $days * 86400);
        $n = $this->exec('DELETE FROM search_logs WHERE created_at < ?', [$before]);
        $n += $this->exec('DELETE FROM page_views WHERE created_at < ?', [$before]);
        $n += $this->exec('DELETE FROM rate_counters WHERE window < ?', [gmdate('Y-m-d', time() - 2 * 86400)]);
        return $n;
    }
}
