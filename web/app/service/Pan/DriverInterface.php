<?php
declare(strict_types=1);

namespace app\service\Pan;

/**
 * 网盘驱动接口。真实实现为 QuarkCliDriver（官方 CLI），
 * MockDriver 用于无 CLI 环境的端到端验证。
 */
interface DriverInterface
{
    /** worker 选号后注入账号上下文（saveAs/status/createShare 无 accountId 参数） */
    public function setContext(string $accountId, TokenSet $token): void;

    /** 生成授权页 URL（CLI login 通常返回链接，管理员在浏览器完成授权） */
    public function authorizeUrl(string $accountId): string;

    /** 用授权码换取 TokenSet（CLI login --token <auth_code>） */
    public function exchangeCode(string $accountId, string $code): TokenSet;

    /**
     * 查询浏览器授权结果并直接换 token（可视化授权向导自动轮询用）。
     * 返回 null 表示用户尚未在授权页完成操作；不支持自动轮询的驱动也返回 null。
     */
    public function pollAuth(string $accountId): ?TokenSet;

    /** 刷新 TokenSet */
    public function refresh(string $accountId): TokenSet;

    /** 读取 CLI config 目录中已轮换的 token（可选，未实现返回 null） */
    public function readBackToken(string $accountId): ?TokenSet;

    /** 转存他人分享到管理员账号，返回异步任务 */
    public function saveAs(string $shareUrl, ?string $passcode, string $targetDir): SaveAsResult;

    /** 轮询异步任务状态 */
    public function status(string $taskId): TaskStatus;

    /** 给已转存的文件建 1 天有效公开分享 */
    public function createShare(string $fid, int $expiredType = 2): ShareResult;
}
