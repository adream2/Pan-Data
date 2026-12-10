<?php
declare(strict_types=1);

namespace app\service;

use app\service\Pan\DriverFactory;
use app\service\Pan\PanException;
use app\service\Pan\SaveAsResult;
use app\service\Pan\TaskStatus;

/**
 * 转存队列：入队 → worker 消费 → 生成 1 天分享链接。
 * 状态：pending / processing / active / failed。失败不自动重试。
 */
class TransferService
{
    use SqlTrait;

    private const POLL_MAX = 10;      // 单轮最多轮询次数
    private const POLL_SLEEP = 3;     // 轮询间隔（秒）

    public function __construct()
    {
        $this->ensureSchema();
    }

    /** 兼容旧库：补 task_id 列（异步任务 ID 需跨 worker 轮次持久化） */
    private function ensureSchema(): void
    {
        $cols = array_column($this->rows('PRAGMA table_info(transfers)'), 'name');
        if (!in_array('task_id', $cols, true)) {
            $this->exec('ALTER TABLE transfers ADD COLUMN task_id TEXT');
        }
    }

    /**
     * 入队：建 pending 记录。由后台选品调用（无感拉新，非用户触发）。
     * account_id 用 0 占位，worker 选号后回填。
     */
    public function enqueue(string $resourceId): int
    {
        if ($resourceId === '') throw new \InvalidArgumentException('资源 ID 不能为空');
        $res = $this->one('SELECT id FROM resources WHERE id = ? AND hidden = 0', [$resourceId]);
        if ($res === null) throw new \RuntimeException('资源不存在或已下架');

        // 去重：已有有效链接，或已有未完成任务（pending/processing）则不重复入队
        if ((new PromoLinkService())->activeLink($resourceId) !== null) {
            throw new \RuntimeException('该资源已有有效拉新链接');
        }
        $pending = $this->one(
            "SELECT id FROM transfers WHERE resource_id = ? AND status IN ('pending','processing') LIMIT 1",
            [$resourceId]
        );
        if ($pending !== null) throw new \RuntimeException('该资源已在拉新队列中');

        $now = now_utc();
        $this->exec(
            "INSERT INTO transfers(resource_id,account_id,status,created_at,updated_at)
             VALUES(?,0,'pending',?,?)",
            [$resourceId, $now, $now]
        );
        return (int) $this->pdo()->lastInsertId();
    }

    /**
     * worker 批量消费。返回 {processed, success, failed, skipped}。
     * 每轮按 id 正序取 pending/可恢复 processing 任务。
     */
    public function process(int $limit = 20): array
    {
        $limit = max(1, min(200, $limit));
        $stats = ['processed' => 0, 'success' => 0, 'failed' => 0, 'skipped' => 0];

        // 取出待处理 + 可恢复的中断任务：
        // - 有 task_id 的 processing：立即恢复（中断点可续查）
        // - 无 task_id 的 processing：超过 10 分钟才恢复，避免与正常运行中的 worker 撞车
        //   （FPM 超时/进程重启可能卡在这里，不恢复就永远烂尾）
        $stale = gmdate('Y-m-d\TH:i:s\Z', time() - 600);
        $rows = $this->rows(
            "SELECT t.*, r.mirrors_json, r.share_url AS main_url, r.provider AS main_provider
             FROM transfers t LEFT JOIN resources r ON r.id = t.resource_id
             WHERE t.status = 'pending'
                OR (t.status = 'processing' AND t.task_id IS NOT NULL AND t.task_id != '')
                OR (t.status = 'processing' AND (t.task_id IS NULL OR t.task_id = '') AND t.updated_at < ?)
             ORDER BY t.id ASC LIMIT " . $limit,
            [$stale]
        );

        $driver = DriverFactory::make();
        $rate = new RateLimitService();
        $accountSvc = new AccountService();

        foreach ($rows as $row) {
            $id = (int) $row['id'];

            // 领取：标 processing（原子 CAS，防多 worker 重复消费）
            $claimed = $this->exec(
                "UPDATE transfers SET status='processing', updated_at=? WHERE id=? AND status IN ('pending','processing')",
                [now_utc(), $id]
            );
            if ($claimed === 0) { $stats['skipped']++; continue; }

            try {
                $result = $this->runOne($row, $driver, $rate, $accountSvc);
                if ($result) {
                    $stats['success']++;
                } else {
                    // 返回 false = 冷却中/限流等软跳过，退回 pending 等下一轮，不计失败
                    $this->exec("UPDATE transfers SET status='pending', updated_at=? WHERE id=?", [now_utc(), $id]);
                    $stats['skipped']++;
                }
            } catch (\Throwable $e) {
                $noRetry = $e instanceof PanException && $e->noRetry;
                $this->fail($id, $e->getMessage());
                if ($noRetry && (int) $row['account_id'] > 0) {
                    $accountSvc->markFailure((int) $row['account_id'], $e->getMessage());
                }
                $stats['failed']++;
            }
            $stats['processed']++;
        }

        return $stats;
    }

