<?php
declare(strict_types=1);

namespace app\service\Pan;

/** 网盘驱动层异常。message 可直接展示给管理员，前台需做泛化处理。 */
class PanException extends \RuntimeException
{
    /** 是否属于不可重试错误（限流/空间不足/凭证失效） */
    public readonly bool $noRetry;

    public function __construct(string $message, bool $noRetry = false, int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
        $this->noRetry = $noRetry;
    }
}
