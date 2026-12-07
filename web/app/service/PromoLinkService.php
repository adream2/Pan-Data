<?php
declare(strict_types=1);

namespace app\service;

/**
 * 无感拉新链接管理：
 * - 幂等迁移给 resources 加 promo_* 列（兼容已装库）
 * - 读取资源当前有效的拉新链接（过期自动视为无）
 * - worker 成功后回填；过期回退由展示层判断，不改数据
 */
class PromoLinkService
{
    use SqlTrait;

    public function __construct()
    {
        $this->ensureSchema();
    }

    /** 兼容旧库：补 4 列 + 索引 */
    private function ensureSchema(): void
    {
        $cols = array_column($this->rows('PRAGMA table_info(resources)'), 'name');
        $add = [
            'promo_share_url' => "ALTER TABLE resources ADD COLUMN promo_share_url TEXT NOT NULL DEFAULT ''",
            'promo_share_passcode' => "ALTER TABLE resources ADD COLUMN promo_share_passcode TEXT NOT NULL DEFAULT ''",
            'promo_share_expires' => "ALTER TABLE resources ADD COLUMN promo_share_expires TEXT NOT NULL DEFAULT ''",
            'promo_used' => 'ALTER TABLE resources ADD COLUMN promo_used INTEGER NOT NULL DEFAULT 0',
        ];
        foreach ($add as $col => $sql) {
            if (!in_array($col, $cols, true)) $this->exec($sql);
        }
        $this->exec('CREATE INDEX IF NOT EXISTS idx_res_promo ON resources(promo_used, promo_share_expires)');
    }

    /**
     * 取资源当前有效拉新链接；无/过期返回 null。
     * 时间比较用字符串（UTC ISO8601 字典序即时间序）。
     */
    public function activeLink(string $resourceId): ?array
    {
        $row = $this->one(
            'SELECT promo_share_url url, promo_share_passcode passcode, promo_share_expires expires
             FROM resources WHERE id = ?',
            [$resourceId]
        );
        if ($row === null || $row['url'] === '') return null;
        if ((string) $row['expires'] <= now_utc()) return null; // 过期 → 回退原始链接
        return $row;
    }

    /** worker 成功后回填链接；expires_at 由调用方给（UTC ISO8601） */
    public function apply(string $resourceId, string $shareUrl, string $passcode, string $expiresAt): void
    {
        $this->exec(
            "UPDATE resources SET promo_share_url=?, promo_share_passcode=?, promo_share_expires=?,
             promo_used=1, updated_at=? WHERE id=?",
            [$shareUrl, $passcode, $expiresAt, now_utc(), $resourceId]
        );
    }

    /** 批量判断哪些资源已有有效拉新链接（选品去重用） */
    public function activeIds(array $ids): array
    {
        if ($ids === []) return [];
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $rows = $this->rows(
            "SELECT id FROM resources WHERE id IN ($ph)
             AND promo_share_url != '' AND promo_share_expires > ?",
            array_merge($ids, [now_utc()])
        );
        return array_column($rows, 'id');
    }

    /** 该资源是否曾用于拉新（哪怕已过期） */
    public function everUsed(string $resourceId): bool
    {
        $row = $this->one('SELECT promo_used FROM resources WHERE id = ?', [$resourceId]);
        return $row !== null && (int) $row['promo_used'] === 1;
    }

    /** 统计：当前有效链接数 / 累计使用数 */
    public function stats(): array
    {
        $row = $this->one(
            'SELECT SUM(CASE WHEN promo_share_url != "" AND promo_share_expires > ? THEN 1 ELSE 0 END) active_cnt,
                    SUM(promo_used) used_cnt FROM resources',
            [now_utc()]
        );
        return [
            'active' => (int) ($row['active_cnt'] ?? 0),
            'used' => (int) ($row['used_cnt'] ?? 0),
        ];
    }
}
