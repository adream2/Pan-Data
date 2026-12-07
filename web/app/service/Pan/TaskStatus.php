<?php
declare(strict_types=1);

namespace app\service\Pan;

/** task-query 轮询状态 */
final class TaskStatus
{
    public function __construct(
        public readonly int $status = 0,
        public readonly string $fid = '',
        public readonly string $error = '',
    ) {
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, [2, 3, 4], true);
    }

    public static function fromArray(array $a): self
    {
        return new self(
            (int) ($a['status'] ?? 0),
            (string) ($a['fid'] ?? ''),
            (string) ($a['error'] ?? $a['message'] ?? ''),
        );
    }
}
