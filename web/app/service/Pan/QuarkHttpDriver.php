<?php
declare(strict_types=1);

namespace app\service\Pan;

/**
 * 夸克官方接口原生 HTTP 驱动：纯 PHP curl，零 node/CLI/exec 依赖。
 *
 * 协议来源：开源 Go 驱动 quark-skill-driver（AGPL-3.0）对官方 AI 助手 skill
 * 运行时的侦察与真机核验（2026-11）。本实现只复刻 wire 协议，不引入 Go 代码。
 *
 * 重要：clientID/signKey 属于官方内置客户端凭证，可能随官方版本变更而失效。
 * 真机部署前须按 docs/web3-p4-deploy.md 的验证清单跑一遍。
 */
final class QuarkHttpDriver implements DriverInterface
{
    private const CLIENT_ID = 'third_party_agent';
    private const SIGN_KEY = 'cf134812e2de4032bd1cb7c3727e84b3';
    private const BASE_URL = 'https://open-api-drive.quark.cn';
    private const PAN_HOST = 'https://drive-pc.quark.cn';
    private const AGENT_ID = 'openclaw';
    private const DETAIL_PATH = '/1/clouddrive/share/sharepage/v2/detail';

    private ?TokenSet $token = null;
    private string $accountId = '0';
    private string $deviceId = '';
    private int $timeout;

    public function __construct()
    {
        $this->timeout = max(5, min(120, (int) (getenv('QUARK_HTTP_TIMEOUT') ?: 30)));
    }

    /** worker 选号后注入账号上下文（saveAs/status/createShare 无 accountId 参数） */
    public function setContext(string $accountId, TokenSet $token): void
    {
        $this->accountId = $accountId;
        $this->token = $token;
        $this->deviceId = $token->serverDeviceId;
    }

    // ---------------------------------------------------------------- 授权链路

    public function authorizeUrl(string $accountId): string
    {
        $session = $this->loadSession($accountId);
        if ($session === []) {
            $clientDeviceId = $this->uuid4();
            $session = [
                'client_device_id' => $clientDeviceId,
                'device_name' => gethostname() ?: 'pansou-server',
                'work_dir' => storage_path('pan/' . preg_replace('/[^a-zA-Z0-9_-]/', '', $accountId)),
                'agent_id' => self::AGENT_ID,
            ];
        }

        $body = [
            'client_device_id' => $session['client_device_id'],
            'device_name' => $session['device_name'],
            'agent_id' => $session['agent_id'],
            'client_id' => self::CLIENT_ID,
            'work_dir' => $session['work_dir'],
            'is_cloud_agent' => 'false',
            'is_unsure_agent' => 'false',
        ];
        $out = $this->request('POST', '/agent/v1/get_authorize_page_url', $body);
        $url = (string) ($out['authorize_page_url'] ?? '');
        if ($url === '') throw new PanException('服务端未返回授权链接');

        $session['page_code'] = (string) ($out['page_code'] ?? '');
        $session['device_id'] = (string) ($out['device_id'] ?? '');
        $this->saveSession($accountId, $session);
        return $url;
    }

    /**
     * 可视化授权向导：按授权会话的 page_code 轮询授权结果。
     * 浏览器完成授权后返回 TokenSet；尚未完成返回 null，由前端继续轮询。
     */
    public function pollAuth(string $accountId): ?TokenSet
    {
        $session = $this->loadSession($accountId);
        $pageCode = (string) ($session['page_code'] ?? '');
        if ($pageCode === '') throw new PanException('授权会话不存在或已过期，请重新获取授权链接');

        try {
            // 协议：GET /agent/v1/oauth/get_aac_by_pagecode?page_code=...
            // 返回 data.agent_auth_code（兼容 aac）；空值表示用户还没在浏览器授权完
            $out = $this->request('GET', '/agent/v1/oauth/get_aac_by_pagecode', null, ['page_code' => $pageCode]);
        } catch (PanException $e) {
            // 未就绪时官方可能返回各种 errno，统一当作「还在等待」，由前端超时控制
            if (mb_strpos($e->getMessage(), '限流') !== false) throw $e;
            return null;
        }
        $code = (string) ($out['agent_auth_code'] ?? $out['aac'] ?? '');
        if ($code === '') return null;
        return $this->exchangeCode($accountId, $code);
    }

