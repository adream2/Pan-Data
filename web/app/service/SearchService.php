<?php
declare(strict_types=1);

namespace app\service;

use PDO;
use think\facade\Cache;

/**
 * 搜索服务。
 * 中文走 FTS5 trigram（>=3 字），短词回退 LIKE；别名扩展可关。
 * 所有查询只读，不碰后台数据。
 */
class SearchService
{
    private const TYPES = ['movie', 'duanju', 'course', 'ebook', 'software', 'music', 'game', 'other'];
    private const PROVIDERS = ['quark', 'baidu', 'aliyun', 'xunlei', 'uc', '123pan', '115', '139', 'lanzou'];
    private const SORTS = ['relevant', 'newest', 'oldest', 'title'];

    /** 搜索主入口 */
    public function search(array $filters, int $page = 1, int $per = 20): array
    {
        $q = trim((string) ($filters['q'] ?? ''));
        $page = max(1, $page);
        $per = max(1, min(100, $per));
        $where = [];
        $bind = [];
        $ftsUsed = false;
        $aliasHits = [];
        $aliasExpanded = [];

        // ---- 关键词条件 ----
        if ($q !== '') {
            $terms = $this->splitTerms($q);
            $ftsParts = [];
            $likeParts = [];
            foreach ($terms as $i => $term) {
                if (mb_strlen($term) >= 3) {
                    $ftsParts[] = '"' . str_replace('"', ' ', $term) . '"';
                } else {
                    $ph = ':kw' . $i;
                    $likeParts[] = "(r.title LIKE {$ph} ESCAPE char(92) OR r.core_title LIKE {$ph} ESCAPE char(92) OR r.desc LIKE {$ph} ESCAPE char(92))";
                    $bind[$ph] = '%' . $this->escapeLike($term) . '%';
                }
            }

            // 别名扩展：只扩短词侧与纯 LIKE 侧，避免 FTS 布尔语法变复杂
            if ((string) setting('search.alias_on', '1') === '1') {
                $aliasHits = $this->aliasHits($q);
                foreach ($aliasHits as $variant) {
                    $ph = ':al' . count($aliasExpanded);
                    $likeParts[] = "(r.title LIKE {$ph} ESCAPE char(92) OR r.core_title LIKE {$ph} ESCAPE char(92))";
                    $bind[$ph] = '%' . $this->escapeLike($variant) . '%';
                    $aliasExpanded[] = $variant;
                }
            }

            if ($ftsParts !== []) {
                $where[] = 'resources_fts MATCH :fts';
                $bind[':fts'] = implode(' AND ', $ftsParts);
                $ftsUsed = true;
            }
            foreach ($likeParts as $lp) {
                $where[] = $lp;
            }
        }

        // ---- 过滤器 ----
        $type = (string) ($filters['type'] ?? '');
        if ($type !== '' && in_array($type, self::TYPES, true)) {
            $where[] = 'r.type = :type';
            $bind[':type'] = $type;
        }
        $provider = (string) ($filters['provider'] ?? '');
        if ($provider !== '' && in_array($provider, self::PROVIDERS, true)) {
            $where[] = 'r.provider = :provider';
            $bind[':provider'] = $provider;
        }
        $year = (int) ($filters['year'] ?? 0);
        if ($year >= 1900 && $year <= 2100) {
            $where[] = 'r.year = :year';
            $bind[':year'] = $year;
        }
        if (!empty($filters['only_valid'])) {
            $where[] = "r.status = 'valid'";
        } elseif (!empty($filters['hide_invalid'])) {
            $where[] = "r.status != 'invalid'";
        } elseif ((string) setting('search.show_invalid', '1') !== '1') {
            $where[] = "r.status != 'invalid'";
        }
        if ((string) setting('search.show_unchecked', '1') !== '1' && $q === '') {
            $where[] = "r.status = 'valid'";
        }
        if (!empty($filters['duanju'])) {
            $where[] = "(r.core_title LIKE '%短剧%' OR r.title LIKE '%短剧%' OR r.channel LIKE '%duanju%')";
        }
        $where[] = 'r.hidden = 0';

        $base = implode(' AND ', $where);
        $from = 'FROM resources_fts JOIN resources r ON r.rowid = resources_fts.rowid WHERE ' . $base;

        // FTS 零结果且存在 LIKE 条件时，回退纯 LIKE 再查一次
        if ($q !== '' && $ftsUsed && count($where) > 1) {
            $likeOnly = array_values(array_filter($where, fn($w) => $w !== 'resources_fts MATCH :fts'));
            $b2 = $bind;
            unset($b2[':fts']);
            $hasLike = false;
            foreach ($likeOnly as $w) {
                if (str_contains($w, 'LIKE')) { $hasLike = true; break; }
            }
            if ($hasLike) {
                $cnt2 = (int) $this->rows('SELECT COUNT(*) c FROM resources r WHERE ' . implode(' AND ', $likeOnly), $b2)[0]['c'];
                if ($cnt2 > 0) {
                    $where = $likeOnly;
                    $bind = $b2;
                    $from = 'FROM resources r WHERE ' . implode(' AND ', $where);
                    $ftsUsed = false;
                }
            }
        }

        $sort = (string) ($filters['sort'] ?? '');
        if (!in_array($sort, self::SORTS, true)) {
            $sort = $q !== '' && $ftsUsed ? 'relevant' : 'newest';
        }
        $order = match ($sort) {
            'relevant' => $ftsUsed ? 'bm25(resources_fts)' : 'r.posted_at DESC',
            'oldest'   => 'r.posted_at ASC',
            'title'    => 'r.title ASC',
            default    => 'r.posted_at DESC',
        };

        $total = (int) $this->rows('SELECT COUNT(*) c ' . $from, $bind)[0]['c'];
        $rows = $this->rows(
            'SELECT r.* ' . $from . ' ORDER BY ' . $order . ' LIMIT :lim OFFSET :off',
            $bind + [':lim' => $per, ':off' => ($page - 1) * $per]
        );

        return [
            'items' => $rows,
            'total' => $total,
            'page' => $page,
            'pages' => (int) ceil($total / $per),
            'per' => $per,
            'q' => $q,
            'sort' => $sort,
            'fts_used' => $ftsUsed,
            'alias_hits' => $aliasHits,
            'alias_expanded' => $aliasExpanded,
        ];
    }

