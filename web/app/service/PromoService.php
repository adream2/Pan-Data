<?php
declare(strict_types=1);

namespace app\service;

/**
 * 无感拉新选品：把资源加入转存队列，worker 成功后回填链接到资源表。
 * 三种选品方式：手动 ID / 关键词匹配 / 热度 Top N（可叠加关键词与敏感词过滤）。
 */
class PromoService
{
    use SqlTrait;

    private PromoLinkService $links;

    public function __construct()
    {
        $this->links = new PromoLinkService();
    }

    /**
     * 手动选品：按资源 ID 入队。
     * 过滤：不存在/隐藏/已过期前曾拉新（避免重复消耗额度）。
     * @return array{added:int, skipped:int, ids:array}
     */
    public function enqueueManual(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map(static function ($v) {
            $v = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $v);
            return $v;
        }, $ids))));
        if ($ids === []) return ['added' => 0, 'skipped' => 0, 'ids' => []];

        $ph = implode(',', array_fill(0, count($ids), '?'));
        $rows = $this->rows(
            "SELECT id, title, provider, mirrors_json, promo_used, promo_share_expires
             FROM resources WHERE id IN ($ph) AND hidden = 0",
            $ids
        );
        $activeIds = $this->links->activeIds($ids);
        $added = []; $skipped = 0;

        foreach ($rows as $r) {
            if (!$this->hasQuark($r)) { $skipped++; continue; }          // 仅夸克可转存
            if (in_array($r['id'], $activeIds, true)) { $skipped++; continue; } // 已有有效链接
            if ($this->enqueueOne((string) $r['id'])) $added[] = $r['id'];
            else $skipped++;
        }
        return ['added' => count($added), 'skipped' => $skipped, 'ids' => $added];
    }

    /**
     * 热度自动选品：近 N 天详情页访问 Top N。
     * 可选关键词匹配标题；敏感词命中直接跳过；已有有效链接跳过。
     */
    public function enqueueByHeat(int $days = 7, int $limit = 20, string $keyword = ''): array
    {
        $days = max(1, min(90, $days));
        $limit = max(1, min(200, $limit));
        $since = gmdate('Y-m-d', time() - $days * 86400);

        $sql = "SELECT r.id, r.title, r.provider, r.mirrors_json, r.promo_share_expires, SUM(sd.cnt) heat
                FROM stats_daily sd JOIN resources r ON r.id = sd.ref_key
                WHERE sd.metric = 'detail' AND sd.day >= ? AND sd.ref_key != '' AND r.hidden = 0";
        $bind = [$since];
        if ($keyword !== '') {
            $sql .= ' AND (r.title LIKE ? OR r.core_title LIKE ?)';
            $like = '%' . $keyword . '%';
            $bind[] = $like; $bind[] = $like;
        }
        $sql .= ' GROUP BY r.id ORDER BY heat DESC LIMIT ' . $limit;
        return $this->enqueueRows($this->rows($sql, $bind));
    }

    /** 关键词匹配选品：按标题/别名匹配，取最近更新的 N 条 */
    public function enqueueByKeyword(string $keyword, int $limit = 20): array
    {
        $keyword = trim($keyword);
        if ($keyword === '') return ['added' => 0, 'skipped' => 0, 'ids' => []];
        $limit = max(1, min(200, $limit));
        $like = '%' . $keyword . '%';
        $rows = $this->rows(
            "SELECT id, title, provider, mirrors_json, promo_share_expires
             FROM resources WHERE hidden = 0 AND (title LIKE ? OR core_title LIKE ?)
             ORDER BY posted_at DESC, updated_at DESC LIMIT " . $limit,
            [$like, $like]
        );
        return $this->enqueueRows($rows);
    }

    /** 队列概览 */
    public function queueStats(): array
    {
        $rows = $this->rows('SELECT status, COUNT(*) c FROM transfers GROUP BY status');
        $out = ['pending' => 0, 'processing' => 0, 'active' => 0, 'failed' => 0];
        foreach ($rows as $r) $out[$r['status']] = (int) $r['c'];
        $out['links'] = $this->links->stats();
        return $out;
    }

    // ---------------------------------------------------------------------

    private function enqueueRows(array $rows): array
    {
        $ids = array_column($rows, 'id');
        $activeIds = $this->links->activeIds($ids);
        $added = []; $skipped = 0;

        foreach ($rows as $r) {
            if (!$this->hasQuark($r)) { $skipped++; continue; }
            if (in_array($r['id'], $activeIds, true)) { $skipped++; continue; }
            if ($this->isSensitive((string) $r['title'])) { $skipped++; continue; }
            if ($this->enqueueOne((string) $r['id'])) $added[] = $r['id'];
            else $skipped++;
        }
        return ['added' => count($added), 'skipped' => $skipped, 'ids' => $added];
    }

    private function enqueueOne(string $resourceId): bool
    {
        try {
            (new TransferService())->enqueue($resourceId);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function hasQuark(array $r): bool
    {
        if (($r['provider'] ?? '') === 'quark') return true;
        $mirrors = json_decode((string) ($r['mirrors_json'] ?? '[]'), true);
        if (!is_array($mirrors)) return false;
        foreach ($mirrors as $m) {
            if (is_array($m) && ($m['provider'] ?? '') === 'quark' && !empty($m['share_url'])) return true;
        }
        return false;
    }

    /** 敏感词命中（标题含任一启用敏感词则跳过） */
    private function isSensitive(string $text): bool
    {
        if ($text === '') return false;
        foreach ($this->rows('SELECT word FROM sensitive_words WHERE enabled = 1') as $w) {
            $word = trim((string) $w['word']);
            if ($word !== '' && mb_strpos($text, $word) !== false) return true;
        }
        return false;
    }
}