    /** 管理员在浏览器授权后复制 agent_auth_code 回填（自动轮询失败时的人工兜底） */
    public function exchangeCode(string $accountId, string $code): TokenSet
    {
        $code = trim($code);
        if ($code === '') throw new PanException('授权码不能为空');
        $session = $this->loadSession($accountId);
        if ($session === []) throw new PanException('授权会话不存在或已过期，请重新获取授权链接');

        $query = [
            'agent_auth_code' => $code,
            'client_device_id' => (string) ($session['client_device_id'] ?? ''),
            'device_name' => (string) ($session['device_name'] ?? ''),
            'agent_id' => (string) ($session['agent_id'] ?? self::AGENT_ID),
            'work_dir' => (string) ($session['work_dir'] ?? ''),
        ];
        $out = $this->request('GET', '/agent/v1/oauth/agent_auth_code', null, $query);
        $token = TokenSet::fromArray([
            'access_token' => $out['access_token'] ?? '',
            'refresh_token' => $out['refresh_token'] ?? '',
            'access_token_expired_at' => (int) ($out['access_token_expires_at'] ?? 0),
            'refresh_token_expired_at' => (int) ($out['refresh_token_expires_at'] ?? 0),
            'scope' => $out['scope'] ?? '',
            'user_id' => $out['user_id'] ?? '',
            'server_device_id' => $out['device_id'] ?? ($session['device_id'] ?? ''),
        ]);
        if ($token->accessToken === '') throw new PanException('授权码无效或已过期，未换取到 access_token');

        $session['device_id'] = $token->serverDeviceId;
        $this->saveSession($accountId, $session);
        $this->setContext($accountId, $token);
        return $token;
    }

    public function refresh(string $accountId): TokenSet
    {
        $token = $this->token;
        if ($token === null || $token->refreshToken === '') {
            $token = (new \app\service\AccountService())->tokenOf(
                (new \app\service\AccountService())->get((int) $accountId) ?? []
            );
        }
        if ($token->refreshToken === '') throw new PanException('无刷新凭证，请重新授权');

        $out = $this->request('POST', '/agent/v1/oauth/access_token/rotate', [
            'refresh_token' => $token->refreshToken,
            'device_id' => $token->serverDeviceId,
        ]);
        $fresh = TokenSet::fromArray([
            'access_token' => $out['access_token'] ?? '',
            'refresh_token' => $out['refresh_token'] ?? $token->refreshToken,
            'access_token_expired_at' => (int) ($out['access_token_expires_at'] ?? 0),
            'refresh_token_expired_at' => (int) ($out['refresh_token_expires_at'] ?? 0),
            'scope' => $out['scope'] ?? $token->scope,
            'user_id' => $out['user_id'] ?? $token->userId,
            'server_device_id' => $out['device_id'] ?? $token->serverDeviceId,
        ]);
        if ($fresh->accessToken === '') throw new PanException('刷新凭证失败，请重新授权', true);
        $this->setContext($accountId, $fresh);
        return $fresh;
    }

    /** token 已加密存库，无需从本地文件回读 */
    public function readBackToken(string $accountId): ?TokenSet
    {
        return null;
    }

    // ---------------------------------------------------------------- 转存与分享

    public function saveAs(string $shareUrl, ?string $passcode, string $targetDir): SaveAsResult
    {
        if (!preg_match('#^https?://#i', $shareUrl)) throw new PanException('分享链接格式无效');
        $this->requireToken();

        // 1. 客态详情取 stoken（不带签名、不带 token）
        $pwdId = $this->parsePwdId($shareUrl);
        $linkPass = $this->parsePasscode($shareUrl);
        $detail = $this->request('POST', self::DETAIL_PATH, [
            'pwd_id' => $pwdId,
            'passcode' => $passcode !== '' && $passcode !== null ? $passcode : $linkPass,
            'page' => 1,
            'size' => 200,
            'fetch_total' => 1,
            'fetch_share' => 1,
            'force' => 0,
        ], [], true);
        $stoken = (string) ($detail['token_info']['stoken'] ?? '');
        if ($stoken === '') {
            // 兜底：已转存分享的 stoken
            $fallback = $this->request('POST', '/open/v1/share/saved/stoken', ['pwd_id' => $pwdId]);
            $stoken = (string) ($fallback['stoken'] ?? '');
        }
        if ($stoken === '') throw new PanException('无法获取分享令牌，链接可能已失效');

        // 2. 发起转存
        $out = $this->request('POST', '/open/v1/share/saveas', [
            'pwd_id' => $pwdId,
            'stoken' => $stoken,
            'save_all' => true,
            'to_pdir_path' => $targetDir !== '' ? $targetDir : (getenv('QUARK_TARGET_DIR') ?: '/拉新中转'),
            'share_url' => $shareUrl,
        ]);
        $taskId = (string) ($out['task_id'] ?? '');
        if ($taskId === '') throw new PanException('转存未返回任务 ID');
        return new SaveAsResult($taskId, (string) ($out['fid'] ?? ''), (int) ($out['status'] ?? 0));
    }

    public function status(string $taskId): TaskStatus
    {
        if ($taskId === '') throw new PanException('任务 ID 不能为空');
        $this->requireToken();
        $out = $this->request('POST', '/open/v1/task/query', ['task_id' => $taskId]);
        $fid = (string) ($out['fid'] ?? '');
        if ($fid === '') $fid = (string) ($out['save_as']['to_pdir_fid'] ?? '');
        return TaskStatus::fromArray([
            'status' => $out['status'] ?? 0,
            'fid' => $fid,
            'error' => $out['fail_msg'] ?? '',
        ]);
    }

