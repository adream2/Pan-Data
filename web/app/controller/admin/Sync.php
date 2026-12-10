<?php
declare(strict_types=1);

namespace app\controller\admin;

use app\service\ImportService;
use app\service\SqlTrait;
use think\Response;

class Sync extends AdminBase
{
    use SqlTrait;

    protected string $navKey = 'sync';

    public function index(): Response
    {
        $svc = (new ImportService())->forceOnline();
        $state = $svc->state();
        $idx = $svc->index();
        $err = $svc->lastError();
        $counts = [
            'resources' => (int) $this->one('SELECT COUNT(*) c FROM resources')['c'],
            'quark' => (int) $this->one('SELECT COUNT(*) c FROM resources WHERE provider = "quark"')['c'],
            'fts' => (int) $this->one('SELECT COUNT(*) c FROM resources_fts')['c'],
        ];
        // 分片追平进度：本地已记录 vs 仓库现有
        $remoteShards = count((array) ($idx['shards'] ?? []));
        $localShards = count((array) ($state['shards'] ?? []));
        return $this->render('admin/sync', '数据同步', [
            'state' => $state,
            'indexInfo' => $idx,
            'counts' => $counts,
            // 锁文件是 fopen('c') 常驻的，is_file 永远为 true；必须实际试探 flock 才知道有没有任务在跑
            'lock' => $this->syncRunning(),
            'sourceError' => $err,
            'shardProgress' => ['local' => $localShards, 'remote' => $remoteShards],
        ]);
    }

    /** 试探同步锁是否被占用（试探完立即释放，不影响真实任务） */
    private function syncRunning(): bool
    {
        $f = @fopen(storage_path('sync.lock'), 'c');
        if ($f === false) return false;
        $busy = !flock($f, LOCK_EX | LOCK_NB);
        if (!$busy) flock($f, LOCK_UN);
        fclose($f);
        return $busy;
    }

    /** 分批增量同步，前端循环调用 */
    public function run(): Response
    {
        $n = max(0, (int) request()->post('n', 0));
        try {
            $svc = new ImportService();
            $r = $svc->importBatch($n);
            return $this->ok([
                'done' => (bool) ($r['done'] ?? false),
                'msg' => (string) ($r['progress'] ?? $r['message'] ?? ''),
                'n' => $n,
            ]);
        } catch (\Throwable $e) {
            $this->audit('sync', '同步失败：' . mb_substr($e->getMessage(), 0, 120), false);
            return $this->fail(mb_substr($e->getMessage(), 0, 200));
        }
    }

    public function ftsRebuild(): Response
    {
        try {
            $n = (new ImportService())->ftsRebuild();
            $this->audit('sync', "重建 FTS 索引：{$n} 条");
            return $this->ok(['rows' => $n]);
        } catch (\Throwable $e) {
            return $this->fail($e->getMessage());
        }
    }

    /** 触发 GitHub Actions 采集 */
    public function trigger(): Response
    {
        $token = (string) setting('source.github_token', '');
        $repo = (string) setting('source.github_repo', '');
        if ($token === '' || $repo === '') return $this->fail('请先在数据源设置里配置采集仓库和 Actions Token');
        if (!preg_match('#^[a-zA-Z0-9_.-]+/[a-zA-Z0-9_.-]+$#', $repo)) return $this->fail('仓库格式不合法');

        $ch = curl_init("https://api.github.com/repos/{$repo}/dispatches");
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Accept: application/vnd.github+json',
                'Authorization: Bearer ' . $token,
                'User-Agent: pansou-admin',
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => json_encode(['event_type' => 'collect']),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($err !== '') return $this->fail('请求失败：' . $err);
        if ($code < 200 || $code >= 300) return $this->fail('触发失败（HTTP ' . $code . '）：' . mb_substr((string) $body, 0, 120));
        $this->audit('sync', "触发云端采集：{$repo}");
        return $this->ok();
    }
}
