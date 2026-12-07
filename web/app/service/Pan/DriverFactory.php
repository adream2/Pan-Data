<?php
declare(strict_types=1);

namespace app\service\Pan;

final class DriverFactory
{
    /**
     * 默认 PHP 原生 HTTP 直连官方接口（零 node 依赖）。
     * PANSOU_PAN_DRIVER=mock 模拟验证；=cli 保留旧 CLI 驱动（需 node，不推荐）。
     */
    public static function make(): DriverInterface
    {
        return match (self::mode()) {
            'mock' => new MockDriver(),
            'cli' => new QuarkCliDriver(),
            default => new QuarkHttpDriver(),
        };
    }

    public static function mode(): string
    {
        // 后台「运维中心」一键切换优先；未设置时回退启动环境变量。
        $stored = setting('pan.driver', null);
        $raw = $stored !== null && $stored !== ''
            ? (string) $stored
            : (string) (getenv('PANSOU_PAN_DRIVER') ?: 'http');
        $mode = strtolower(trim($raw));
        return in_array($mode, ['mock', 'test'], true) ? 'mock'
            : ($mode === 'cli' ? 'cli' : 'http');
    }
}
