<?php
declare(strict_types=1);

/**
 * 真统计采集层（v3，方案 §8.1）。
 *
 * 设计约束：
 * - 聚合计数 + 静默失败，不做事件明细流（SQLite 量级不需要）
 * - 口径复用 stats.php：stats_is_self() 排除站长；爬虫不再一刀切排除，
 *   而是**按类采集**（human/search_bot/ai_bot/other），报表层按需过滤——
 *   否则 AI 爬虫曲线永远是 0，GEO 做没做成看不见
 * - IP 加盐哈希不落明文；IP 明细保留 90 天滚动清除
 */


function stats3_migrate(): void
{
    $pdo = sdb();
    $pdo->exec("CREATE TABLE IF NOT EXISTS page_views (
        day   TEXT NOT NULL,
        route TEXT NOT NULL,
        class TEXT NOT NULL DEFAULT 'human',
        count INTEGER NOT NULL DEFAULT 0,
        PRIMARY KEY (day, route, class)
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS visitor_days (
        day TEXT PRIMARY KEY,
        uv  INTEGER NOT NULL DEFAULT 0
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS visitor_ips (
        day     TEXT NOT NULL,
        ip_hash TEXT NOT NULL,
        PRIMARY KEY (day, ip_hash)
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS visitor_classes (
        day   TEXT NOT NULL,
        class TEXT NOT NULL,
        uv    INTEGER NOT NULL DEFAULT 0,
        PRIMARY KEY (day, class)
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS referrers (
        day   TEXT NOT NULL,
        host  TEXT NOT NULL,
        count INTEGER NOT NULL DEFAULT 0,
        PRIMARY KEY (day, host)
    )");

    // search_logs 扩列（存量表，幂等加列）
    $cols = [];
    foreach ($pdo->query('PRAGMA table_info(search_logs)') as $c) {
        $cols[] = (string) $c['name'];
    }
    if (!in_array('zero_count', $cols, true)) {
        $pdo->exec('ALTER TABLE search_logs ADD COLUMN zero_count INTEGER NOT NULL DEFAULT 0');
    }
    if (!in_array('synonym_count', $cols, true)) {
        $pdo->exec('ALTER TABLE search_logs ADD COLUMN synonym_count INTEGER NOT NULL DEFAULT 0');
    }

    if (setting('stats_ip_salt') === null) {
        set_setting('stats_ip_salt', bin2hex(random_bytes(16)));
    }
}

/** UA 分类：ai_bot / search_bot / human / other。AI 判断在前（Applebot-Extended 是 AI，Applebot 是搜索） */
function stats3_ua_class(?string $ua): string
{
    $ua = strtolower((string) $ua);
    if ($ua === '') {
        return 'other';
    }
    foreach (['gptbot', 'oai-searchbot', 'chatgpt-user', 'perplexitybot', 'perplexity-user',
        'claudebot', 'claude-user', 'anthropic-ai', 'google-extended', 'applebot-extended',
        'bytespider', 'amazonbot', 'facebookbot', 'meta-externalagent', 'ccbot', 'omgili'] as $k) {
        if (str_contains($ua, $k)) {
            return 'ai_bot';
        }
    }
    foreach (['googlebot', 'bingbot', 'baiduspider', 'sogou', '360spider', 'yisou',
        'duckduckbot', 'yandexbot', 'applebot', 'slurp', 'petalbot'] as $k) {
        if (str_contains($ua, $k)) {
            return 'search_bot';
        }
    }
    if (str_contains($ua, 'mozilla/') && preg_match('/windows|macintosh|android|iphone|ipad|cros|linux/', $ua)) {
        return 'human';
    }
    return 'other';
}

function stats3_ip_hash(string $ip): string
{
    return hash('sha256', setting('stats_ip_salt', '') . $ip);
}

/**
 * 页面访问埋点（PV + UV + UA 分类 + 来源）。全部静默失败，统计永远不能影响前台。
 * $route: home / search / detail / category / channel / updates / submit / other
 */
function stats3_track(string $route): void
{
    try {
        if (stats_is_self()) {
            return; // 站长自己的访问，任何口径下都不算
        }
        $class = stats3_ua_class($_SERVER['HTTP_USER_AGENT'] ?? null);
        $day = site_day();
        $pdo = sdb();
        $pdo->prepare('INSERT INTO page_views(day, route, class, count) VALUES(:d,:r,:c,1)
            ON CONFLICT(day, route, class) DO UPDATE SET count = count + 1')
            ->execute([':d' => $day, ':r' => $route, ':c' => $class]);

        $h = stats3_ip_hash(stats_client_ip());
        $stmt = $pdo->prepare('INSERT OR IGNORE INTO visitor_ips(day, ip_hash) VALUES(:d,:h)');
        $stmt->execute([':d' => $day, ':h' => $h]);
        if ($stmt->rowCount() > 0) {
            $pdo->prepare('INSERT INTO visitor_days(day, uv) VALUES(:d,1)
                ON CONFLICT(day) DO UPDATE SET uv = uv + 1')->execute([':d' => $day]);
            $pdo->prepare('INSERT INTO visitor_classes(day, class, uv) VALUES(:d,:c,1)
                ON CONFLICT(day, class) DO UPDATE SET uv = uv + 1')
                ->execute([':d' => $day, ':c' => $class]);
        }

        // 来源域只记真人——搜索引擎互相引流没有分析价值
        if ($class === 'human') {
            $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
            $host = $ref !== '' ? parse_url($ref, PHP_URL_HOST) : null;
            if (is_string($host) && $host !== '') {
                $self = (string) (parse_url(cfg_get('site_url'), PHP_URL_HOST) ?: ($_SERVER['HTTP_HOST'] ?? ''));
                if (strcasecmp($host, $self) !== 0) {
                    $pdo->prepare('INSERT INTO referrers(day, host, count) VALUES(:d,:h,1)
                        ON CONFLICT(day, host) DO UPDATE SET count = count + 1')
                        ->execute([':d' => $day, ':h' => $host]);
                }
            }
        }
    } catch (Throwable $e) {
        stats3_drop('track', $e->getMessage());
    }
}

/** 搜索词补记：零结果次数 / 同义词触发次数（count 本体走既有 search_track） */
function stats3_search_extra(string $q, bool $zeroHit, int $synonymHit = 0): void
{
    try {
        if ($q === '' || stats_is_self() || !stats_should_count()) {
            return;
        }
        sdb()->prepare('INSERT INTO search_logs(q, day, count, zero_count, synonym_count)
            VALUES(:q,:d,0,:z,:s)
            ON CONFLICT(q, day) DO UPDATE SET
                zero_count = zero_count + excluded.zero_count,
                synonym_count = synonym_count + excluded.synonym_count')
            ->execute([':q' => $q, ':d' => site_day(),
                ':z' => $zeroHit ? 1 : 0, ':s' => $synonymHit]);
    } catch (Throwable $e) {
        stats3_drop('search_extra', $e->getMessage());
    }
}

/** IP 明细 90 天滚动清除（cron 每日调用） */
function stats3_prune(int $keepDays = 90): void
{
    $cut = (new DateTimeImmutable('@' . (time() - $keepDays * 86400)))
        ->setTimezone(site_tz())->format('Y-m-d');
    try {
        sdb()->prepare('DELETE FROM visitor_ips WHERE day < ?')->execute([$cut]);
    } catch (Throwable $e) {
        stats3_drop('prune', $e->getMessage());
    }
}

function stats3_drop(string $kind, string $msg): void
{
    try {
        $file = APP_ROOT . '/storage/stats_drop.json';
        @mkdir(dirname($file), 0775, true);
        $log = is_file($file) ? (array) json_decode((string) file_get_contents($file), true) : [];
        $log[site_day()][$kind] = ['at' => date('c'), 'msg' => mb_substr($msg, 0, 200)];
        file_put_contents($file, json_encode($log, JSON_UNESCAPED_UNICODE));
    } catch (Throwable $e) {
        // 统计写入彻底失败也只能吞掉
    }
}

/* ---------------- 报表查询（聚合表直读；60s 缓存由调用方包一层） ---------------- */

function stats3_from_day(int $days): string
{
    return (new DateTimeImmutable('@' . (time() - ($days - 1) * 86400)))
        ->setTimezone(site_tz())->format('Y-m-d');
}

/** 日序列：day => {pv, uv}，近 $days 天（含今天） */
function stats3_series(int $days): array
{
    $from = stats3_from_day($days);
    $pdo = sdb();
    $pv = [];
    $st = $pdo->prepare("SELECT day, SUM(count) c FROM page_views WHERE day >= ? AND class='human' GROUP BY day");
    $st->execute([$from]);
    foreach ($st->fetchAll() as $r) {
        $pv[$r['day']] = (int) $r['c'];
    }
    $uv = [];
    $st = $pdo->prepare('SELECT day, uv FROM visitor_days WHERE day >= ?');
    $st->execute([$from]);
    foreach ($st->fetchAll() as $r) {
        $uv[$r['day']] = (int) $r['uv'];
    }
    $out = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $d = (new DateTimeImmutable('@' . (time() - $i * 86400)))->setTimezone(site_tz())->format('Y-m-d');
        $out[] = ['day' => $d, 'pv' => $pv[$d] ?? 0, 'uv' => $uv[$d] ?? 0];
    }
    return $out;
}

/** 来源域 Top（仅真人） */
function stats3_referrers(int $days, int $limit = 10): array
{
    $st = sdb()->prepare('SELECT host, SUM(count) c FROM referrers WHERE day >= ?
        GROUP BY host ORDER BY c DESC LIMIT ' . (int) $limit);
    $st->execute([stats3_from_day($days)]);
    return $st->fetchAll();
}

/** UA 四分类 UV 占比 */
function stats3_ua_share(int $days): array
{
    $st = sdb()->prepare('SELECT class, SUM(uv) c FROM visitor_classes WHERE day >= ? GROUP BY class ORDER BY c DESC');
    $st->execute([stats3_from_day($days)]);
    return $st->fetchAll();
}

/** 零结果词 Top（选题依据） */
function stats3_zero_hits(int $days, int $limit = 20): array
{
    $st = sdb()->prepare("SELECT q, SUM(zero_count) z FROM search_logs
        WHERE day >= ? AND q != '' GROUP BY q HAVING z > 0 ORDER BY z DESC LIMIT " . (int) $limit);
    $st->execute([stats3_from_day($days)]);
    return $st->fetchAll();
}

/** 热搜 Top（近 N 天） */
function stats3_hot_search(int $days, int $limit = 20): array
{
    $st = sdb()->prepare("SELECT q, SUM(count) c FROM search_logs
        WHERE day >= ? AND q != '' GROUP BY q ORDER BY c DESC LIMIT " . (int) $limit);
    $st->execute([stats3_from_day($days)]);
    return $st->fetchAll();
}

/** 同义词触发率（触发次数 / 总搜索次数，近 N 天） */
function stats3_synonym_rate(int $days): float
{
    $st = sdb()->prepare("SELECT SUM(count) s, SUM(synonym_count) y FROM search_logs WHERE day >= ? AND q != ''");
    $st->execute([stats3_from_day($days)]);
    $r = $st->fetch();
    $s = (int) ($r['s'] ?? 0);
    return $s > 0 ? round(((int) ($r['y'] ?? 0)) / $s * 100, 1) : 0.0;
}