    /** 搜索联想 */
    public function suggest(string $prefix, int $limit = 8): array
    {
        $prefix = trim($prefix);
        if ($prefix === '' || mb_strlen($prefix) > 40) return [];
        $rows = $this->rows(
            'SELECT DISTINCT core_title AS v FROM resources
             WHERE hidden = 0 AND core_title != "" AND core_title LIKE ? ESCAPE char(92)
             ORDER BY core_title LIMIT ' . max(1, min(20, $limit)),
            ['%' . $this->escapeLike($prefix) . '%']
        );
        return array_values(array_filter(array_map(
            static fn($r) => trim((string) $r['v']),
            $rows
        )));
    }

    /** 轻量存在性探测 */
    public function probe(string $q): bool
    {
        if (trim($q) === '') return false;
        $r = $this->search(['q' => $q], 1, 1);
        return $r['total'] > 0;
    }

    /** 同系列版本（按 core_title 聚合） */
    public function versions(string $coreTitle, int $limit = 12): array
    {
        $coreTitle = trim($coreTitle);
        if ($coreTitle === '') return [];
        return $this->rows(
            'SELECT id,title,season,episode,provider,status,share_url,pwd
             FROM resources WHERE core_title = ? AND hidden = 0
             ORDER BY season ASC, episode ASC, posted_at DESC LIMIT ' . max(1, min(50, $limit)),
            [$coreTitle]
        );
    }

    /** 追更列表 */
    public function updates(int $days = 14, int $limit = 200): array
    {
        $since = gmdate('Y-m-d\TH:i:s\Z', time() - max(1, $days) * 86400);
        return $this->rows(
            'SELECT id,title,core_title,type,provider,posted_at,status
             FROM resources WHERE hidden = 0 AND posted_at >= ?
             ORDER BY posted_at DESC LIMIT ' . max(1, min(500, $limit)),
            [$since]
        );
    }

