<?php
declare(strict_types=1);

namespace app\controller\admin;

use think\facade\View;
use think\Response;

/** 同步与采集：增量同步 / 热文件 / 分片 / 本地采集 / 触发云端（动作平移 admin.php） */
class SyncC extends AdminBase
{
    public function index(): Response
    {
        $this->guard();
        $index = null;
        $indexErr = '';
        try {
            $index = repo_index();
            if ($index === null) {
                $indexErr = '拉取 index.json 失败（检查网络或 repo.proxy 配置）';
            }
        } catch (\Throwable $e) {
            $indexErr = $e->getMessage();
        }
        $state = repo_sync_state();
        return $this->layout('sync', [
            'index' => $index,
            'indexErr' => $indexErr,
            'lastRun' => (string) ($state['last_run'] ?? ''),
            'dataVersion' => (string) ($state['generated_at'] ?? ''),
            'dbTotal' => (int) sdb()->query('SELECT COUNT(*) FROM resources')->fetchColumn(),
            'logs' => sdb()->query('SELECT * FROM logs ORDER BY id DESC LIMIT 10')->fetchAll(),
            'ghConfigured' => (string) repo_conf('github_token', '') !== '',
            'crawlChannels' => implode(',', (array) cfg('crawler.channels', [])),
        ], '同步与采集');
    }

    public function act(): Response
    {
        $this->guard();
        csrf_check();
        $action = (string) input('post.action', '');
        @set_time_limit(0);

        if ($action === 'sync_auto') {
            $r = repo_auto_sync(2); // web 请求只做热文件 + 最多 2 个分片，全量交给 cron
            flash(str_replace("\n", '；', $r['message']), $r['ok'] ? 'ok' : 'err');
        } elseif ($action === 'sync_hot') {
            try {
                $stat = repo_import_hot();
                flash("同步完成：新增 {$stat['insert']}，更新 {$stat['update']}，跳过 {$stat['skip']}");
            } catch (\Throwable $e) {
                flash('同步失败：' . $e->getMessage(), 'err');
            }
        } elseif ($action === 'sync_shard') {
            try {
                $stat = repo_import_shard(trim((string) input('post.shard', '')));
                flash("分片导入完成：新增 {$stat['insert']}，更新 {$stat['update']}");
            } catch (\Throwable $e) {
                flash('分片导入失败：' . $e->getMessage(), 'err');
            }
        } elseif ($action === 'crawl') {
            $channels = array_filter(array_map('trim', explode(',', (string) input('post.channels', ''))));
            @set_time_limit(300);
            $count = 0;
            $sum = 0;
            foreach ($channels as $ch) {
                if (!preg_match('/^[A-Za-z0-9_]{3,40}$/', $ch)) {
                    continue;
                }
                $stat = crawler_ingest($ch, (int) input('post.pages', 1));
                $sum += $stat['insert'];
                $count++;
            }
            flash("采集完成：{$count} 个频道，新增 {$sum} 条");
        } elseif ($action === 'trigger') {
            $wf = (string) input('post.workflow', '');
            $token = (string) repo_conf('github_token', '');
            $repo = (string) repo_conf('github_repo', '');
            $file = (array) cfg('github.workflows', [])[$wf] ?? null;
            if ($token === '' || $repo === '' || $file === null) {
                flash('未配置 GitHub token / 仓库', 'err');
            } else {
                $resp = http_post_json(
                    "https://api.github.com/repos/{$repo}/actions/workflows/{$file}/dispatches",
                    ['ref' => 'main'],
                    $token
                );
                flash($resp['code'] === 204 ? "已触发 {$wf}，几分钟后数据会更新" : '触发失败：HTTP ' . $resp['code'],
                    $resp['code'] === 204 ? 'ok' : 'err');
            }
        }
        return $this->go('/admin/sync');
    }
}
