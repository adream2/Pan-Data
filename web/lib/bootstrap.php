<?php
declare(strict_types=1);

/**
 * web2 兼容层：从 web/src/bootstrap.php 平移，TP 8 下作为全局函数库。
 * 差异：APP_ROOT 指向 web2 根；config 在 lib/ 下；模板渲染交给 TP（render_view/view 已移除）。
 */

const APP_ROOT = __DIR__ . '/..';

// composer files autoload 在闭包作用域 include，顶层变量不会进全局，
// 必须显式写 $GLOBALS，cfg() 的 global $config 才拿得到
$GLOBALS['config'] = require __DIR__ . '/config.php';
if (is_file(__DIR__ . '/config.local.php')) {
    $GLOBALS['config'] = array_replace_recursive($GLOBALS['config'], require __DIR__ . '/config.local.php');
}
date_default_timezone_set((string) ($GLOBALS['config']['timezone'] ?? 'Asia/Shanghai'));

function cfg(string $key, mixed $default = null): mixed
{
    global $config;
    $value = $config;
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

function sdb(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $path = (string) cfg('db_path');
    @mkdir(dirname($path), 0775, true);
    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA synchronous = NORMAL');
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    // mmap 只读查询提速（失败不致命）
    try { $pdo->exec('PRAGMA mmap_size = 67108864'); } catch (Throwable $e) {}
    return $pdo;
}

function e(mixed $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function site_tz(): DateTimeZone
{
    static $tz = null;
    if ($tz === null) {
        $name = (string) (cfg('timezone') ?: 'Asia/Shanghai');
        try {
            $tz = new DateTimeZone($name);
        } catch (Throwable $e) {
            $tz = new DateTimeZone('UTC');
        }
    }
    return $tz;
}

function site_day(?int $ts = null): string
{
    return (new DateTimeImmutable('@' . ($ts ?? time())))
        ->setTimezone(site_tz())
        ->format('Y-m-d');
}

function site_day_utc_bounds(string $day, string $suffix = 'Z'): array
{
    $start = new DateTimeImmutable($day . ' 00:00:00', site_tz());
    $end = $start->modify('+1 day');
    $fmt = 'Y-m-d\TH:i:s';
    return [
        $start->setTimezone(new DateTimeZone('UTC'))->format($fmt) . $suffix,
        $end->setTimezone(new DateTimeZone('UTC'))->format($fmt) . $suffix,
    ];
}

function site_day_of(string $iso): string
{
    $ts = strtotime($iso);
    if ($ts === false) {
        return '';
    }
    return (new DateTimeImmutable('@' . $ts))->setTimezone(site_tz())->format('Y-m-d');
}

function surl(string $path = '', array $query = []): string
{
    $u = '/' . ltrim($path, '/');
    if ($query) {
        $u .= '?' . http_build_query($query);
    }
    return $u;
}

function sredirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function flash(?string $msg = null, string $type = 'ok'): ?array
{
    if ($msg !== null) {
        $_SESSION['_flash'] = ['msg' => $msg, 'type' => $type];
        return null;
    }
    $f = $_SESSION['_flash'] ?? null;
    unset($_SESSION['_flash']);
    return $f;
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['_csrf'];
}

function csrf_check(): void
{
    $token = $_POST['_csrf'] ?? '';
    if (!is_string($token) || !hash_equals((string) ($_SESSION['_csrf'] ?? ''), $token)) {
        http_response_code(419);
        exit('CSRF 校验失败，请刷新后重试');
    }
}

function setting(string $key, ?string $default = null): ?string
{
    if (!isset($GLOBALS['__settings_cache']) || !is_array($GLOBALS['__settings_cache'])) {
        $GLOBALS['__settings_cache'] = [];
        foreach (sdb()->query('SELECT k, v FROM settings') as $row) {
            $GLOBALS['__settings_cache'][$row['k']] = $row['v'];
        }
    }
    return $GLOBALS['__settings_cache'][$key] ?? $default;
}

function set_setting(string $key, string $value): void
{
    $stmt = sdb()->prepare('INSERT INTO settings(k, v) VALUES(:k, :v)
        ON CONFLICT(k) DO UPDATE SET v = excluded.v');
    $stmt->execute([':k' => $key, ':v' => $value]);
    $GLOBALS['__settings_cache'][$key] = $value;
}

function json_out(mixed $data, int $code = 200): never
{
    http_response_code($code);
    header('content-type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function http_fetch(string $url, int $timeout = 30, string $proxy = ''): ?string
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_ENCODING       => '',
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126 Safari/537.36',
    ]);
    if ($proxy !== '') {
        curl_setopt($ch, CURLOPT_PROXY, $proxy);
    }
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    if (!is_string($body) || $code >= 400) {
        return null;
    }
    return $body;
}

function http_post_json(string $url, array $payload, string $token, int $timeout = 30): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_HTTPHEADER     => [
            'accept: application/vnd.github+json',
            'authorization: Bearer ' . $token,
            'content-type: application/json',
            'user-agent: pansou-php',
        ],
    ]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    return ['code' => $code, 'body' => is_string($body) ? $body : ''];
}

