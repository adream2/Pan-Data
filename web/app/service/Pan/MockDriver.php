<?php
declare(strict_types=1);

namespace app\service\Pan;

/**
 * 模拟驱动：无需真实 CLI，用于本地端到端验证转存闭环。
 * 通过环境变量 PANSOU_MOCK_FAIL=1 可模拟失败，便于验证失败分支。
 */
final class MockDriver implements DriverInterface
{
    public function setContext(string $accountId, TokenSet $token): void
    {
        // 模拟模式无需上下文
    }

    public function authorizeUrl(string $accountId): string
    {
        // 模拟模式没有真实 OAuth 端点，禁止返回看似真实的链接误导用户。
        throw new PanException('当前为模拟模式，无需获取授权链接：请在下方输入任意授权码（如 mock123）即可完成模拟授权。');
    }

    public function pollAuth(string $accountId): ?TokenSet
    {
        // 模拟模式没有真实授权页，由后台「一键完成模拟授权」直接走 exchangeCode。
        return null;
    }

    public function exchangeCode(string $accountId, string $code): TokenSet
    {
        if (trim($code) === '') throw new PanException('授权码不能为空');
        return new TokenSet(
            'mock-access-' . substr(hash('sha256', $code), 0, 16),
            'mock-refresh-' . substr(hash('sha256', $accountId . $code), 0, 16),
            time() + 86400,
            time() + 2592000,
            'drive',
            'mock-user-' . $accountId,
            'mock-device'
        );
    }

    public function refresh(string $accountId): TokenSet
    {
        return new TokenSet(
            'mock-access-refreshed-' . $accountId,
            'mock-refresh-' . $accountId,
            time() + 86400,
            time() + 2592000,
            'drive',
            'mock-user-' . $accountId
        );
    }

    public function readBackToken(string $accountId): ?TokenSet
    {
        return null;
    }

    public function saveAs(string $shareUrl, ?string $passcode, string $targetDir): SaveAsResult
    {
        if ((string) getenv('PANSOU_MOCK_FAIL') === '1') {
            throw new PanException('模拟转存失败', true);
        }
        if (!preg_match('#^https?://#i', $shareUrl)) throw new PanException('分享链接格式无效');
        $taskId = 'mocktask' . substr(hash('sha256', $shareUrl . microtime(true)), 0, 16);
        return new SaveAsResult($taskId, '', 1); // 处理中，需 status 轮询
    }

    public function status(string $taskId): TaskStatus
    {
        if ((string) getenv('PANSOU_MOCK_FAIL') === '1') {
            return new TaskStatus(3, '', '模拟任务失败');
        }
        // mock 下 taskId 内嵌 fid：mocktask<hash>，fid 用确定性派生
        $fid = 'mockfid-' . substr(hash('sha256', $taskId), 0, 16);
        return new TaskStatus(2, $fid); // 立即成功
    }

    public function createShare(string $fid, int $expiredType = 2): ShareResult
    {
        if ($fid === '') throw new PanException('文件 ID 不能为空');
        $suffix = substr(hash('sha256', $fid . $expiredType), 0, 12);
        return new ShareResult(
            'mockshare-' . $suffix,
            'https://pan.quark.cn/s/mock' . $suffix,
            ''
        );
    }
}
