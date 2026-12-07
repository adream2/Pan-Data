<?php
declare(strict_types=1);

namespace app\service;

use app\service\Pan\Crypto;
use app\service\Pan\DriverFactory;
use app\service\Pan\PanException;
use app\service\Pan\TokenSet;

/** 网盘账号池：选号、成功/失败标记、每日额度重置、token 存取 */
class AccountService
{
    use SqlTrait;

    /** 加权随机选号：按 status/额度/cooldown/冷却间隔过滤后按 weight 加权 */
    public function pickOne(): ?array
    {
        $now = now_utc();
        $minInterval = max(0, (int) setting('promo.promo_min_interval', 60));
        $cutoff = gmdate('Y-m-d\TH:i:s\Z', time() - $minInterval);
        $rows = $this->rows(
            "SELECT * FROM pan_accounts
             WHERE status = 'active'
               AND oauth_token_enc != ''
               AND used_today < daily_limit
               AND (cooldown_until IS NULL OR cooldown_until <= ?)
               AND (last_success_at IS NULL OR last_success_at <= ?)
             ORDER BY weight DESC, id",
            [$now, $cutoff]
        );
        if ($rows === []) return null;

        // 加权随机：避免高权重账号被恒定独占
        $total = 0;
        foreach ($rows as $r) $total += max(1, (int) $r['weight']);
        $pick = random_int(1, $total);
        $acc = $rows[0];
        foreach ($rows as $r) {
            $pick -= max(1, (int) $r['weight']);
            if ($pick <= 0) { $acc = $r; break; }
        }
        return $acc;
    }

    public function get(int $id): ?array
    {
        return $this->one('SELECT * FROM pan_accounts WHERE id = ?', [$id]);
    }

    public function markSuccess(int $id): void
    {
        $this->exec(
            "UPDATE pan_accounts SET used_today = used_today + 1, last_success_at = ?,
             last_error = '', cooldown_until = NULL,
             status = CASE WHEN status = 'cooldown' THEN 'active' ELSE status END,
             updated_at = ? WHERE id = ?",
            [now_utc(), now_utc(), $id]
        );
    }

    /** 失败计数写 last_error；连续失败累计到阈值则 cooldown，再严重则 disabled */
    public function markFailure(int $id, string $error): void
    {
        $acc = $this->get($id);
        if ($acc === null) return;
        $err = mb_substr($error, 0, 500);
        $now = now_utc();

        // 不可重试错误（限流/空间不足）直接冷却，避免继续撞墙
        $cooldownMin = 30;
        $status = 'cooldown';
        $until = gmdate('Y-m-d\TH:i:s\Z', time() + $cooldownMin * 60);

        $this->exec(
            'UPDATE pan_accounts SET last_error = ?, status = ?, cooldown_until = ?, updated_at = ? WHERE id = ?',
            [$err, $status, $until, $now, $id]
        );
    }

    /** 每日 0 点重置额度与冷却状态（disabled 不自动恢复，需人工介入） */
    public function resetDaily(): int
    {
        return $this->exec(
            "UPDATE pan_accounts SET used_today = 0,
             status = CASE WHEN status = 'cooldown' THEN 'active' ELSE status END,
             cooldown_until = NULL, updated_at = ?",
            [now_utc()]
        );
    }

    public function saveToken(int $id, TokenSet $token): void
    {
        $this->exec(
            'UPDATE pan_accounts SET oauth_token_enc = ?, status = CASE WHEN status="disabled" THEN status ELSE "active" END, last_error="", updated_at = ? WHERE id = ?',
            [Crypto::encryptToken($token), now_utc(), $id]
        );
    }

    public function tokenOf(array $account): TokenSet
    {
        return Crypto::decryptToken((string) ($account['oauth_token_enc'] ?? ''));
    }

    /** 若 token 过期且可刷新，尝试刷新并写回；返回可用 TokenSet 或抛异常 */
    public function usableToken(array $account): TokenSet
    {
        $token = $this->tokenOf($account);
        if (!$token->isAccessTokenExpired()) return $token;
        if (!$token->canRefresh()) throw new PanException('账号凭证已过期，请重新授权');

        $new = DriverFactory::make()->refresh((string) $account['id']);
        $this->saveToken((int) $account['id'], $new);
        return $new;
    }

    /** 后台展示用：token 状态（已授权/未授权/已过期） */
    public function tokenStatus(array $account): string
    {
        $token = $this->tokenOf($account);
        if ($token->accessToken === '') return '未授权';
        return $token->isAccessTokenExpired() ? '已过期' : '正常';
    }
}