function rate_limit(string $bucket, int $max, int $seconds): bool
{
    $dir = APP_ROOT . '/storage/ratelimit';
    @mkdir($dir, 0775, true);
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'cli');
    $file = $dir . '/' . $bucket . '_' . md5($ip);
    $now = time();
    $hits = [];
    if (is_file($file)) {
        $raw = json_decode((string) file_get_contents($file), true);
        $hits = array_values(array_filter((array) $raw, fn($t) => is_int($t) && $t > $now - $seconds));
    }
    if (count($hits) >= $max) {
        return false;
    }
    $hits[] = $now;
    file_put_contents($file, json_encode($hits));
    return true;
}

function owner_token(): string
{
    if (empty($_COOKIE['po_owner'])) {
        $token = bin2hex(random_bytes(8));
        setcookie('po_owner', $token, ['expires' => time() + 86400 * 30, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
        $_COOKIE['po_owner'] = $token;
    }
    return (string) $_COOKIE['po_owner'];
}

/* ---------- 原版纯 PHP 视图渲染（Tailwind 视觉语言随视图回归） ---------- */

function render_view(string $name, array $data = []): string
{
    extract($data, EXTR_SKIP);
    ob_start();
    require APP_ROOT . '/app/view_legacy/' . $name . '.php';
    return (string) ob_get_clean();
}

/** 有效客户端 IP：XFF 首段 → CF 头 → REMOTE_ADDR（统计口径依赖，勿改） */
function client_ip(): string
{
    $xff = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
    if ($xff !== '') {
        $first = trim(explode(',', $xff)[0]);
        if ($first !== '') {
            return $first;
        }
    }
    $cf = (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? '');
    if ($cf !== '') {
        return $cf;
    }
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
}

/** 注入槽位取值：唯一 raw 输出通道，模板里只能通过它拿注入代码 */
function inject_code(string $slot): string
{
    $v = setting($slot);
    return $v === null ? '' : (string) $v;
}

/** 模板槽位渲染（方案 §7.1）。开关关掉时保留代码不渲染 */
function inject_head_html(): string
{
    return cfg_get_bool('inject_head_on') ? inject_code('inject_head') : '';
}

function inject_footer_html(): string
{
    return cfg_get_bool('inject_footer_on') ? inject_code('inject_footer') : '';
}

function ad_html(string $slot): string
{
    return cfg_get_bool($slot . '_on') ? inject_code($slot) : '';
}

/** 列表第 N 条后的插入广告：position=0 关闭 */
function ad_list_position(): int
{
    return cfg_get_int('ad_list_position');
}

function ad_list_html(): string
{
    return ad_list_position() > 0 ? inject_code('ad_list_insert') : '';
}

/** 页头分类胶囊（首页/列表共用） */
function ui_pill_categories(): array
{
    static $cats = null;
    if ($cats === null) {
        $cats = [];
        foreach (seo_landings() as $slug => $spec) {
            $cats[] = ['slug' => (string) $slug, 'name' => (string) $spec['h1']];
        }
    }
    return $cats;
}
