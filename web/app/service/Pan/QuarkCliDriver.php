<?php
declare(strict_types=1);

namespace app\service\Pan;

/**
 * 夸克官方 CLI 驱动。通过 exec 调用 quark-drive.cjs，解析 NDJSON 输出。
 *
 * 约定命令（可用环境变量覆盖，便于真机验证后调整）：
 *   login                node CJS login
 *   login --token CODE   node CJS login --token CODE
 *   saveas               node CJS saveas --url URL --to-pdir-path DIR [--pwd PWD]
 *   task-query           node CJS task-query --task-id ID
 *   share                node CJS share FID --url-type 1 --expired-type 2
 *   config-dir           通过 QUARK_CLI_CONFIG_DIR 环境变量传入（每账号独立目录）
 *
 * 环境变量：
 *   QUARK_CLI_PATH       CLI 脚本绝对路径，默认 storage/pan/quark-drive.cjs
 *   NODE_BIN             node 可执行文件，默认 node
 *   QUARK_CLI_TIMEOUT    单条命令超时秒数，默认 120
 *   QUARK_TARGET_DIR     转存目标目录，默认 /拉新中转
 */
final class QuarkCliDriver implements DriverInterface
{
    private string $currentAccountId = 'shared';

    /** worker 选号后注入账号上下文：CLI 靠 config dir 隔离各账号凭证 */
    public function setContext(string $accountId, TokenSet $token): void
    {
        $this->currentAccountId = $accountId;
    }

    private string $cliPath;
    private string $nodeBin;
    private int $timeout;
    private string $targetDir;

    public function __construct()
    {
        $this->cliPath = getenv('QUARK_CLI_PATH') ?: storage_path('pan/quark-drive.cjs');
        $this->nodeBin = getenv('NODE_BIN') ?: 'node';
        $this->timeout = max(5, min(900, (int) (getenv('QUARK_CLI_TIMEOUT') ?: 120)));
        $this->targetDir = getenv('QUARK_TARGET_DIR') ?: '/拉新中转';
    }

    public function authorizeUrl(string $accountId): string
    {
        // CLI 的 login 会打印授权 URL 并等待；后台点「获取授权链接」时先触发一次拿 URL。
        $out = $this->run($accountId, ['login', '--print-url']);
        $url = (string) ($out['auth_url'] ?? $out['url'] ?? '');
        if ($url === '') {
            $url = (string) ($out['message'] ?? '');
            if (!str_starts_with($url, 'http')) {
                throw new PanException('未能从 CLI 获取授权链接，请确认 CLI 已正确安装');
            }
        }
        return $url;
    }

    public function pollAuth(string $accountId): ?TokenSet
    {
        // CLI 登录是长命令，无法从外部按 page_code 查询；走手动粘贴授权码兜底。
        return null;
    }

    public function exchangeCode(string $accountId, string $code): TokenSet
    {
        $code = trim($code);
        if ($code === '') throw new PanException('授权码不能为空');
        $out = $this->run($accountId, ['login', '--token', $code]);
        return $this->extractToken($out);
    }

    public function refresh(string $accountId): TokenSet
    {
        $out = $this->run($accountId, ['token', 'refresh']);
        return $this->extractToken($out);
    }

    public function readBackToken(string $accountId): ?TokenSet
    {
        $cfg = $this->configDir($accountId);
        $candidates = ['token.json', 'token_set.json', 'auth.json', 'config.json'];
        foreach ($candidates as $name) {
            $file = $cfg . '/' . $name;
            if (!is_file($file)) continue;
            $data = json_decode((string) file_get_contents($file), true);
            if (!is_array($data)) continue;
            $token = TokenSet::fromArray($data['token'] ?? $data['token_set'] ?? $data);
            if ($token->accessToken !== '') return $token;
        }
        return null;
    }

    public function saveAs(string $shareUrl, ?string $passcode, string $targetDir): SaveAsResult
    {
        if (!preg_match('#^https?://#i', $shareUrl)) throw new PanException('分享链接格式无效');
        $args = ['saveas', '--url', $shareUrl, '--to-pdir-path', $targetDir !== '' ? $targetDir : $this->targetDir];
        if ($passcode !== null && $passcode !== '') $args[] = '--pwd=' . $passcode;
        $out = $this->run($this->currentAccountId,$args);
        $this->assertNoBusinessError($out);
        return SaveAsResult::fromArray($out);
    }

