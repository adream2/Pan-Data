<?php
declare(strict_types=1);

namespace app\service\Pan;

/** createShare 返回的分享结果 */
final class ShareResult
{
    public function __construct(
        public readonly string $shareId = '',
        public readonly string $shareUrl = '',
        public readonly string $passcode = '',
    ) {
    }

    public static function fromArray(array $a): self
    {
        return new self(
            (string) ($a['share_id'] ?? $a['shareId'] ?? ''),
            (string) ($a['share_url'] ?? $a['url'] ?? ''),
            (string) ($a['passcode'] ?? $a['pwd'] ?? ''),
        );
    }
}
