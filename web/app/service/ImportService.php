<?php
declare(strict_types=1);

namespace app\service;

use PDO;
use RuntimeException;
use think\facade\Db;

/**
 * 数据源导入器。
 * 在线：GitHub Contents API（index.json + resources.json + shards/*.json）
 * 离线：本地 data/ 目录同构文件（开发与安装向导用）
 * 数据协议与既有仓库一致，但实现从零写，不参考旧代码。
 */
class ImportService
{
    use SqlTrait;

    private string $statePath;

    /** 强制走 GitHub 在线拉取，忽略本地 data/ 种子（定时同步/手动在线同步用） */
    private bool $forceOnline = false;

    /** 最近一次拉取失败的可操作提示（安装向导/后台展示，避免只说"拉取失败"） */
    private string $lastError = '';

    /** index.json 缓存：仅安装分批导入启用，避免 68 批各打一次 GitHub API（匿名额度必爆） */
    private ?array $indexCache = null;
    private string $indexPath = '';
    private bool $useIndexCache = false;

    /** 安装向导预检用的临时配置覆盖（未建库时 settings 表不存在） */
    private array $override = [];

    public function __construct()
    {
        $this->statePath = storage_path('sync_state.json');
        $this->indexPath = storage_path('index_cache.json');
    }

    /** 切换为在线模式；安装向导的分批导入仍保持本地优先 */
    public function forceOnline(): self
    {
        $this->forceOnline = true;
        return $this;
    }

    /** 安装向导预检用：临时覆盖配置（尚未建库，settings 表不存在） */
    public function withConfig(array $cfg): self
    {
        $this->override = $cfg;
        return $this;
    }

    /** 安装分批导入用：跨请求复用 index.json；后台同步不要开，否则读不到最新数据 */
    public function withIndexCache(): self
    {
        $this->useIndexCache = true;
        return $this;
    }

    /** 最近一次网络失败的原因与建议动作 */
    public function lastError(): string
    {
        return $this->lastError;
    }

    // ---------- 配置 ----------

    private function conf(string $key, string $default = ''): string
    {
        $map = [
            'github' => 'repo_github', 'branch' => 'repo_branch', 'dir' => 'repo_dir',
            'token' => 'repo_token', 'proxy' => 'repo_proxy', 'timeout' => 'repo_timeout',
        ];
        if (isset($this->override[$key]) && $this->override[$key] !== '') {
            return (string) $this->override[$key];
        }
        $v = setting('source.' . ($map[$key] ?? $key), '');
        return $v !== '' && $v !== null ? (string) $v : $default;
    }

    /**
     * 大分片即使改成分流解析，raw 正文仍可能几十 MB。
     * 线上 FPM 常是 128M，这里在允许范围内自行抬到 256M，不要求老板改面板。
     */
    private function raiseMemoryLimit(): void
    {
        $cur = trim((string) ini_get('memory_limit'));
        if ($cur === '' || $cur === '-1') return;
        $n = (int) $cur;
        $unit = strtolower(substr($cur, -1));
        $mb = $unit === 'g' ? $n * 1024 : ($unit === 'k' ? (int) ($n / 1024) : $n);
        if ($mb < 256) @ini_set('memory_limit', '256M');
    }

    // ---------- 拉取 ----------