    /** 分类/平台/年份计数，60s 缓存 */
    public function facets(array $base = []): array
    {
        $key = 'web3:facets:' . md5(json_encode($base, JSON_UNESCAPED_UNICODE));
        $hit = Cache::get($key);
        if (is_array($hit)) return $hit;

        $where = ['hidden = 0'];
        $bind = [];
        if (!empty($base['type']) && in_array($base['type'], self::TYPES, true)) {
            $where[] = 'type = :type'; $bind[':type'] = $base['type'];
        }
        if (!empty($base['provider']) && in_array($base['provider'], self::PROVIDERS, true)) {
            $where[] = 'provider = :provider'; $bind[':provider'] = $base['provider'];
        }
        if ((string) setting('search.show_invalid', '1') !== '1') {
            $where[] = "status != 'invalid'";
        }
        $sql = 'WHERE ' . implode(' AND ', $where);
        $out = [
            'type' => $this->rows("SELECT type k, COUNT(*) c FROM resources $sql GROUP BY type ORDER BY c DESC", $bind),
            'provider' => $this->rows("SELECT provider k, COUNT(*) c FROM resources $sql GROUP BY provider ORDER BY c DESC", $bind),
            'year' => $this->rows("SELECT year k, COUNT(*) c FROM resources $sql AND year IS NOT NULL GROUP BY year ORDER BY year DESC LIMIT 20", $bind),
        ];
        Cache::set($key, $out, 60);
        return $out;
    }

    /** 首页热门词（来自统计聚合，回退配置热词） */
    public function hotWords(int $days = 7, int $limit = 10): array
    {
        $since = gmdate('Y-m-d', time() - max(1, $days) * 86400);
        try {
            $rows = $this->rows(
                "SELECT ref_key k, SUM(cnt) c FROM stats_daily
                 WHERE metric = 'search' AND day >= ? AND ref_key != ''
                 GROUP BY ref_key ORDER BY c DESC LIMIT " . max(1, min(50, $limit)),
                [$since]
            );
            if ($rows) return array_map(static fn($r) => ['word' => (string) $r['k'], 'cnt' => (int) $r['c']], $rows);
        } catch (\Throwable $e) {
            // 表不存在时静默回退
        }
        $fallback = array_filter(array_map('trim', explode(',', (string) setting('search.hot_words_default', ''))));
        if (!$fallback) {
            $fallback = ['短剧', '电影', '考研', 'PS教程', '电子书'];
        }
        return array_map(static fn($w) => ['word' => $w, 'cnt' => 0], array_slice($fallback, 0, $limit));
    }

    /** 别名命中 */
    private function aliasHits(string $q): array
    {
        try {
            $rows = $this->rows(
                'SELECT term, variants FROM aliases WHERE enabled = 1 AND (term = ? OR ? LIKE "%" || term || "%") LIMIT 5',
                [$q, $q]
            );
        } catch (\Throwable $e) {
            return [];
        }
        $extra = array_filter(array_map('trim', explode(',', (string) setting('search.alias_extra', ''))));
        $out = [];
        foreach ($rows as $r) {
            $variants = json_decode((string) $r['variants'], true);
            if (is_array($variants)) {
                foreach ($variants as $v) {
                    $v = trim((string) $v);
                    if ($v !== '' && $v !== $q && !in_array($v, $out, true)) $out[] = $v;
                }
            }
        }
        foreach ($extra as $pair) {
            [$a, $b] = array_pad(explode('=', $pair, 2), 2, '');
            if ($a !== '' && $b !== '' && ($q === $a || str_contains($q, $a))) {
                foreach (explode('|', $b) as $v) {
                    $v = trim($v);
                    if ($v !== '' && !in_array($v, $out, true)) $out[] = $v;
                }
            }
        }
        return array_slice($out, 0, 6);
    }

    /** 按空白/标点切词 */
    private function splitTerms(string $q): array
    {
        $q = preg_replace('/[\s\x{3000}]+/u', ' ', $q) ?? $q;
        $parts = preg_split('/\s+/u', trim($q)) ?: [];
        $out = [];
        foreach ($parts as $p) {
            $p = trim($p, "\"'“”《》【】[]()（）");
            if ($p !== '') $out[] = $p;
        }
        return array_slice($out, 0, 8);
    }

    private function escapeLike(string $s): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $s);
    }

    private function rows(string $sql, array $bind = []): array
    {
        static $pdo = null;
        if (!$pdo instanceof PDO) {
            $pdo = new PDO('sqlite:' . storage_path((string) env('DB_FILE', 'app.sqlite')));
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        }
        $st = $pdo->prepare($sql);
        $st->execute($bind);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}
