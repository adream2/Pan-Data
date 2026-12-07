<?php
declare(strict_types=1);

/**
 * 站内轻量统计：点击与搜索词。
 *
 * 这两块原先挂在用户模块里，但那套「注册 / 登录 / 收藏 / API Key」已经整体下线
 * （本站只服务匿名访客，管理只有一个站长账号），统计逻辑与用户无关，独立成文件。
 *
 * ── 口径（2026-12 收紧）────────────────────────────────────────
 * 1. 只统计真人访问：爬虫 UA 与站长自己一律不计入。
 *    以前不过滤，Googlebot 抓 2.7 万个详情页，「热门资源」榜基本是蜘蛛抓取排名。
 * 2. 按站点时区分日（默认 Asia/Shanghai），不是 UTC。
 *    以前用 gmdate()，北京时间 0–8 点的访问被算到前一天，早上「今日搜索」恒为 0。
 * 3. 写入失败不再静默吞掉：次数落 storage/stats_drop.json，后台概览可见。
 *    以前 catch 完什么都不做，丢数据完全无感知。
 */

/** 爬虫 UA 特征 */
function stats_bot_patterns(): array
{
    return [
        // 搜索引擎与已知爬虫
        'googlebot', 'google-inspectiontool', 'googleother', 'apis-google', 'feedfetcher-google',
        'bingbot', 'bingpreview', 'baiduspider', 'yandexbot', 'yandeximages', 'duckduckbot',
        'sogou spider', 'sogou web spider', 'sogouinst', 'exabot', 'ia_archiver', 'archive.org_bot',
        'applebot', 'petalbot', 'bytespider', 'amazonbot', 'ccbot', 'gptbot', 'claudebot',
        'anthropic-ai', 'perplexitybot', 'cohere-ai', 'img2dataset', 'omgili', 'diffbot',
        // 社交卡片与预览抓取
        'facebookexternalhit', 'telegrambot', 'twitterbot', 'linkedinbot', 'slackbot',
        'discordbot', 'skypeuripreview', 'embedly', 'quora link preview', 'vkshare',
        'w3c_validator', 'whatsapp',
        // 监控与 SEO 工具
        'pingdom', 'uptimerobot', 'site24x7', 'statuscake', 'datadog', 'newrelic',
        'ahrefs', 'semrush', 'mj12bot', 'dotbot', 'screaming frog', 'serpstat', 'linkdexbot',
        // 脚本与自动化
        'curl/', 'wget/', 'python-requests', 'python-urllib', 'aiohttp', 'httpx', 'scrapy',
        'go-http-client', 'okhttp', 'java/', 'apache-httpclient', 'libwww-perl', 'node-fetch',
        'postmanruntime', 'insomnia', 'powershell', 'httpclient', 'headlesschrome', 'headlessfirefox',
        'phantomjs', 'puppeteer', 'playwright', 'selenium', 'webdriver', 'lighthouse', 'gtmetrix',
    ];
}

/**
 * 是否爬虫访问。
 *
 * 两个坑：
 * - 不能只匹配 'bot'：手机品牌 CUBOT 的 UA 里就带 "bot"，会误伤真人。
 * - 不能只匹配 'baidu' / 'google'：百度 App、谷歌 App 内置浏览器（GSA/…）都是真人访问。
 */
