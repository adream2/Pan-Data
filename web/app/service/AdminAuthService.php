<?php
declare(strict_types=1);

namespace app\service;

use PDO;

/** 后台登录态：签名 cookie + CSRF 双提交，不依赖 PHP session。 */
class AdminAuthService
{
    use SqlTrait;

    public const COOKIE = 'pansou_admin';
    public const CSRF_COOKIE = 'pansou_csrf';

    private static function secret(): string
    {
        $s = (string) (getenv('APP_KEY') ?: getenv('OAUTH_ENC_KEY') ?: '');
        return $s !== '' ? $s : hash('sha256', app_root() . '|pansou-admin');
    }

    private static function sign(string $payload): string
    {
        return hash_hmac('sha256', $payload, self::secret());
    }

    public static function issue(int $adminId): string
    {
        $payload = (string) $adminId . '.' . (string) (time() + 86400 * 7);
        return $payload . '.' . self::sign($payload);
    }

    public static function verify(?string $token): ?int
    {
        if (!is_string($token) || $token === '') return null;
        $parts = explode('.', $token);
        if (count($parts) !== 3) return null;
        [$id, $exp, $sig] = $parts;
        if (!ctype_digit($id) || !ctype_digit($exp) || (int) $exp < time()) return null;
        $payload = $id . '.' . $exp;
        if (!hash_equals(self::sign($payload), $sig)) return null;
        return (int) $id;
    }

    public static function currentId(): ?int
    {
        return self::verify($_COOKIE[self::COOKIE] ?? null);
    }

    public static function currentUser(): ?array
    {
        $id = self::currentId();
        if ($id === null) return null;
        try {
            $stmt = (new self())->pdo()->prepare('SELECT id, username, last_login_at FROM admins WHERE id = ?');
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function setCookie(int $adminId): void
    {
        if (headers_sent()) return;
        setcookie(self::COOKIE, self::issue($adminId), [
            'expires' => time() + 86400 * 7, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        ]);
    }

    public static function clearCookie(): void
    {
        // 原生 setcookie 在框架已开始输出时会被 headers_sent() 挡掉，导致退出登录后仍能访问后台。
        // 走 ThinkPHP Cookie 门面，由响应对象统一写 Set-Cookie。
        \think\facade\Cookie::delete(self::COOKIE, ['path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
    }

    public static function csrfToken(): string
    {
        $t = $_COOKIE[self::CSRF_COOKIE] ?? '';
        if (!is_string($t) || !preg_match('/^[a-f0-9]{32}$/', $t)) {
            $t = bin2hex(random_bytes(16));
            if (!headers_sent()) setcookie(self::CSRF_COOKIE, $t, [
                'expires' => time() + 86400, 'path' => '/', 'httponly' => false, 'samesite' => 'Lax',
            ]);
        }
        return $t;
    }

    public static function checkCsrf(?string $token): bool
    {
        $cookie = $_COOKIE[self::CSRF_COOKIE] ?? '';
        return is_string($token) && is_string($cookie) && $cookie !== '' && hash_equals($cookie, $token);
    }

    /** 登录失败计数：IP 每小时 10 次锁定 */
    public static function loginFail(string $ipHash): void
    {
        $self = new self();
        $self->exec(
            'INSERT INTO rate_counters(scope,scope_key,window,action,cnt,updated_at) VALUES(?,?,?,?,1,?)
             ON CONFLICT(scope,scope_key,window,action) DO UPDATE SET cnt = cnt + 1, updated_at = excluded.updated_at',
            ['admin_login', $ipHash, gmdate('Y-m-d-H'), 'fail', now_utc()]
        );
    }

    public static function loginLocked(string $ipHash): bool
    {
        $row = (new self())->one(
            'SELECT cnt FROM rate_counters WHERE scope = ? AND scope_key = ? AND window = ? AND action = ?',
            ['admin_login', $ipHash, gmdate('Y-m-d-H'), 'fail']
        );
        return (int) ($row['cnt'] ?? 0) >= 10;
    }

    public static function log(int $adminId, string $kind, string $message, bool $ok = true): void
    {
        try {
            (new self())->exec(
                'INSERT INTO logs(kind,ok,message,ip_hash,created_at) VALUES(?,?,?,?,?)',
                [$kind, $ok ? 1 : 0, $message, ip_hash(client_ip()), now_utc()]
            );
        } catch (\Throwable $e) {
        }
    }
}