    private function fetch(string $file): ?string
    {
        // 本地数据源：web/data/ 优先，回退项目根 data/（仓库归档目录）。
        // 安装向导分批导入走本地，避免跨境拉取超时；定时同步用 forceOnline() 跳过。
        if (!$this->forceOnline) {
            $rel = ltrim($file, '/');
            $local = '';
            foreach ([app_root() . '/data/', dirname(app_root()) . '/data/'] as $base) {
                if (is_file($base . $rel)) {
                    $local = $base . $rel;
                    break;
                }
            }
            if ($local !== '') {
                $this->lastError = '';
                return (string) file_get_contents($local);
            }

            // 本地有完整种子时不再走网络（仅安装向导场景）
            $hasLocalIndex = is_file(app_root() . '/data/index.json')
                || is_file(dirname(app_root()) . '/data/index.json');
            if ($hasLocalIndex) {
                return null;
            }
        }

        $url = $this->repoUrl($file);
        $headers = ['accept: application/vnd.github.raw', 'user-agent: pansou-web3'];
        $token = $this->conf('token');
        if ($token !== '') {
            $headers[] = 'authorization: Bearer ' . $token;
        }
        $proxy = $this->conf('proxy');

        // 双通道：代理和直连是不同出口 IP，各有独立额度。
        // 代理被打爆（或直连不通）时自动换另一条路重试一次，避免单点卡死。
        $res = $this->httpGet($url, $headers, $proxy);
        if ($proxy !== '' && $this->shouldFallback($res)) {
            $alt = $this->httpGet($url, $headers, '');
            if ($this->httpOk($alt)) {
                $res = $alt;
            }
        } elseif ($proxy === '' && !$this->httpOk($res)) {
            // 未配代理且直连失败：若环境里有本机常见代理端口，自动探测一次兜底
            foreach (['http://127.0.0.1:7890', 'http://127.0.0.1:10809', 'http://127.0.0.1:10808'] as $localProxy) {
                $alt = $this->httpGet($url, $headers, $localProxy, 8);
                if ($this->httpOk($alt)) {
                    $res = $alt;
                    break;
                }
            }
        }

        if ($this->httpOk($res)) {
            $this->lastError = '';
            return $res['body'];
        }
        $this->lastError = $this->explainError($res);
        return null;
    }

    /** Contents API 直链：与项目 README/SCHEMA.md 的数据契约一致（data 分支 data 目录） */
    private function repoUrl(string $file): string
    {
        $owner = $this->conf('github', 'adream2/Pan-Data');
        $branch = $this->conf('branch', 'data');
        $dir = trim($this->conf('dir', 'data'), '/');
        return "https://api.github.com/repos/{$owner}/contents/{$dir}/{$file}?ref=" . rawurlencode($branch);
    }

