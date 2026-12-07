<?php
declare(strict_types=1);

namespace app\service;

/**
 * 按需维护：把原本靠 cron 跑的轻任务改成「有真实用户访问时顺带做」。
 *
 * 设计原则：
 * 1. 全程静默失败，任何异常都不能阻塞页面；
 * 2. 每类动作都有节流，避免高频访问把账号额度跑光；
 * 3. 只认真人访问，爬虫 / 站长自己的访问不触发；
 * 4. 重活（调夸克接口转存）放到响应结束后执行，用户不用等。
 */
class HousekeepingService
{
    use SqlTrait;

    /** 每次 Web 请求调用。内部自行节流，重复调用几乎零成本。 */
    public function onRequest(string $path): void
    {
        try {
            $this->dailyOnce();
        } catch (\Throwable $e) {
            // 静默
        }

        // 响应发送后再消费队列：注册 shutdown 回调，不阻塞当前请求。
        // 只对前台真人访问生效；后台 / API / cron / 安装页不触发。
        if ($this->isFrontendVisit($path)) {
            register_shutdown_function(function (): void {
                try {
                    $this->pumpOnce();
                } catch (\Throwable $e) {
                    // 静默
                }
            });
        }
    }

    /** 详情页被访问时调用：资源没有被我们的链接覆盖就按需入队。 */
    public function onDetail(string $resourceId): void
    {
        try {
            $this->enqueueVisit($resourceId);
        } catch (\Throwable $e) {
            // 静默
        }
    }

    // ---------------------------------------------------------------------

    /** 当天第一次请求：重置账号额度、解封冷却账号、清理过期计数与明细 */
    private function dailyOnce(): void
    {
        $today = gmdate('Y-m-d');
        if ((string) setting('ops.last_daily_run', '') === $today) return;

        (new AccountService())->resetDaily();
        (new RateLimitService())->prune();
        (new StatsService())->prune();
        $this->saveSetting('ops', 'last_daily_run', $today);
    }

    /**
     * 详情页按需入队。
     * 每天限量，避免热门页面把账号额度瞬间吃光；去重由 PromoService/TransferService 负责。
     */
    private function enqueueVisit(string $resourceId): void
    {
        if ($resourceId === '' || !$this->promoActive()) return;
        if (!$this->isRealVisitor()) return;

        $day = gmdate('Y-m-d');
        if ((string) setting('ops.promo_visit_day', '') !== $day) {
            $this->saveSetting('ops', 'promo_visit_day', $day);
            $this->saveSetting('ops', 'promo_visit_count', '0');
        }
        $used = (int) setting('ops.promo_visit_count', '0');
        $quota = max(0, min(200, (int) setting('promo.promo_visit_quota', '20')));
        if ($quota === 0 || $used >= $quota) return;

        // 已有有效链接 / 已在队列 / 非夸克 / 敏感词，全部由 enqueueManual 过滤
        $r = (new PromoService())->enqueueManual([$resourceId]);
        if ($r['added'] > 0) {
            $this->saveSetting('ops', 'promo_visit_count', (string) ($used + $r['added']));
        }
    }

    /**
     * 响应结束后消费队列：默认每 2 分钟最多一次，每次最多 2 条。
     * 没有 fastcgi_finish_request 的环境（如内置服务器）跳过，由 cron 兜底。
     */
    private function pumpOnce(): void
    {
        if (!function_exists('fastcgi_finish_request') || !$this->promoActive()) return;
        // 队列没活就直接返回，避免每个请求都白跑一次（更避免无谓地脱离 FPM 连接）
        $pending = (int) $this->one("SELECT COUNT(*) c FROM transfers WHERE status='pending'")['c'];
        if ($pending === 0) return;

        $interval = max(30, min(3600, (int) setting('promo.pump_interval', '120')));
        $last = (int) setting('ops.last_pump_at', '0');
        if (time() - $last < $interval) return;
        $this->saveSetting('ops', 'last_pump_at', (string) time());

        fastcgi_finish_request();
        (new TransferService())->process(2);
    }

    private function promoActive(): bool
    {
        return (string) setting('promo.promo_open', '0') === '1'
            && (string) setting('promo.promo_auto_approve', '1') === '1';
    }

    private function isFrontendVisit(string $path): bool
    {
        if ($path === '' || str_starts_with($path, 'admin') || str_starts_with($path, 'api')
            || str_starts_with($path, 'cron') || str_starts_with($path, 'install')
            || $path === 'health') {
            return false;
        }
        return $this->isRealVisitor();
    }

    /** 真人 + 非站长 IP 才算有效访问 */
    private function isRealVisitor(): bool
    {
        if (ua_kind(client_ua()) !== 'human') return false;
        $ip = client_ip();
        if ($ip === '') return false;
        if ((string) setting('stats.exclude_self', '1') === '1') {
            $ips = array_filter(array_map('trim', explode(',', (string) setting('stats.exclude_ips', ''))));
            $ips[] = (string) setting('site.webmaster_ip', '');
            foreach ($ips as $one) {
                if ($one !== '' && hash_equals(ip_hash($one), ip_hash($ip))) return false;
            }
        }
        return true;
    }

    private function saveSetting(string $grp, string $key, string $value): void
    {
        $this->exec(
            'INSERT INTO settings(grp,key,value,type,label,sort,updated_at)
             VALUES(?,?,?,"text","",0,?)
             ON CONFLICT(grp,key) DO UPDATE SET value=excluded.value, updated_at=excluded.updated_at',
            [$grp, $key, $value, now_utc()]
        );
    }
}
