<?php
declare(strict_types=1);

// 全局辅助函数。注意：composer files autoload 在闭包作用域 include，
// 顶层若要定义配置变量必须写 $GLOBALS，不能用 $config。

if (!function_exists('app_root')) {
    function app_root(): string
    {
        return dirname(__DIR__);
    }
}

if (!function_exists('storage_path')) {
    function storage_path(string $path = ''): string
    {
        $base = app_root() . '/storage';
        return $path !== '' ? $base . '/' . ltrim($path, '/') : $base;
    }
}

if (!function_exists('now_utc')) {
    function now_utc(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
    }
}

if (!function_exists('ip_hash')) {
    /** IP 哈希，不落明文 */
    function ip_hash(string $ip): string
    {
        return substr(hash('sha256', $ip . (getenv('IP_SALT') ?: 'pansou')), 0, 16);
    }
}

if (!function_exists('ua_kind')) {
    /** UA 四分类：human / search_bot / ai_bot / other */
    function ua_kind(string $ua): string
    {
        $u = strtolower($ua);
        $ai = ['gptbot', 'claudebot', 'perplexitybot', 'bytespider', 'ccbot', 'anthropic'];
        $search = ['baiduspider', 'googlebot', 'bingbot', 'sogou', '360spider', 'yisou'];
        foreach ($ai as $k) {
            if (str_contains($u, $k)) return 'ai_bot';
        }
        foreach ($search as $k) {
            if (str_contains($u, $k)) return 'search_bot';
        }
        if ($u === '') return 'other';
        return 'human';
    }
}

if (!function_exists('render_view')) {
    /** 纯 PHP 模板渲染，支持 layout 包裹 */
    function render_view(string $tpl, array $data = [], string $layout = ''): string
    {
        $path = root_path() . 'view' . DIRECTORY_SEPARATOR . $tpl . '.php';
        if (!is_file($path)) {
            throw new RuntimeException("view not found: {$tpl}");
        }
        extract($data, EXTR_SKIP);
        ob_start();
        include $path;
        $content = ob_get_clean();

        if ($layout === '') {
            return $content;
        }
        $layoutPath = root_path() . 'view' . DIRECTORY_SEPARATOR . $layout . '.php';
        if (!is_file($layoutPath)) {
            throw new RuntimeException("layout not found: {$layout}");
        }
        ob_start();
        include $layoutPath;
        return ob_get_clean();
    }
}

if (!function_exists('e')) {
    /** HTML 转义 */
    function e(mixed $s): string
    {
        return htmlspecialchars((string) ($s ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('xe')) {
    /** XML 转义 */
    function xe(mixed $s): string
    {
        return htmlspecialchars((string) ($s ?? ''), ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('type_label')) {
    function type_label(string $type): string
    {
        return [
            'movie' => '影视', 'duanju' => '短剧', 'course' => '课程', 'ebook' => '电子书',
            'software' => '软件', 'music' => '音乐', 'game' => '游戏', 'other' => '其他',
        ][$type] ?? '其他';
    }
}

if (!function_exists('provider_label')) {
    function provider_label(string $p): string
    {
        return [
            'quark' => '夸克网盘', 'baidu' => '百度网盘', 'aliyun' => '阿里云盘',
            'xunlei' => '迅雷网盘', 'uc' => 'UC网盘', '123pan' => '123云盘',
            '115' => '115网盘', '139' => '天翼云盘', 'lanzou' => '蓝奏云',
        ][$p] ?? strtoupper($p);
    }
}

if (!function_exists('status_label')) {
    function status_label(string $s): string
    {
        return ['valid' => '有效', 'invalid' => '失效', 'unchecked' => '未巡检'][$s] ?? '未知';
    }
}

if (!function_exists('client_ip')) {
    function client_ip(): string
    {
        foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'] as $k) {
            $v = (string) ($_SERVER[$k] ?? '');
            if ($v !== '') return trim(explode(',', $v)[0]);
        }
        return '';
    }
}

if (!function_exists('client_ua')) {
    function client_ua(): string
    {
        return (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    }
}

if (!function_exists('session_token')) {
    /** 不依赖 PHP session 的轻量会话标识（统计/限流用） */
    function session_token(): string
    {
        $k = 'pansou_sid';
        $v = $_COOKIE[$k] ?? '';
        if (!is_string($v) || !preg_match('/^[a-f0-9]{32}$/', $v)) {
            $v = bin2hex(random_bytes(16));
            if (!headers_sent()) setcookie($k, $v, [
                'expires' => time() + 2592000, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
            ]);
        }
        return $v;
    }
}

if (!function_exists('setting')) {
    function setting(string $key, mixed $default = null): mixed
    {
        try {
            $v = \think\facade\Db::name('settings')
                ->where('grp', explode('.', $key)[0])
                ->where('key', substr($key, strlen(explode('.', $key)[0]) + 1))
                ->value('value');
            return $v === null ? $default : $v;
        } catch (Throwable $e) {
            return $default;
        }
    }
}
