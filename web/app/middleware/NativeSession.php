<?php
declare(strict_types=1);

namespace app\middleware;

/**
 * 原生会话中间件（替代 TP SessionInit）。
 * lib 层的 flash/csrf/auth/session_regenerate_id 全部直接操作 $_SESSION，
 * 统一走原生会话避免两套 session 抢 cookie。
 */
class NativeSession
{
    public function handle($request, \Closure $next)
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            $name = (string) cfg('security.session_name', 'pansou2_sid');
            session_name($name);
            session_set_cookie_params([
                'httponly' => true,
                'samesite' => 'Lax',
                'path' => '/',
                'secure' => (($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off'),
            ]);
            @session_start();
        }
        return $next($request);
    }
}
