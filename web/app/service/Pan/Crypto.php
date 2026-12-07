<?php
declare(strict_types=1);

namespace app\service\Pan;

/**
 * OAuth token 加解密：AES-256-GCM。
 * 密钥优先级：环境变量 OAUTH_ENC_KEY（32 字节）> storage/oauth.key（本地开发自动生成）。
 * 密钥不入库、不进打包（storage/ 已被 pack_web.py 排除，oauth.key 不随包分发）。
 */
final class Crypto
{
    private const KEY_FILE = 'oauth.key';

    private static function key(): string
    {
        $env = getenv('OAUTH_ENC_KEY') ?: '';
        if ($env !== '') {
            $raw = base64_decode($env, true);
            // 允许 base64 编码的 32 字节密钥，或裸 32 字节字符串
            $key = ($raw !== false && strlen($raw) === 32) ? $raw : $env;
            if (strlen($key) !== 32) {
                throw new PanException('OAUTH_ENC_KEY 必须为 32 字节（或 base64 编码后的 32 字节）');
            }
            return $key;
        }

        $path = storage_path(self::KEY_FILE);
        if (is_file($path)) {
            $key = trim((string) file_get_contents($path));
            if (strlen($key) === 32) return $key;
        }
        // 本地开发/首次部署自动生成；生产应显式设置 OAUTH_ENC_KEY
        $key = bin2hex(random_bytes(16)); // 32 个十六进制字符
        file_put_contents($path, $key, LOCK_EX);
        @chmod($path, 0600);
        return $key;
    }

    public static function encrypt(string $plain): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($ct === false) throw new PanException('token 加密失败');
        return 'v1.' . base64_encode($iv) . '.' . base64_encode($tag) . '.' . base64_encode($ct);
    }

    public static function decrypt(string $payload): string
    {
        $parts = explode('.', $payload);
        if (count($parts) !== 4 || $parts[0] !== 'v1') throw new PanException('token 密文格式无效');
        $iv = base64_decode($parts[1], true);
        $tag = base64_decode($parts[2], true);
        $ct = base64_decode($parts[3], true);
        if ($iv === false || $tag === false || $ct === false) throw new PanException('token 密文损坏');
        $plain = openssl_decrypt($ct, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($plain === false) throw new PanException('token 解密失败（密钥可能已变更）');
        return $plain;
    }

    /** 解密为 TokenSet；空串返回空 TokenSet */
    public static function decryptToken(string $payload): TokenSet
    {
        if ($payload === '') return new TokenSet();
        return TokenSet::fromArray(json_decode(self::decrypt($payload), true) ?: []);
    }

    public static function encryptToken(TokenSet $token): string
    {
        return self::encrypt($token->toJson());
    }
}
