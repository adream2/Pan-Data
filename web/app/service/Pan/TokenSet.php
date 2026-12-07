<?php
declare(strict_types=1);

namespace app\service\Pan;

/** 夸克 OAuth TokenSet（对应 pan_accounts.oauth_token_enc 解密后的 JSON） */
final class TokenSet
{
    public function __construct(
        public readonly string $accessToken = '',
        public readonly string $refreshToken = '',
        public readonly int $accessTokenExpiredAt = 0,
        public readonly int $refreshTokenExpiredAt = 0,
        public readonly string $scope = '',
        public readonly string $userId = '',
        public readonly string $serverDeviceId = '',
    ) {
    }

    public static function fromArray(array $a): self
    {
        return new self(
            (string) ($a['access_token'] ?? ''),
            (string) ($a['refresh_token'] ?? ''),
            (int) ($a['access_token_expired_at'] ?? 0),
            (int) ($a['refresh_token_expired_at'] ?? 0),
            (string) ($a['scope'] ?? ''),
            (string) ($a['user_id'] ?? ''),
            (string) ($a['server_device_id'] ?? ''),
        );
    }

    public function toArray(): array
    {
        return [
            'access_token' => $this->accessToken,
            'refresh_token' => $this->refreshToken,
            'access_token_expired_at' => $this->accessTokenExpiredAt,
            'refresh_token_expired_at' => $this->refreshTokenExpiredAt,
            'scope' => $this->scope,
            'user_id' => $this->userId,
            'server_device_id' => $this->serverDeviceId,
        ];
    }

    public function toJson(): string
    {
        return json_encode($this->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** token 是否缺失或已过期（提前 60 秒，避免临界失败） */
    public function isAccessTokenExpired(): bool
    {
        return $this->accessToken === '' || $this->accessTokenExpiredAt <= time() + 60;
    }

    public function canRefresh(): bool
    {
        return $this->refreshToken !== '' && $this->refreshTokenExpiredAt > time() + 60;
    }
}