    /**
     * 执行单个任务。返回 true=成功；false=软跳过（冷却/限流/无可用号）。
     * 抛异常=硬失败（链接无效/CLI 报错）。
     */
    private function runOne(array $row, $driver, RateLimitService $rate, AccountService $accountSvc): bool
    {
        $id = (int) $row['id'];
        $resourceId = (string) $row['resource_id'];

        // 1. 候选账号（冷却间隔已在 pickOne 内判断，未到间隔返回 null → 软跳过）
        $account = $accountSvc->pickOne();
        if ($account === null) return false;
        $accountId = (int) $account['id'];

        // 2. worker 内二次校验额度层（防刷层已在入队时占位，此处不再重复查）
        $check = $rate->checkQuota($accountId);
        if (!$check['ok']) return false;

        // 3. 回填账号
        $this->exec('UPDATE transfers SET account_id=?, updated_at=? WHERE id=?', [$accountId, now_utc(), $id]);

        // 4. 找 quark 分享链接
        $link = $this->findQuarkLink($row);
        if ($link === null) throw new PanException('该资源无夸克网盘分享链接');
        [$shareUrl, $passcode] = $link;

        // 5. 确保 token 可用（过期则刷新），并注入驱动上下文
        $token = $accountSvc->usableToken($account);
        $driver->setContext((string) $accountId, $token);

        // 6. 转存（支持中断恢复：已有 task_id 时直接查状态）
        $taskId = (string) ($row['task_id'] ?? '');
        $fid = '';
        if ($taskId === '') {
            $save = $driver->saveAs($shareUrl, $passcode, '');
            $taskId = $save->taskId;
            $fid = $save->fid;
            if ($fid === '' && $taskId !== '') {
                $this->exec('UPDATE transfers SET task_id=?, updated_at=? WHERE id=?', [$taskId, now_utc(), $id]);
            }
        }

        // 7. 轮询异步任务直到拿到 fid（有上限，避免 worker 长时间阻塞）
        if ($fid === '' && $taskId !== '') {
            $status = $driver->status($taskId);
            for ($i = 0; $i < self::POLL_MAX && !$status->isTerminal(); $i++) {
                sleep(self::POLL_SLEEP);
                $status = $driver->status($taskId);
            }
            if ($status->status === 3 || $status->status === 4) {
                throw new PanException('转存任务失败：' . ($status->error ?: 'errno=' . $status->status), true);
            }
            if ($status->status !== 2) return false; // 未完成，保留 task_id 下轮继续
            $fid = $status->fid;
        }
        if ($fid === '') throw new PanException('转存未返回文件 ID');

        // 8. 建 1 天有效分享（expiredType=2）
        $share = $driver->createShare($fid, 2);

        // 9. 写回成功状态 + 回填资源表（无感替换主链接）
        $now = now_utc();
        $expires = gmdate('Y-m-d\TH:i:s\Z', time() + 86400);
        $this->exec(
            "UPDATE transfers SET status='active', share_id=?, share_url=?, passcode=?,
             expires_at=?, error_msg='', task_id='', updated_at=? WHERE id=?",
            [$share->shareId, $share->shareUrl, $share->passcode, $expires, $now, $id]
        );
        (new PromoLinkService())->apply($resourceId, $share->shareUrl, $share->passcode, $expires);

        // 10. 记账：账号额度 + 全局额度 + 统计
        $accountSvc->markSuccess($accountId);
        $rate->hit();
        StatsService::trackTransfer($id, 'success');

        return true;
    }

