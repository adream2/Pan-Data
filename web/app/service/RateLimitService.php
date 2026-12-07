<?php
declare(strict_types=1);

namespace app\service;

/**
 * 转存频次控制：三层五道，按序短路。
 * 全局每日 → 账号每日 → IP 小时 → 会话小时 → 单资源小时。
 * 计数落 rate_counters，UPSERT 原子累加。
 */
class RateLimitService
{
    use SqlTrait;

    private const ACTION = 'transfer';

    /**
     * @return array{ok:bool, reason:string, retry_after:int}
     */
    public function check(string $ipHash, string $sessionId, string $resourceId, ?int $accountId = null): array
    {
        if ((string) setting('limit.enabled', '1') !== '1') {
            return ['ok' => true, 'reason' => '', 'retry_after' => 0];
        }

        $day = gmdate('Y-m-d');
        $hour = gmdate('Y-m-d\TH');

        // 1. 全局每日
        $globalDaily = (int) setting('limit.global_daily', 300);
        if ($globalDaily > 0) {
            $used = $this->count('global', 'all', $day);
            if ($used >= $globalDaily) {
                return $this->deny('今日转存额度已用完，请明天再来', $this->secondsUntilUtcMidnight());
            }
        }

        // 2. 账号每日（选号前未知账号时跳过，worker 二次校验会覆盖）
        if ($accountId !== null) {
            $acc = $this->one('SELECT used_today, daily_limit FROM pan_accounts WHERE id = ?', [$accountId]);
            if ($acc !== null && (int) $acc['used_today'] >= (int) $acc['daily_limit']) {
                return $this->deny('今日转存额度已用完，请明天再来', $this->secondsUntilUtcMidnight());
            }
        }

        // 3. IP 每小时
        $ipHour = (int) setting('limit.ip_hour', 10);
        if ($ipHour > 0 && $ipHash !== '') {
            $used = $this->count('ip', $ipHash, $hour);
            if ($used >= $ipHour) {
                return $this->deny('操作过于频繁，请稍后再试', $this->secondsUntilNextHour());
            }
        }

        // 4. 会话每小时
        $sessionHour = (int) setting('limit.session_hour', 15);
        if ($sessionHour > 0 && $sessionId !== '') {
            $used = $this->count('session', $sessionId, $hour);
            if ($used >= $sessionHour) {
                return $this->deny('操作过于频繁，请稍后再试', $this->secondsUntilNextHour());
            }
        }

        // 5. 单资源每小时
        $resHour = (int) setting('limit.per_resource_hour', 5);
        if ($resHour > 0 && $resourceId !== '') {
            $used = $this->count('resource', $resourceId, $hour);
            if ($used >= $resHour) {
                return $this->deny('该资源转存过于频繁，请稍后再试', $this->secondsUntilNextHour());
            }
        }

        return ['ok' => true, 'reason' => '', 'retry_after' => 0];
    }

    /**
     * worker 专用：只校验全局/账号额度层。
     * 防刷三道（IP/会话/资源）已在入队时占位，worker 不能再查，否则会被自己占位的计数挡住，
     * 导致已入队任务永远软跳过、要等窗口过期才能处理。
     */
    public function checkQuota(?int $accountId = null): array
    {
        if ((string) setting('limit.enabled', '1') !== '1') {
            return ['ok' => true, 'reason' => '', 'retry_after' => 0];
        }
        $globalDaily = (int) setting('limit.global_daily', 300);
        if ($globalDaily > 0 && $this->count('global', 'all', gmdate('Y-m-d')) >= $globalDaily) {
            return $this->deny('今日转存额度已用完', $this->secondsUntilUtcMidnight());
        }
        if ($accountId !== null) {
            $acc = $this->one('SELECT used_today, daily_limit FROM pan_accounts WHERE id = ?', [$accountId]);
            if ($acc !== null && (int) $acc['used_today'] >= (int) $acc['daily_limit']) {
                return $this->deny('账号今日额度已用完', $this->secondsUntilUtcMidnight());
            }
        }
        return ['ok' => true, 'reason' => '', 'retry_after' => 0];
    }

    /**
     * 入队时占位：累加 IP/会话/资源三层防刷计数。
     * 必须在 check 通过后、入队成功时立即调用，否则用户狂点会在 worker 处理前堆积大量 pending。
     */
    public function reserve(string $ipHash, string $sessionId, string $resourceId): void
    {
        if ((string) setting('limit.enabled', '1') !== '1') return;
        $hour = gmdate('Y-m-d\TH');
        if ($ipHash !== '') $this->bump('ip', $ipHash, $hour);
        if ($sessionId !== '') $this->bump('session', $sessionId, $hour);
        if ($resourceId !== '') $this->bump('resource', $resourceId, $hour);
    }

    /** 转存成功后累加全局每日计数（账号层由 markSuccess、防刷层由 reserve 负责） */
    public function hit(): void
    {
        if ((string) setting('limit.enabled', '1') !== '1') return;
        $this->bump('global', 'all', gmdate('Y-m-d'));
    }

    public function dailyUsed(string $scope, string $key, string $window): int
    {
        return $this->count($scope, $key, $window);
    }

    public function resetWindow(string $scope, string $key, string $window): void
    {
        $this->exec('DELETE FROM rate_counters WHERE scope=? AND scope_key=? AND window=?', [$scope, $key, $window]);
    }

    /** 清理过期窗口（cron 每日） */
    public function prune(): int
    {
        $cutoff = gmdate('Y-m-d\TH', time() - 86400 * 2);
        return $this->exec('DELETE FROM rate_counters WHERE window < ?', [$cutoff]);
    }

    // ---------------------------------------------------------------------

    private function count(string $scope, string $key, string $window): int
    {
        $row = $this->one(
            'SELECT cnt FROM rate_counters WHERE scope=? AND scope_key=? AND window=? AND action=?',
            [$scope, $key, $window, self::ACTION]
        );
        return $row === null ? 0 : (int) $row['cnt'];
    }

    private function bump(string $scope, string $key, string $window): void
    {
        $this->exec(
            "INSERT INTO rate_counters(scope,scope_key,window,action,cnt,updated_at)
             VALUES(?,?,?,?,1,?)
             ON CONFLICT(scope,scope_key,window,action)
             DO UPDATE SET cnt = cnt + 1, updated_at = excluded.updated_at",
            [$scope, $key, $window, self::ACTION, now_utc()]
        );
    }

    private function deny(string $reason, int $retryAfter): array
    {
        return ['ok' => false, 'reason' => $reason, 'retry_after' => max(1, $retryAfter)];
    }

    private function secondsUntilNextHour(): int
    {
        return 3600 - ((int) gmdate('i') * 60 + (int) gmdate('s'));
    }

    private function secondsUntilUtcMidnight(): int
    {
        return 86400 - ((int) gmdate('H') * 3600 + (int) gmdate('i') * 60 + (int) gmdate('s'));
    }
}