function stats_is_bot(): bool
{
    $ua = strtolower(trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')));
    if ($ua === '') {
        // 没有 UA 的基本都是脚本（curl 不带 -A、各种爬虫），当爬虫处理
        return true;
    }
    foreach (stats_bot_patterns() as $p) {
        if (str_contains($ua, $p)) {
            return true;
        }
    }
    // 兜底：含 bot / spider / crawler / slurp 视为爬虫，但放过手机品牌 CUBOT
    if (!str_contains($ua, 'cubot') && preg_match('/(bot|spider|crawler|slurp)/', $ua)) {
        return true;
    }
    return false;
}

/**
 * 有效客户端 IP。
 *
 * 不能直接用 REMOTE_ADDR：站点挂在 nginx / Cloudflare 后面时，
 * REMOTE_ADDR 可能是反代自己的地址（127.0.0.1、Cloudflare 节点 IP），
 * 那样会把所有真实访客一起排除掉，统计直接归零。
 *
 * 优先级：X-Forwarded-For 首段（最靠近客户端的那跳）→ CF-Connecting-IP → REMOTE_ADDR。
 * 这些头可以伪造，但伪造的后果仅仅是「自己不被统计」，不涉及安全边界。
 */
function stats_client_ip(): string
{
    $xff = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
    if ($xff !== '') {
        $first = trim(explode(',', $xff)[0]);
        if ($first !== '') {
            return $first;
        }
    }
    $cf = trim((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
    if ($cf !== '') {
        return $cf;
    }
    return trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
}

/** IP 是否命中排除规则：支持精确、192.168. 前缀、192.168.1.0/24 */
function stats_ip_match(string $ip, string $rule): bool
{
    $rule = trim($rule);
    if ($rule === '' || $ip === '') {
        return false;
    }
    if (str_ends_with($rule, '.')) {
        return str_starts_with($ip, $rule);
    }
    if (!str_contains($rule, '/')) {
        return $ip === $rule;
    }
    [$net, $bitsRaw] = explode('/', $rule, 2);
    $bits = (int) $bitsRaw;
    $ipLong = ip2long($ip);
    $netLong = ip2long(trim($net));
    if ($ipLong === false || $netLong === false || $bits < 0 || $bits > 32) {
        return false;
    }
    $mask = $bits === 0 ? 0 : (0xFFFFFFFF << (32 - $bits)) & 0xFFFFFFFF;
    return (($ipLong & $mask) === ($netLong & $mask));
}

/** 站长自己的 IP 名单：后台设置 + config.local.php 的 stats.exclude_ips */
function stats_excluded_ips(): array
{
    $raw = '';
    try {
        $raw = (string) cfg_get('stats_exclude_ips');
    } catch (Throwable $e) {
        $raw = '';
    }
    if (trim($raw) === '') {
        $raw = (string) cfg('stats.exclude_ips', '');
    }
    $out = [];
    foreach (preg_split('/[\s,;]+/', $raw) ?: [] as $ip) {
        if ($ip !== '') {
            $out[] = $ip;
        }
    }
    return $out;
}

/** 是否站长自己的访问：后台登录态，或 IP 在排除名单里 */
function stats_is_self(): bool
{
    if (!empty($_SESSION['admin_id'])) {
        return true;
    }
    $ip = stats_client_ip();
    if ($ip === '') {
        return false;
    }
    // 服务器本机自测（curl 自检、脚本回环）永远不算访客
    if ($ip === '127.0.0.1' || $ip === '::1') {
        return true;
    }
    foreach (stats_excluded_ips() as $rule) {
        if (stats_ip_match($ip, $rule)) {
            return true;
        }
    }
    return false;
}

/** 读统计相关设置，DB 异常时退回默认值，绝不因配置读不到而 500 */
function stats_cfg(string $key, string $default): string
{
    try {
        $v = (string) cfg_get($key);
        return $v !== '' ? $v : $default;
    } catch (Throwable $e) {
        return $default;
    }
}

/** 这次访问要不要计入统计 */
function stats_should_count(): bool
{
    if (stats_cfg('stats_exclude_self', '1') === '1' && stats_is_self()) {
        return false;
    }
    if (stats_cfg('stats_exclude_bots', '1') === '1' && stats_is_bot()) {
        return false;
    }
    return true;
}

/** 热榜统计窗口天数 */
function stats_hot_days(): int
{
    $d = (int) stats_cfg('stats_hot_days', '7');
    return $d > 0 ? min(90, $d) : 7;
}

/** 资源详情点击（按天聚合，供后台看热门） */
function click_track(string $resourceId): void
{
    if (!stats_should_count()) {
        return;
    }
    try {
        $day = site_day();
        sdb()->prepare('INSERT INTO clicks(resource_id, day, count) VALUES(?,?,1)
            ON CONFLICT(resource_id, day) DO UPDATE SET count = count + 1')->execute([$resourceId, $day]);
    } catch (Throwable $e) {
        // 统计是附属功能：同步任务正好在写库时可能拿不到锁，
        // 不能因为「少记一次点击」把整个详情页打成 500。
        // 但不能静默丢弃——记一笔，后台看得见。
        stats_drop_note('click: ' . $e->getMessage());
    }
}

function click_count(string $resourceId): int
{
    $stmt = sdb()->prepare('SELECT SUM(count) FROM clicks WHERE resource_id = ?');
    $stmt->execute([$resourceId]);
    return (int) $stmt->fetchColumn();
}

/** 搜索词记录（首页"大家在搜"与后台热搜榜单的唯一来源） */
function search_track(string $q): void
{
    $q = mb_substr(trim($q), 0, 40);
    if ($q === '') {
        return;
    }
    if (!stats_should_count()) {
        return;
    }
    try {
        $day = site_day();
        sdb()->prepare('INSERT INTO search_logs(q, day, count) VALUES(?,?,1)
            ON CONFLICT(q, day) DO UPDATE SET count = count + 1')->execute([$q, $day]);
    } catch (Throwable $e) {
        stats_drop_note('search: ' . $e->getMessage());
    }
}

function top_searches(int $days = 7, int $limit = 10): array
{
    $since = stats_since_day($days);
    $stmt = sdb()->prepare('SELECT q, SUM(count) c FROM search_logs WHERE day >= ? GROUP BY q ORDER BY c DESC LIMIT ' . (int) $limit);
    $stmt->execute([$since]);
    return $stmt->fetchAll();
}

function top_resources(int $days = 7, int $limit = 10): array
{
    $since = stats_since_day($days);
    $stmt = sdb()->prepare('SELECT c.resource_id, SUM(c.count) hits, r.title
        FROM clicks c LEFT JOIN resources r ON r.id = c.resource_id
        WHERE c.day >= ? GROUP BY c.resource_id ORDER BY hits DESC LIMIT ' . (int) $limit);
    $stmt->execute([$since]);
    return $stmt->fetchAll();
}

/**
 * 热榜窗口起点（含）。
 *
 * 「近 N 天」= 今天 + 前 N-1 天，所以起点是 N-1 天前。
 * 早先写成 N 天前，实际覆盖了 N+1 天，标着「近 7 天」其实看的是 8 天。
 */
function stats_since_day(int $days): string
{
    $days = max(1, $days);
    return site_day(time() - 86400 * ($days - 1));
}

/**
 * 记录一次统计写入失败。
 *
 * 写文件而不是写数据库：失败原因往往正是数据库被同步任务锁着，
 * 再往库里写一笔大概率同样失败。文件在 storage/ 下，已被 .gitignore 忽略。
 */
function stats_drop_note(string $reason): void
{
    try {
        $file = APP_ROOT . '/storage/stats_drop.json';
        @mkdir(dirname($file), 0775, true);
        $fh = @fopen($file, 'c+');
        if ($fh === false) {
            return;
        }
        try {
            @flock($fh, LOCK_EX);
            $raw = stream_get_contents($fh);
            $data = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
            $today = site_day();
            $count = (int) ($data['count'] ?? 0);
            // 跨天清零，只保留当天的丢弃量
            if (($data['day'] ?? '') !== $today) {
                $count = 0;
            }
            $data = [
                'day'     => $today,
                'count'   => $count + 1,
                'last_at' => (new DateTimeImmutable('now', site_tz()))->format('Y-m-d H:i:s'),
                'last'    => mb_substr($reason, 0, 200),
            ];
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, json_encode($data, JSON_UNESCAPED_UNICODE));
            fflush($fh);
        } finally {
            @flock($fh, LOCK_UN);
            @fclose($fh);
        }
    } catch (Throwable $e) {
        // 连文件都写不了就算了，不能反过来把页面打成 500
    }
}

/** 今日统计写入失败次数（后台概览展示） */
function stats_drop_count(): int
{
    try {
        $file = APP_ROOT . '/storage/stats_drop.json';
        if (!is_file($file)) {
            return 0;
        }
        $data = json_decode((string) @file_get_contents($file), true);
        if (!is_array($data) || ($data['day'] ?? '') !== site_day()) {
            return 0;
        }
        return (int) ($data['count'] ?? 0);
    } catch (Throwable $e) {
        return 0;
    }
}

/** 统计写入失败的最后一条原因 */
function stats_drop_last(): string
{
    try {
        $file = APP_ROOT . '/storage/stats_drop.json';
        if (!is_file($file)) {
            return '';
        }
        $data = json_decode((string) @file_get_contents($file), true);
        if (!is_array($data) || ($data['day'] ?? '') !== site_day()) {
            return '';
        }
        return (string) ($data['last'] ?? '');
    } catch (Throwable $e) {
        return '';
    }
}