    public function createShare(string $fid, int $expiredType = 2): ShareResult
    {
        if ($fid === '') throw new PanException('文件 ID 不能为空');
        $this->requireToken();
        $out = $this->request('POST', '/agent/v1/share/create', [
            'fid_list' => [$fid],
            'title' => '',
            'url_type' => 1,
            'expired_type' => $expiredType,
        ]);
        $result = ShareResult::fromArray($out);
        if ($result->shareUrl === '') throw new PanException('建分享未返回链接');
        return $result;
    }

    // ---------------------------------------------------------------- HTTP 内核

    /**
     * 请求官方接口并解包络。
     * $raw=true 表示客态直连：不签名、不带 token，按 pan 宿主包络归一化。
     */
    private function request(string $method, string $path, ?array $body = [], array $query = [], bool $raw = false): array
    {
        $query['req_id'] = $this->uuid4();
        $url = $raw
            ? self::PAN_HOST . $path . '?' . http_build_query($query)
            : self::BASE_URL . $path . '?' . http_build_query($query);

        $headers = [
            'Content-Type: application/json',
            'Accept: application/json',
            'X-Agent-ID: ' . self::AGENT_ID,
        ];
        $auth = !$raw && ($this->token !== null || str_starts_with($path, '/open/v1/'));
        if (!$raw) {
            $tm = (string) intval(microtime(true) * 1000);
            $sign = hash('sha256', strtoupper($method) . '&' . $path . '&' . $tm . '&' . self::SIGN_KEY);
            $headers[] = 'x-pan-client-id: ' . self::CLIENT_ID;
            $headers[] = 'x-pan-tm: ' . $tm;
            $headers[] = 'x-pan-token: ' . $sign;
        }
        if ($auth && $this->token !== null && $this->token->accessToken !== '') {
            $url .= '&access_token=' . rawurlencode($this->token->accessToken);
            if ($this->deviceId !== '') $url .= '&device_id=' . rawurlencode($this->deviceId);
            $url .= '&platform=Linux';
            $headers[] = 'Authorization: Bearer ' . $this->token->accessToken;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_USERAGENT => '', // 官方 Node 运行时不发送 UA
        ]);
        if ($body !== null && $body !== []) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        $resp = curl_exec($ch);
        $err = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($resp === false) throw new PanException('网络请求失败：' . $err);
        if ($httpCode === 429) throw new PanException('网盘接口限流，请稍后重试', true);
        $json = json_decode((string) $resp, true);
        if (!is_array($json)) throw new PanException('接口响应无法解析：' . mb_substr((string) $resp, 0, 160));

        // pan 宿主包络：{"status":200,"code":0,"message":"ok","data":{...}}
        $status = (int) ($json['status'] ?? -1);
        if ($raw && $status === 200 && (int) ($json['code'] ?? -1) === 0) {
            return is_array($json['data'] ?? null) ? $json['data'] : [];
        }
        $errno = (int) ($json['errno'] ?? 0);
        if ($status !== 0 || $errno !== 0) {
            $msg = (string) ($json['agent_msg'] ?? $json['error_info'] ?? $json['message'] ?? '接口错误');
            $noRetry = in_array($errno, [42900, 32003, 32004, 41035, 41014, 11001], true);
            throw new PanException($msg . '（errno=' . $errno . '）', $noRetry);
        }
        return is_array($json['data'] ?? null) ? $json['data'] : [];
    }

    private function requireToken(): void
    {
        if ($this->token === null || $this->token->accessToken === '') {
            throw new PanException('未注入网盘账号凭证，请检查 worker 选号流程');
        }
    }

    private function parsePwdId(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH) ?: '';
        $seg = trim((string) preg_replace('#^/s/#', '', $path), '/');
        if ($seg === '' || str_contains($seg, '/')) throw new PanException('分享链接中未找到分享 ID');
        return $seg;
    }

    private function parsePasscode(string $url): string
    {
        $query = parse_url($url, PHP_URL_QUERY) ?: '';
        parse_str($query, $params);
        return (string) ($params['pwd'] ?? '');
    }

    private function sessionPath(string $accountId): string
    {
        $safe = preg_replace('/[^a-zA-Z0-9_-]/', '', $accountId) ?: 'shared';
        $dir = storage_path('pan/' . $safe);
        if (!is_dir($dir)) @mkdir($dir, 0700, true);
        return $dir . '/http_session.json';
    }

    private function loadSession(string $accountId): array
    {
        $file = $this->sessionPath($accountId);
        if (!is_file($file)) return [];
        $data = json_decode((string) file_get_contents($file), true);
        return is_array($data) ? $data : [];
    }

    private function saveSession(string $accountId, array $session): void
    {
        $file = $this->sessionPath($accountId);
        file_put_contents($file, json_encode($session, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
        @chmod($file, 0600);
    }

    private function uuid4(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
