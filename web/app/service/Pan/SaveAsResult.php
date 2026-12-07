<?php
declare(strict_types=1);

namespace app\service\Pan;

/** saveAs 返回的异步任务结果 */
final class SaveAsResult
{
    public function __construct(
        public readonly string $taskId = '',
        public readonly string $fid = '',
        public readonly int $status = 0,     // 0待处理 1处理中 2成功 3失败 4暂停
        public readonly string $error = '',
    ) {
    }

    public function isDone(): bool
    {
        return $this->status === 2;
    }

    public static function fromArray(array $a): self
    {
        return new self(
            (string) ($a['task_id'] ?? $a['taskId'] ?? ''),
            (string) ($a['fid'] ?? ''),
            (int) ($a['status'] ?? 0),
            (string) ($a['error'] ?? $a['message'] ?? ''),
        );
    }
}