    /** 从 mirrors_json 筛 provider=quark 的链接；无镜像时回退主链接 */
    private function findQuarkLink(array $row): ?array
    {
        $mirrors = json_decode((string) ($row['mirrors_json'] ?? '[]'), true);
        if (is_array($mirrors)) {
            foreach ($mirrors as $m) {
                if (!is_array($m)) continue;
                if (($m['provider'] ?? '') === 'quark' && !empty($m['share_url'])) {
                    return [(string) $m['share_url'], (string) ($m['pwd'] ?? '') ?: null];
                }
            }
        }
        if (($row['main_provider'] ?? '') === 'quark' && !empty($row['main_url'])) {
            return [(string) $row['main_url'], null];
        }
        return null;
    }

    /** 前台轮询状态：只暴露安全字段 */
    public function status(int $transferId): array
    {
        $row = $this->one(
            'SELECT t.id, t.status, t.share_url, t.passcode, t.expires_at, t.error_msg, t.created_at,
                    r.title
             FROM transfers t LEFT JOIN resources r ON r.id = t.resource_id WHERE t.id = ?',
            [$transferId]
        );
        if ($row === null) return ['ok' => false, 'msg' => '任务不存在'];
        return [
            'ok' => true,
            'id' => (int) $row['id'],
            'status' => $row['status'],
            'share_url' => $row['share_url'] ?: '',
            'passcode' => $row['passcode'] ?: '',
            'expires_at' => $row['expires_at'] ?: '',
            'error_msg' => $row['status'] === 'failed' ? ($row['error_msg'] ?: '转存失败') : '',
            'title' => $row['title'] ?: '',
        ];
    }

    /** 失败处理：写错误 + 统计，不自动重试 */
    public function fail(int $transferId, string $reason): void
    {
        $this->exec(
            "UPDATE transfers SET status='failed', error_msg=?, task_id='', updated_at=? WHERE id=?",
            [mb_substr($reason, 0, 500), now_utc(), $transferId]
        );
        StatsService::trackTransfer($transferId, 'failed');
    }

    /** 手动兜底：管理员指定账号立即处理一条（跳过冷却间隔） */
    public function runManually(int $transferId, ?int $accountId = null): array
    {
        $row = $this->one(
            "SELECT t.*, r.mirrors_json, r.share_url AS main_url, r.provider AS main_provider
             FROM transfers t LEFT JOIN resources r ON r.id = t.resource_id WHERE t.id = ?",
            [$transferId]
        );
        if ($row === null) return ['ok' => false, 'msg' => '任务不存在'];
        if (!in_array($row['status'], ['pending', 'failed', 'processing'], true)) {
            return ['ok' => false, 'msg' => '仅待处理/失败/处理中的任务可手动执行'];
        }

        $this->exec("UPDATE transfers SET status='processing', error_msg='', updated_at=? WHERE id=?", [now_utc(), $transferId]);
        $accountSvc = new AccountService();
        $account = $accountId !== null ? $accountSvc->get($accountId) : $accountSvc->pickOne();
        if ($account === null) {
            $this->fail($transferId, '无可用网盘账号（检查授权/额度/冷却）');
            return ['ok' => false, 'msg' => '无可用网盘账号'];
        }

        try {
            // 手动模式绕过冷却间隔：临时把 last_success_at 清空再选（不影响 DB 持久状态）
            $row['task_id'] = ''; // 手动重跑不复用旧任务
            $ok = $this->runOneWithAccount($row, $account, $accountSvc);
            return $ok
                ? ['ok' => true, 'msg' => '转存成功，分享链接已生成']
                : ['ok' => false, 'msg' => '执行被限流或无可用账号，请稍后重试'];
        } catch (\Throwable $e) {
            $this->fail($transferId, $e->getMessage());
            if ($e instanceof PanException && $e->noRetry) $accountSvc->markFailure((int) $account['id'], $e->getMessage());
            return ['ok' => false, 'msg' => $e->getMessage()];
        }
    }