    /** @return array{code:int,body:string,error:string} */
    private function httpGet(string $url, array $headers, string $proxy, int $connectTimeout = 10): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => max(10, (int) $this->conf('timeout', '300')),
            CURLOPT_CONNECTTIMEOUT => $connectTimeout,
            CURLOPT_ENCODING => '',
            CURLOPT_HTTPHEADER => $headers,
        ]);
        if ($proxy !== '') {
            curl_setopt($ch, CURLOPT_PROXY, $proxy);
        }
        $body = curl_exec($ch);
        $res = [
            'code' => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE),
            'body' => is_string($body) ? $body : '',
            'error' => (string) curl_error($ch),
        ];
        curl_close($ch);
        return $res;
    }

    private function httpOk(array $res): bool
    {
        return $res['code'] >= 200 && $res['code'] < 400 && $res['body'] !== '';
    }

    private function shouldFallback(array $res): bool
    {
        return $res['code'] === 0 || $res['code'] === 403 || $res['code'] === 429;
    }

    /** 把 GitHub 的错误翻译成「接下来该做什么」，而不是干巴巴一句拉取失败 */
    private function explainError(array $res): string
    {
        $body = trim($res['body']);
        $msg = '';
        if ($body !== '' && $body[0] === '{') {
            $json = json_decode($body, true);
            $msg = is_array($json) ? (string) ($json['message'] ?? '') : '';
        }
        if ($res['code'] === 0) {
            return '网络不通' . ($res['error'] !== '' ? '（' . $res['error'] . '）' : '') . '，检查代理设置';
        }
        if ($res['code'] === 401) {
            return 'GitHub Token 无效或已过期（401）' . ($msg !== '' ? '：' . $msg : '') . '，重新生成一个填到数据源设置';
        }
        if ($res['code'] === 403 || $res['code'] === 429) {
            if (stripos($msg, 'rate limit') !== false) {
                return 'GitHub 接口额度用完（匿名每小时 60 次）。填一个 Token（每小时 5000 次），或等一小时再试';
            }
            return 'GitHub 拒绝访问（403）' . ($msg !== '' ? '：' . $msg : '') . '，检查 Token 是否有效';
        }
        if ($res['code'] === 404) {
            return '数据文件不存在（404）：仓库/分支/目录配置不对，或这条分支还没生成数据';
        }
        return 'HTTP ' . $res['code'] . ($msg !== '' ? '：' . $msg : '');
    }

    private function fetchJson(string $file): ?array
    {
        // 瞬时抖动重试一次（原 web 方案同款），别让一次网络抖动毁掉整轮同步
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $body = $this->fetch($file);
            if ($body !== null) {
                $data = json_decode($body, true);
                if (is_array($data)) {
                    return $data;
                }
                $this->lastError = '数据格式错误：' . $file . ' 不是合法 JSON';
            }
            if ($attempt === 1) {
                usleep(500000);
            }
        }
        return null;
    }

    /**
     * 逐条吐出 JSON 顶层 resources 数组里的对象，不做整包 json_decode。
     * 线上最大分片 20MB / 2.4 万条，整包解码会撑爆 128M 的 FPM。
     *
     * @return \Generator<int, array|null>
     */
    private function yieldResources(string $json): \Generator
    {
        $key = strpos($json, '"resources"');
        if ($key === false) return;
        $open = strpos($json, '[', $key + 10);
        if ($open === false) return;

        $len = strlen($json);
        $depth = 0;
        $inStr = false;
        $esc = false;
        $start = null;
        for ($i = $open + 1; $i < $len; $i++) {
            $c = $json[$i];
            if ($inStr) {
                if ($esc) { $esc = false; continue; }
                if ($c === '\\') { $esc = true; continue; }
                if ($c === '"') $inStr = false;
                continue;
            }
            if ($c === '"') { $inStr = true; continue; }
            if ($c === '{') {
                if ($depth === 0) $start = $i;
                $depth++;
                continue;
            }
            if ($c === '}') {
                $depth--;
                if ($depth === 0 && $start !== null) {
                    yield json_decode(substr($json, $start, $i - $start + 1), true);
                    $start = null;
                }
                continue;
            }
            // 顶层数组结束（不在任何资源对象内）
            if ($c === ']' && $depth === 0) break;
        }
    }

    /** 流式拉取并导入 resources/shards 文件；index.json 仍走 fetchJson */
    private function importJsonStream(string $file, string $origin): ?array
    {
        $body = $this->fetch($file);
        if ($body === null) return null;
        if (strpos($body, '"resources"') === false) {
            $this->lastError = '数据格式错误：' . $file . ' 不是合法 JSON';
            return null;
        }
        return $this->importItems($this->yieldResources($body), $origin);
    }

    // ---------- 状态 ----------

    public function state(): array
    {
        $s = is_file($this->statePath) ? json_decode((string) file_get_contents($this->statePath), true) : [];
        return is_array($s) ? $s + ['generated_at' => '', 'hot_bytes' => 0, 'shards' => []] : [];
    }

    private function saveState(array $s): void
    {
        @mkdir(dirname($this->statePath), 0775, true);
        file_put_contents($this->statePath, json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    // ---------- 导入 ----------

    /**
     * 分批导入专用：跨请求复用 index.json。
     * 只有 forceOnline（安装/在线同步）才走文件缓存；本地种子模式直接读本地文件，无需缓存。
     * 缓存随 sync_state 的 generated_at 失效，数据更新后自动重拉。
     */
    public function index(): ?array
    {
        if ($this->indexCache !== null) return $this->indexCache;

        if ($this->useIndexCache && is_file($this->indexPath)) {
            $cached = json_decode((string) file_get_contents($this->indexPath), true);
            if (is_array($cached) && !empty($cached['shards'])) {
                $this->indexCache = $cached;
                return $cached;
            }
        }

        $this->indexCache = $this->fetchJson('index.json');
        if ($this->useIndexCache && $this->indexCache !== null) {
            @file_put_contents($this->indexPath,
                json_encode($this->indexCache, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        return $this->indexCache;
    }

    /** 库内资源总数（走带 busy_timeout 的原生连接） */
    public function count(): int
    {
        return (int) $this->pdo()->query('SELECT COUNT(*) FROM resources')->fetchColumn();
    }

    /** 删除 index 缓存（安装完成后清理，避免占空间） */
    public function clearIndexCache(): void
    {
        $this->indexCache = null;
        @unlink($this->indexPath);
    }

    /**
     * 按序号导入单个文件（安装向导分批用）。
     * $n = 0 表示热文件 resources.json；$n >= 1 表示第 n 个分片。
     * 返回 ['done'=>bool, 'file'=>string, 'stat'=>array, 'progress'=>string]
     */
    public function importBatch(int $n, bool $online = false): array
    {
        $this->raiseMemoryLimit();
        if ($online) {
            $this->forceOnline = true;
        }
        $index = $this->index();
        if ($index === null) {
            $label = $online ? '在线仓库' : '数据源';
            return ['done' => false, 'file' => '', 'stat' => [],
                'progress' => "连不上{$label}：" . ($this->lastError() ?: '原因未知')];
        }
        $shards = [];
        foreach ((array) ($index['shards'] ?? []) as $s) {
            $id = (string) ($s['id'] ?? '');
            if ($id !== '' && preg_match('/^\d{4}-(\d{2}|Q[1-4])$/', $id)) {
                $shards[] = $id;
            }
        }

        if ($n === 0) {
            $file = 'resources.json';
            $origin = 'repo';
        } elseif (isset($shards[$n - 1])) {
            $id = $shards[$n - 1];
            $file = 'shards/' . $id . '.json';
            $origin = 'shard:' . $id;
        } else {
            // 不再做全量 FTS 重建：schema 里的 AFTER INSERT/UPDATE 触发器已在每批导入时
            // 同步索引，重建 12 万条只会白耗几十秒并撞 FPM 超时（返回 HTML 打断前端 JSON）。
            // 真需要重建时后台「运维中心 → 重建搜索索引」有手动入口。
            $total = (int) $this->pdo()->query('SELECT COUNT(*) FROM resources')->fetchColumn();
            return ['done' => true, 'file' => '', 'stat' => [], 'progress' => "数据导入完成，共 {$total} 条"];
        }

        $stat = $this->importJsonStream($file, $origin);
        if ($stat === null) {
            // 单个分片缺失不阻断安装，继续下一批；但把原因暴露给前端
            $label = $n === 0 ? '热文件' : $shards[$n - 1];
            return ['done' => false, 'file' => $file, 'stat' => [],
                'progress' => "{$label} 拉取失败（" . ($this->lastError() ?: '原因未知') . '），跳过'];
        }

        // 进度快照：必须写 index 里的实际 resources/bytes，不能用 insert+same、bytes=0。
        // 否则之后每轮在线同步都会误判「分片有变化」而重复下载（原 web 方案踩过这个坑）。
        $state = $this->state();
        if ($n === 0) {
            $state['hot_bytes'] = (int) ($index['hot']['bytes'] ?? 0);
        } else {
            $sid = $shards[$n - 1];
            $meta = null;
            foreach ((array) ($index['shards'] ?? []) as $s) {
                if ((string) ($s['id'] ?? '') === $sid) { $meta = $s; break; }
            }
            $state['shards'][$sid] = [
                'resources' => (int) ($meta['resources'] ?? 0),
                'bytes' => (int) ($meta['bytes'] ?? 0),
            ];
        }
        if ($index !== null) {
            $state['generated_at'] = (string) ($index['generated_at'] ?? '');
        }
        $this->saveState($state);

        $label = $n === 0 ? '热文件' : $shards[$n - 1];
        return [
            'done' => false,
            'file' => $file,
            'stat' => $stat,
            'progress' => sprintf('%s：新增 %d，更新 %d，未变 %d', $label,
                $stat['insert'], $stat['update'], $stat['same']),
        ];
    }

    /**
     * @return array{ok:bool,insert:int,update:int,same:int,skip:int,total:int,shards:array,message:string}
     */
    public function sync(int $maxShards = 0, bool $force = false): array
    {
        $this->raiseMemoryLimit();
        $out = ['ok' => true, 'insert' => 0, 'update' => 0, 'same' => 0, 'skip' => 0,
            'total' => 0, 'shards' => [], 'message' => '', 'todo_total' => 0, 'remaining' => 0];

        $lock = fopen(storage_path('sync.lock'), 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            $out['ok'] = false;
            $out['message'] = '上一轮同步还在运行';
            return $out;
        }

        try {
            $index = $this->index();
            if ($index === null) {
                $out['ok'] = false;
                $out['message'] = '拉取 index.json 失败：' . ($this->lastError() ?: '原因未知');
                return $out;
            }

            $state = $this->state();
            $gen = (string) ($index['generated_at'] ?? '');
            $hotBytes = (int) ($index['hot']['bytes'] ?? 0);
            $todo = [];
            foreach ((array) ($index['shards'] ?? []) as $s) {
                $id = (string) ($s['id'] ?? '');
                if ($id === '' || !preg_match('/^\d{4}-(\d{2}|Q[1-4])$/', $id)) {
                    continue;
                }
                $cur = ['resources' => (int) ($s['resources'] ?? 0), 'bytes' => (int) ($s['bytes'] ?? 0)];
                $prev = $state['shards'][$id] ?? null;
                if ($prev === null || (int) ($prev['resources'] ?? -1) !== $cur['resources']
                    || (int) ($prev['bytes'] ?? -1) !== $cur['bytes']) {
                    $todo[$id] = $cur;
                }
            }
            $hotChanged = $hotBytes !== (int) $state['hot_bytes'];

            if (!$force && $gen === $state['generated_at'] && !$hotChanged && $todo === []) {
                $out['message'] = '数据无变化（导出于 ' . ($gen !== '' ? $gen : '未知') . '）';
                return $out;
            }

            if ($hotChanged || $force) {
                $st = $this->importJsonStream('resources.json', 'repo');
                if ($st === null) {
                    $out['ok'] = false;
                    $out['message'] .= '热文件拉取失败：' . ($this->lastError() ?: '原因未知') . "\n";
                } else {
                    $this->merge($out, $st);
                    $state['hot_bytes'] = $hotBytes;
                }
            }

            $todoTotal = count($todo);
            if ($maxShards > 0) {
                $todo = array_slice($todo, 0, $maxShards, true);
            }
            $out['todo_total'] = $todoTotal;
            foreach ($todo as $id => $cur) {
                $st = $this->importJsonStream('shards/' . $id . '.json', 'shard:' . $id);
                if ($st === null) {
                    // 失败的分片不写状态，下次自动重试（原 web 方案同款）
                    $out['ok'] = false;
                    $out['message'] .= "分片 {$id} 拉取失败：" . ($this->lastError() ?: '原因未知') . "\n";
                    continue;
                }
                $this->merge($out, $st);
                $out['shards'][] = $id;
                $state['shards'][$id] = $cur;
            }

            if ($out['ok']) {
                $state['generated_at'] = $gen;
            }
            $state['last_run'] = now_utc();
            $this->saveState($state);
            // 剩余待追平分片数（本轮已处理的从 out.shards 可知）
            $out['remaining'] = max(0, $todoTotal - count($out['shards']));

            $lines = [];
            if ($out['message'] !== '') $lines[] = rtrim($out['message'], "\n");
            if ($out['shards'] !== []) $lines[] = '分片 ' . implode(',', $out['shards']) . ' 已追平';
            $lines[] = sprintf('导出于 %s：新增 %d / 更新 %d / 未变 %d',
                $gen !== '' ? $gen : '未知', $out['insert'], $out['update'], $out['same']);
            try {
                $lines[] = '库内共 ' . $this->count() . ' 条';
            } catch (\Throwable $e) {
                // 计数失败不影响同步结果
            }
            $out['message'] = implode('；', $lines);
        } catch (\Throwable $e) {
            // 典型是并发写撞 SQLite 锁。带上已完成分片数，让下次cron从断点续传；
            // 不要吞成「成功」，否则 1Panel 以为任务跑过了。
            $out['ok'] = false;
            $out['message'] = '同步中断：' . mb_substr($e->getMessage(), 0, 160)
                . (($out['shards'] ?? []) !== [] ? '；已完成分片 ' . implode(',', $out['shards']) : '');
        } finally {
            fclose($lock);
        }
        return $out;
    }

    private function merge(array &$out, array $st): void
    {
        foreach (['insert', 'update', 'same', 'skip', 'total'] as $k) {
            $out[$k] += $st[$k] ?? 0;
        }
    }

    /** 兼容入口：整包payload（小文件/调用方仍可能用） */
    public function importPayload(array $payload, string $origin, bool $fast = false): array
    {
        return $this->importItems($payload['resources'] ?? [], $origin, $fast);
    }

    /** 幂等批量导入，每 500 条一个事务；接受 Generator，避免整包数组占内存 */
    private function importItems(iterable $items, string $origin, bool $fast = false): array
    {
        $st = ['insert' => 0, 'update' => 0, 'same' => 0, 'skip' => 0, 'total' => 0];
        $batch = [];
        foreach ($items as $item) {
            $st['total']++;
            $batch[] = $item;
            if (count($batch) >= 500) $this->flushBatch($batch, $origin, $fast, $st);
        }
        if ($batch !== []) $this->flushBatch($batch, $origin, $fast, $st);
        return $st;
    }

    /** 全类统一用 SqlTrait 的单一 PDO 连接（已设 busy_timeout=15s） */
    private function flushBatch(array &$batch, string $origin, bool $fast, array &$st): void
    {
        $pdo = $this->pdo();
        $pdo->beginTransaction();
        try {
            foreach ($batch as $item) {
                if (!is_array($item)) {
                    $st['skip']++;
                    continue;
                }
                $st[$this->upsert($pdo, $item, $origin, $fast)]++;
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        $batch = [];
    }

    private function upsert(PDO $pdo, array $r, string $origin, bool $fast): string
    {
        $id = trim((string) ($r['id'] ?? ''));
        if ($id === '' || empty($r['share_url'])) {
            return 'skip';
        }
        $now = now_utc();
        $row = [
            ':id' => $id,
            ':title' => mb_substr(trim((string) ($r['title'] ?? '')) ?: (string) $r['share_url'], 0, 200),
            ':core_title' => mb_substr((string) ($r['core_title'] ?? ''), 0, 200),
            ':type' => (string) ($r['type'] ?? 'other'),
            ':year' => isset($r['year']) && $r['year'] !== null ? (int) $r['year'] : null,
            ':season' => isset($r['season']) && $r['season'] !== null ? (int) $r['season'] : null,
            ':episode' => isset($r['episode']) && $r['episode'] !== null ? (int) $r['episode'] : null,
            ':complete' => !empty($r['complete']) ? 1 : 0,
            ':provider' => (string) ($r['provider'] ?? 'unknown'),
            ':share_url' => (string) $r['share_url'],
            ':pwd' => ($r['pwd'] ?? null) !== null && $r['pwd'] !== '' ? (string) $r['pwd'] : null,
            ':status' => (string) ($r['status'] ?? 'unchecked'),
            ':checked_at' => $r['checked_at'] ?? null,
            ':sources' => (int) ($r['sources'] ?? 1),
            ':mirrors' => json_encode($this->cleanMirrors((array) ($r['mirrors'] ?? []), (string) $r['share_url']),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':channel' => $r['channel'] ?? null,
            ':post_url' => $r['post_url'] ?? null,
            ':posted_at' => $r['posted_at'] ?? null,
            ':desc' => mb_substr((string) ($r['desc'] ?? ''), 0, 300),
            ':origin' => $origin,
            ':ts' => $now,
        ];

        if (!$fast) {
            $chk = $pdo->prepare('SELECT title,core_title,type,year,season,episode,complete,provider,share_url,pwd,
                status,checked_at,sources,mirrors_json,channel,post_url,posted_at,desc FROM resources WHERE id=?');
            $chk->execute([$id]);
            $old = $chk->fetch(PDO::FETCH_ASSOC);
            if ($old) {
                $cols = ['title' => ':title', 'core_title' => ':core_title', 'type' => ':type',
                    'year' => ':year', 'season' => ':season', 'episode' => ':episode', 'complete' => ':complete',
                    'provider' => ':provider', 'share_url' => ':share_url', 'pwd' => ':pwd', 'status' => ':status',
                    'checked_at' => ':checked_at', 'sources' => ':sources', 'mirrors_json' => ':mirrors',
                    'channel' => ':channel', 'post_url' => ':post_url', 'posted_at' => ':posted_at', 'desc' => ':desc'];
                $same = true;
                foreach ($cols as $col => $ph) {
                    $a = $old[$col] === null ? '' : (string) $old[$col];
                    $b = $row[$ph] === null ? '' : (string) $row[$ph];
                    if ($a !== $b) { $same = false; break; }
                }
                if ($same) {
                    return 'same';
                }
            }
        }

        $cols = 'id,title,core_title,type,year,season,episode,complete,provider,share_url,pwd,status,
            checked_at,sources,mirrors_json,channel,post_url,posted_at,desc,origin,created_at,updated_at';
        $ph = ':id,:title,:core_title,:type,:year,:season,:episode,:complete,:provider,:share_url,:pwd,:status,
            :checked_at,:sources,:mirrors,:channel,:post_url,:posted_at,:desc,:origin,:ts,:ts';
        $sql = "INSERT OR REPLACE INTO resources({$cols}) VALUES({$ph})";
        $pdo->prepare($sql)->execute($row);
        return 'insert';
    }

    private function cleanMirrors(array $mirrors, string $self): array
    {
        $seen = [$self => true];
        $out = [];
        foreach ($mirrors as $m) {
            if (!is_array($m)) continue;
            $url = trim((string) ($m['share_url'] ?? ''));
            if ($url === '' || !preg_match('#^https?://#i', $url) || isset($seen[$url])) continue;
            $tail = basename((string) parse_url($url, PHP_URL_PATH));
            if (mb_strlen($tail) < 6) continue;
            $seen[$url] = true;
            $out[] = [
                'provider' => (string) ($m['provider'] ?? 'unknown'),
                'share_url' => $url,
                'pwd' => ($m['pwd'] ?? null) !== null && $m['pwd'] !== '' ? (string) $m['pwd'] : null,
                'status' => in_array((string) ($m['status'] ?? ''), ['valid', 'invalid', 'unchecked'], true)
                    ? (string) $m['status'] : 'unchecked',
            ];
            if (count($out) >= 12) break;
        }
        return $out;
    }

    public function ftsRebuild(): int
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM resources_fts');
        // FTS5 外部内容表用 content='resources'，同步的是 rowid 而非 id 列
        $pdo->exec("INSERT INTO resources_fts(rowid, title, core_title, desc)
            SELECT rowid, title, core_title, desc FROM resources");
        return (int) $pdo->query('SELECT COUNT(*) FROM resources_fts')->fetchColumn();
    }
}