    public function status(string $taskId): TaskStatus
    {
        if ($taskId === '') throw new PanException('任务 ID 不能为空');
        $out = $this->run($this->currentAccountId,['task-query', '--task-id', $taskId]);
        $this->assertNoBusinessError($out);
        return TaskStatus::fromArray($out);
    }

    public function createShare(string $fid, int $expiredType = 2): ShareResult
    {
        if ($fid === '') throw new PanException('文件 ID 不能为空');
        $out = $this->run($this->currentAccountId,[
            'share', $fid,
            '--url-type', '1',
            '--expired-type', (string) $expiredType,
        ]);
        $this->assertNoBusinessError($out);
        $result = ShareResult::fromArray($out);
        if ($result->shareUrl === '') throw new PanException('CLI 未返回分享链接');
        return $result;
    }

    // ---------------------------------------------------------------------

    private function configDir(string $accountId): string
    {
        $safe = preg_replace('/[^a-zA-Z0-9_-]/', '', $accountId) ?: 'shared';
        $dir = storage_path('pan/' . $safe);
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        return $dir;
    }

    /** 执行 CLI 命令，返回解析后的关联数组（取 NDJSON 最后一个合法对象） */
    private function run(string $accountId, array $args): array
    {
        if (!is_file($this->cliPath)) {
            throw new PanException('夸克 CLI 未安装：' . $this->cliPath . '（或设置 QUARK_CLI_PATH）');
        }
        if (!function_exists('exec')) {
            throw new PanException('PHP exec 函数被禁用，无法调用夸克 CLI');
        }

        $cmd = escapeshellarg($this->nodeBin) . ' ' . escapeshellarg($this->cliPath);
        foreach ($args as $arg) $cmd .= ' ' . escapeshellarg((string) $arg);
        $env = 'QUARK_CLI_CONFIG_DIR=' . escapeshellarg($this->configDir($accountId)) . ' ';

        $lines = [];
        $code = 0;
        $raw = $env . $cmd . ' 2>&1';
        @exec('timeout ' . $this->timeout . ' ' . $raw, $lines, $code);

        $text = implode("\n", $lines);
        $parsed = $this->parseNdjson($text);

        if ($code === 124) throw new PanException('CLI 执行超时（' . $this->timeout . '秒）');
        if ($code !== 0 && $parsed === []) {
            throw new PanException('CLI 执行失败：' . mb_substr(trim($text), 0, 200));
        }
        if ($parsed === []) {
            // 有些命令（如 login --print-url）可能输出纯文本 URL
            if (str_starts_with(trim($text), 'http')) return ['url' => trim($text)];
            throw new PanException('CLI 输出无法解析：' . mb_substr(trim($text), 0, 200));
        }
        return $parsed;
    }

    /** 解析 NDJSON，返回最后一个含有效字段的对象 */
    private function parseNdjson(string $text): array
    {
        $last = [];
        foreach (explode("\n", $text) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] !== '{') continue;
            $obj = json_decode($line, true);
            if (is_array($obj)) $last = $obj;
        }
        return $last;
    }

    /** 识别限流/空间不足等不可重试错误 */
    private function assertNoBusinessError(array $out): void
    {
        $errno = (int) ($out['errno'] ?? $out['code'] ?? 0);
        $msg = (string) ($out['message'] ?? $out['error'] ?? '');
        if (in_array($errno, [42900, 32003, 32004], true)) {
            throw new PanException('网盘接口拒绝：' . ($msg ?: 'errno=' . $errno), true);
        }
        if ($errno !== 0 && $msg !== '') {
            throw new PanException('网盘接口错误：' . $msg . '（errno=' . $errno . '）', $errno === 42900);
        }
    }

    private function extractToken(array $out): TokenSet
    {
        $this->assertNoBusinessError($out);
        $token = TokenSet::fromArray($out['token'] ?? $out['token_set'] ?? $out);
        if ($token->accessToken === '') throw new PanException('CLI 未返回 access_token');
        return $token;
    }
}