    /** 与 runOne 类似但使用指定账号、跳过限流与冷却（手动接管通道） */
    private function runOneWithAccount(array $row, array $account, AccountService $accountSvc): bool
    {
        $id = (int) $row['id'];
        $resourceId = (string) $row['resource_id'];
        $accountId = (int) $account['id'];
        $this->exec('UPDATE transfers SET account_id=?, updated_at=? WHERE id=?', [$accountId, now_utc(), $id]);

        $link = $this->findQuarkLink($row);
        if ($link === null) throw new PanException('该资源无夸克网盘分享链接');
        [$shareUrl, $passcode] = $link;

        $token = $accountSvc->usableToken($account);
        $driver = DriverFactory::make();
        $driver->setContext((string) $accountId, $token);

        $save = $driver->saveAs($shareUrl, $passcode, '');
        $fid = $save->fid;
        $taskId = $save->taskId;
        if ($fid === '' && $taskId !== '') {
            $status = $driver->status($taskId);
            for ($i = 0; $i < self::POLL_MAX && !$status->isTerminal(); $i++) {
                sleep(self::POLL_SLEEP);
                $status = $driver->status($taskId);
            }
            if ($status->status === 3 || $status->status === 4) throw new PanException('转存任务失败：' . $status->error);
            if ($status->status !== 2) throw new PanException('转存任务尚未完成，请再次重试');
            $fid = $status->fid;
        }
        if ($fid === '') throw new PanException('转存未返回文件 ID');

        $share = $driver->createShare($fid, 2);
        $expires = gmdate('Y-m-d\TH:i:s\Z', time() + 86400);
        $this->exec(
            "UPDATE transfers SET status='active', share_id=?, share_url=?, passcode=?,
             expires_at=?, error_msg='', task_id='', updated_at=? WHERE id=?",
            [$share->shareId, $share->shareUrl, $share->passcode, $expires, now_utc(), $id]
        );
        (new PromoLinkService())->apply($resourceId, $share->shareUrl, $share->passcode, $expires);
        $accountSvc->markSuccess($accountId);
        StatsService::trackTransfer($id, 'success');
        return true;
    }

    /**
     * 删除选中的任务/记录（仅清本地 transfers 行）。
     * 不影响详情页链接：有效链接存在 resources.promo_* 列，过期由展示层判断回退。
     * 官方 API 不提供撤销/删除网盘文件能力，这里也不碰网盘。
     */
    public function deleteRecords(array $ids): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) return 0;
        $ph = implode(',', array_fill(0, count($ids), '?'));
        return $this->exec("DELETE FROM transfers WHERE id IN ($ph)", $ids);
    }

    /** 按状态清空记录；$status=null 表示全部。返回删除条数。 */
    public function clearRecords(?string $status): int
    {
        if ($status !== null && !in_array($status, ['pending', 'processing', 'active', 'failed'], true)) {
            throw new \InvalidArgumentException('无效的状态筛选');
        }
        return $status === null
            ? $this->exec('DELETE FROM transfers')
            : $this->exec('DELETE FROM transfers WHERE status = ?', [$status]);
    }
}
