<?php
declare(strict_types=1);

namespace app\controller;

use app\service\ImportService;
use app\service\InstallerService;
use think\Response;

/**
 * 安装向导：check → schema → import → done
 */
class Install
{
    public function index(): Response
    {
        if (is_file(storage_path('install.lock'))) {
            return Response::create('已安装', 'html', 403);
        }
        $checks = (new InstallerService())->envChecks();
        $html = render_view('install', [
            'title' => '安装向导',
            'checks' => $checks,
            'envOk' => (new InstallerService())->envOk($checks),
            'repo' => [
                'github' => (string) setting('source.repo_github', 'adream2/Pan-Data'),
                'branch' => (string) setting('source.repo_branch', 'data'),
                'proxy' => (string) setting('source.repo_proxy', ''),
                'token' => (string) setting('source.repo_token', ''),
            ],
        ], 'layout');
        return Response::create($html, 'html');
    }

    /** AJAX: step=schema 建库建号；step=import 分批导数；step=done 完成 */
    public function ajax(): Response
    {
        // 安全：中间件对 install/* 放行（未安装时要能访问），
        // 因此这里必须自行拦截已安装站点，否则任何人可 POST step=schema 未授权创建管理员。
        if (is_file(storage_path('install.lock'))) {
            return json(['ok' => false, 'msg' => '站点已安装'], 403);
        }

        $step = (string) ($_POST['step'] ?? $_GET['step'] ?? '');

        if ($step === 'schema') {
            $admin = trim((string) ($_POST['admin'] ?? 'admin'));
            $pass = (string) ($_POST['password'] ?? '');
            $proxy = trim((string) ($_POST['proxy'] ?? ''));
            $token = trim((string) ($_POST['gh_token'] ?? ''));
            if ($admin === '' || strlen($pass) < 6) {
                return json(['ok' => false, 'msg' => '管理员用户名必填，密码至少 6 位']);
            }
            if ($proxy !== '' && !preg_match('#^(https?|socks5h?)://#i', $proxy)) {
                return json(['ok' => false, 'msg' => '代理地址要带协议，例如 http://127.0.0.1:7890']);
            }
            try {
                $pdo = new \PDO('sqlite:' . storage_path(env('DB_FILE', 'app.sqlite')));
                $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
                $pdo->exec((string) file_get_contents(app_root() . '/install/schema.sql'));
                // 幂等：若上次安装中途失败，表和管理员可能已建好；重试时保留原账号密码，不重复插入
                $stmt = $pdo->prepare('INSERT OR IGNORE INTO admins(username,password_hash,created_at) VALUES(?,?,?)');
                $stmt->execute([$admin, password_hash($pass, PASSWORD_DEFAULT), now_utc()]);
                $this->seedSettings($pdo);
                // 境内服务器基本连不上 api.github.com，代理/Token 必须在向导里就能填，
                // 否则装完第一步导入就卡死，还得 SSH 去改配置文件（与既有 web 方案一致）
                if ($proxy !== '') $this->saveSetting($pdo, 'source', 'repo_proxy', $proxy);
                if ($token !== '') $this->saveSetting($pdo, 'source', 'repo_token', $token);
                return json(['ok' => true, 'msg' => '数据库初始化完成']);
            } catch (\Throwable $e) {
                return json(['ok' => false, 'msg' => $e->getMessage()]);
            }
        }

        // 连通性预检：装之前先确认能连上数据仓库，失败给出可操作提示
        if ($step === 'probe') {
            $svc = (new ImportService())->forceOnline()->withConfig([
                'proxy' => trim((string) ($_POST['proxy'] ?? '')),
                'token' => trim((string) ($_POST['gh_token'] ?? '')),
            ]);
            $idx = $svc->index();
            if ($idx === null) {
                return json(['ok' => false, 'msg' => '连不上数据仓库：' . ($svc->lastError() ?: '原因未知')]);
            }
            $shards = count((array) ($idx['shards'] ?? []));
            $total = (int) ($idx['totals']['resources'] ?? 0);
            return json(['ok' => true, 'msg' => "连接正常，数据源共 {$total} 条、{$shards} 个分片",
                'generated_at' => (string) ($idx['generated_at'] ?? '')]);
        }

        if ($step === 'import') {
            $n = max(0, (int) ($_POST['n'] ?? 0));
            try {
                // 生产包不带本地种子，安装导数必须走在线；本地种子仅供开发调试
                $online = (string) ($_POST['online'] ?? '1') !== '0';
                $svc = (new ImportService())->withIndexCache();
                $r = $svc->importBatch($n, $online);
                $idx = $svc->index();
                return json([
                    'ok' => !str_contains((string) ($r['progress'] ?? ''), '失败'),
                    'done' => $r['done'],
                    'n' => $n + 1,
                    'msg' => $r['progress'],
                    'total' => $svc->count(),
                    'steps' => count((array) ($idx['shards'] ?? [])) + 1,
                ]);
            } catch (\Throwable $e) {
                return json(['ok' => false, 'msg' => $e->getMessage()]);
            }
        }

        if ($step === 'done') {
            (new ImportService())->clearIndexCache();
            @file_put_contents(storage_path('install.lock'), now_utc());
            return json(['ok' => true]);
        }

        return json(['ok' => false, 'msg' => 'unknown step'], 400);
    }

    private function saveSetting(\PDO $pdo, string $grp, string $key, string $value): void
    {
        $sql = "INSERT INTO settings(grp,key,value,type,label,sort,updated_at)
            VALUES(?,?,?,'text','安装向导',0,?)
            ON CONFLICT(grp,key) DO UPDATE SET value=excluded.value, updated_at=excluded.updated_at";
        $pdo->prepare($sql)->execute([$grp, $key, $value, now_utc()]);
    }

    private function seedSettings(\PDO $pdo): void
    {
        // 与 Init 命令共用同一份默认值，避免两边不一致
        $data = (string) file_get_contents(app_root() . '/install/settings.json');
        $items = json_decode($data, true) ?: [];
        $stmt = $pdo->prepare('INSERT OR IGNORE INTO settings(grp,key,value,type,label,sort,updated_at)
            VALUES(?,?,?,\'text\',?,?,?)');
        $sort = 0;
        foreach ($items as $grp => $group) {
            foreach ($group as $key => $value) {
                $stmt->execute([$grp, $key, (string) $value, $key, $sort++, now_utc()]);
            }
        }
    }
}
