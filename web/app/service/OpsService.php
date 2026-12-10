<?php
declare(strict_types=1);

namespace app\service;

use app\service\Pan\DriverFactory;
use think\facade\Db;

/**
 * 运维中心：把原本需要登录服务器敲命令的动作全部网页化。
 * 所有方法均可从后台按钮或带 token 的 URL 调用。
 */
class OpsService
{
    use SqlTrait;

    public const TASK_LABELS = [
        'transfer' => '处理拉新队列',
        'promo' => '自动选品（补货）',
        'sync' => '数据同步（GitHub）',
        'daily' => '每日重置',
        'aggregate' => '统计聚合',
        'fts' => '重建搜索索引',
        'backup' => '数据库备份',
        'all' => '全部自动任务',
    ];

    /** 可视化切换拉新驱动：写入 settings，下次请求立即生效，无需改 .env 或重启 */
    public function switchMode(string $mode): array
    {
        $mode = strtolower(trim($mode));
        if (!in_array($mode, ['http', 'mock', 'cli'], true)) {
            return ['ok' => false, 'msg' => '未知的拉新模式'];
        }
        $where = [['grp', '=', 'pan'], ['key', '=', 'driver']];
        $exists = Db::name('settings')->where($where)->find();
        $data = ['value' => $mode, 'updated_at' => now_utc()];
        if ($exists) {
            Db::name('settings')->where($where)->update($data);
        } else {
            Db::name('settings')->insert(array_merge([
                'grp' => 'pan', 'key' => 'driver', 'type' => 'text',
                'label' => '拉新驱动模式', 'sort' => 0,
            ], $data));
        }
        $label = $mode === 'http' ? '生产（HTTP 直连）' : ($mode === 'cli' ? '旧 CLI（需 node）' : '模拟（Mock）');
        return ['ok' => true, 'msg' => '已切换到' . $label . '，立即生效，无需重启', 'mode' => $mode];
    }

    /** 最近一次维护任务异常（Ops::run 写入），直接在网页里看，不用登录服务器 */
    public function lastErrorLog(): string
    {
        $file = storage_path('logs/ops_error.log');
        if (!is_file($file)) return '';
        $raw = (string) file_get_contents($file);
        $tail = substr($raw, -4000);
        $pos = strrpos($tail, '[');
        if ($pos !== false) $tail = substr($tail, $pos);
        return trim($tail);
    }

    /** 部署自检，逻辑与 diagnose 命令保持一致，但输出给网页渲染 */
    public function diagnose(): array
    {
        $items = [];
        $add = static function (string $label, bool $ok, string $detail = '') use (&$items): void {
            $items[] = ['label' => $label, 'ok' => $ok, 'detail' => $detail];
        };

        $add('PHP >= 8.1', PHP_VERSION_ID >= 80100, PHP_VERSION);
        foreach (['pdo_sqlite', 'mbstring', 'curl', 'openssl'] as $ext) {
            $add('扩展 ' . $ext, extension_loaded($ext));
        }
        $db = storage_path((string) env('DB_FILE', 'app.sqlite'));
        $add('数据库文件', is_file($db), $db);
        $add('storage 可写', is_writable(storage_path()));
        $add('install.lock', is_file(storage_path('install.lock')));

        try {
            $fts = (int) $this->one("SELECT COUNT(*) c FROM sqlite_master WHERE name = 'resources_fts'")['c'];
            $add('FTS5 虚表', $fts > 0);
            $cnt = (int) $this->one('SELECT COUNT(*) c FROM resources')['c'];
            $add('资源数', $cnt > 0, (string) $cnt);
            // WAL 决定并发写是否会互撞；恢复备份/重装后首次连接会自动切回。
            $mode = strtolower((string) ($this->one('PRAGMA journal_mode')['journal_mode'] ?? ''));
            $add('SQLite WAL 模式', $mode === 'wal',
                $mode === 'wal' ? '' : "当前 {$mode}，同步时易报 database is locked；触发一次在线同步即可自动切换");
        } catch (\Throwable $e) {
            $add('数据库可查询', false, $e->getMessage());
        }

        $add('Tailwind CSS 产物', is_file(app_root() . '/public/assets/app.css'));

        // Web 根目录必须指向 public/，否则 storage/ 里的数据库与凭证可被直接下载
        $docRoot = (string) ($_SERVER['DOCUMENT_ROOT'] ?? '');
        $publicDir = realpath(app_root() . '/public');
        $actualRoot = $docRoot !== '' ? realpath($docRoot) : false;
        if ($docRoot !== '' && $actualRoot !== false && $publicDir !== false) {
            $add('Web 根目录指向 public', $actualRoot === $publicDir,
                $actualRoot === $publicDir ? '' : '当前 ' . $actualRoot . '，应为 ' . $publicDir);
        }

        $mode = DriverFactory::mode();
        if ($mode === 'http') {
            $add('curl 扩展（HTTP 驱动必需）', extension_loaded('curl'));
            $add('PHP 原生 HTTP 直连', true, '无需 node/CLI；官方接口签名由 PHP 实现');
        } elseif ($mode === 'cli') {
            $cli = getenv('QUARK_CLI_PATH') ?: storage_path('pan/quark-drive.cjs');
            $add('夸克 CLI 脚本', is_file($cli), $cli);
            $add('Node 可执行文件', function_exists('exec') && $this->nodeAvailable(), 'cli 模式需要 node');
        } else {
            $add('Mock 驱动（验证用）', true, '模拟模式，不产生真实分享（可在运维中心切换）');
        }

        $keySet = (getenv('OAUTH_ENC_KEY') ?: '') !== '' || is_file(storage_path('oauth.key'));
        $add('Token 加密密钥', $keySet, '环境变量 OAUTH_ENC_KEY 或 storage/oauth.key');
        try {
            $cols = array_column($this->rows('PRAGMA table_info(transfers)'), 'name');
            $add('转存表 task_id 列', in_array('task_id', $cols, true));
        } catch (\Throwable $e) {
            $add('转存表 task_id 列', false, $e->getMessage());
        }

        $pass = 0;
        foreach ($items as $item) {
            if ($item['ok']) $pass++;
        }
        return ['items' => $items, 'pass' => $pass, 'total' => count($items), 'ok' => $pass === count($items)];
    }

    /** 执行一个维护任务，返回可直接展示给用户的中文结果 */
    public function runTask(string $task): array
    {
        switch ($task) {
            case 'transfer':
                if ((string) setting('promo.promo_open', '0') !== '1') {
                    return ['ok' => false, 'msg' => '拉新开关未开启，请先在「拉新策略」里开启'];
                }
                $stat = (new TransferService())->process(20);
                return [
                    'ok' => true,
                    'msg' => sprintf(
                        '领取 %d，成功 %d，失败 %d，跳过 %d',
                        $stat['processed'], $stat['success'], $stat['failed'], $stat['skipped']
                    ),
                ];

            case 'promo':
                if ((string) setting('promo.promo_open', '0') !== '1') {
                    return ['ok' => false, 'msg' => '拉新开关未开启，请先在「拉新策略」里开启'];
                }
                $top = max(1, min(200, (int) setting('promo.promo_auto_top', '20')));
                $days = max(1, min(90, (int) setting('promo.promo_auto_days', '7')));
                $r = (new PromoService())->enqueueByHeat($days, $top);
                return ['ok' => true, 'msg' => "自动选品：新增 {$r['added']} 条，跳过 {$r['skipped']} 条（近 {$days} 天热度 Top {$top}）"];

            case 'sync':
                // 每轮只拉 N 个分片（默认 8），多次触发自动续传：
                // 已追平的分片记录在 sync_state.json，下次跳过；剩余数由 remaining 返回。
                // cron 循环调用或在后台点「立即在线同步」即可全量追平，单次请求不会超时。
                $cfg = (int) setting('source.sync_max_shards', 8);
                $max = $cfg < 1 ? 8 : min(100, $cfg);  // 旧库存 0=一次拉完，兼容为 8 分批
                $r = (new ImportService())->forceOnline()->sync($max, false);
                $left = (int) ($r['remaining'] ?? 0);
                return [
                    'ok' => (bool) $r['ok'],
                    'msg' => '在线同步：' . $r['message'] . ($left > 0 ? "（还剩 {$left} 个分片待追平）" : '（已全部追平）'),
                    'remaining' => $left,
                    'todo_total' => (int) ($r['todo_total'] ?? 0),
                    'done' => $left === 0,
                ];

            case 'daily':
                $n = (new AccountService())->resetDaily();
                $p = (new RateLimitService())->prune();
                return ['ok' => true, 'msg' => "已重置 {$n} 个账号额度，清理 {$p} 条过期频次记录"];

            case 'aggregate':
                $r = (new StatsService())->aggregate(1);
                $p = (new StatsService())->prune();
                return ['ok' => true, 'msg' => "统计已聚合（自 {$r['since']}），清理 {$p} 条过期明细"];

            case 'fts':
                $n = (new ImportService())->ftsRebuild();
                return ['ok' => true, 'msg' => "搜索索引已重建 {$n} 条"];

            case 'backup':
                return $this->backupNow();

            case 'all':
                $msgs = [];
                foreach (['transfer', 'daily', 'aggregate'] as $sub) {
                    $r = $this->runTask($sub);
                    $msgs[] = self::TASK_LABELS[$sub] . '：' . $r['msg'];
                }
                return ['ok' => true, 'msg' => implode('；', $msgs)];

            default:
                return ['ok' => false, 'msg' => '未知任务：' . $task];
        }
    }

    /** 清空本站统计明细（不可恢复，需二次确认） */
    public function resetStats(): array
    {
        $n = $this->exec('DELETE FROM search_logs');
        $n += $this->exec('DELETE FROM page_views');
        $n += $this->exec('DELETE FROM stats_daily');
        return ['ok' => true, 'msg' => "已清空 {$n} 条统计明细"];
    }

    /** SQLite 在线备份，保留最近 14 份 */
    public function backupNow(): array
    {
        $src = storage_path((string) env('DB_FILE', 'app.sqlite'));
        if (!is_file($src)) return ['ok' => false, 'msg' => '数据库文件不存在'];
        $dir = storage_path('backup');
        if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
            return ['ok' => false, 'msg' => '无法创建备份目录'];
        }
        $dst = $dir . '/app-' . gmdate('Ymd-His') . '.sqlite';
        try {
            $pdo = new \PDO('sqlite:' . $src);
            $pdo->exec("VACUUM INTO '" . str_replace("'", "''", $dst) . "'");
        } catch (\Throwable $e) {
            return ['ok' => false, 'msg' => '备份失败：' . mb_substr($e->getMessage(), 0, 160)];
        }
        $files = glob($dir . '/app-*.sqlite') ?: [];
        rsort($files);
        foreach (array_slice($files, 14) as $old) @unlink($old);
        $size = round(filesize($dst) / 1048576, 2);
        return ['ok' => true, 'msg' => "备份完成：{$size} MB", 'file' => basename($dst)];
    }

    public function backups(): array
    {
        $dir = storage_path('backup');
        if (!is_dir($dir)) return [];
        $files = glob($dir . '/app-*.sqlite') ?: [];
        rsort($files);
        return array_map(static function (string $f): array {
            return [
                'name' => basename($f),
                'size' => round(filesize($f) / 1048576, 2),
                'time' => date('Y-m-d H:i:s', filemtime($f)),
            ];
        }, $files);
    }

    public function backupPath(string $name): ?string
    {
        if (!preg_match('/^app-\d{8}-\d{6}\.sqlite$/', $name)) return null;
        $path = storage_path('backup/' . $name);
        return is_file($path) ? $path : null;
    }

    /** 从服务器已有备份恢复（无上传大小限制，推荐） */
    public function restoreBackup(string $name): array
    {
        $path = $this->backupPath($name);
        if ($path === null) return ['ok' => false, 'msg' => '备份不存在或名称非法'];
        return $this->restoreFrom($path, '备份 ' . $name);
    }

    /** 从本地上传的备份文件恢复 */
    public function restoreUploaded(array $file): array
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'msg' => '上传失败（错误码 ' . $error . '，请检查 PHP upload_max_filesize）'];
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) return ['ok' => false, 'msg' => '上传文件无效'];
        $size = (int) ($file['size'] ?? 0);
        if ($size < 1024 || $size > 200 * 1048576) {
            return ['ok' => false, 'msg' => '备份文件大小需在 1KB～200MB 之间'];
        }
        $staging = storage_path('tmp');
        if (!is_dir($staging) && !mkdir($staging, 0775, true)) {
            return ['ok' => false, 'msg' => '无法创建暂存目录'];
        }
        $dst = $staging . '/restore-' . bin2hex(random_bytes(8)) . '.sqlite';
        if (!@copy($tmp, $dst)) return ['ok' => false, 'msg' => '暂存上传文件失败'];
        $r = $this->restoreFrom($dst, '上传备份 ' . basename((string) ($file['name'] ?? 'backup.sqlite')));
        @unlink($dst);
        return $r;
    }

    /** 校验备份是完整 SQLite 且含本站资源表 */
    private function validateBackup(string $path): array
    {
        try {
            $p = new \PDO('sqlite:' . $path);
            $integrity = (string) $p->query('PRAGMA integrity_check')->fetchColumn();
            if ($integrity !== 'ok') return ['ok' => false, 'msg' => '备份文件完整性校验失败：' . $integrity];
            $tables = (int) $p->query('SELECT COUNT(*) FROM sqlite_master WHERE type="table" AND name="resources"')->fetchColumn();
            if ($tables < 1) return ['ok' => false, 'msg' => '这不是本站数据库备份（缺少 resources 表）'];
            return ['ok' => true];
        } catch (\Throwable $e) {
            return ['ok' => false, 'msg' => '无法读取备份：' . mb_substr($e->getMessage(), 0, 140)];
        }
    }

    /** 公共恢复流程：校验 → 自动备份当前库 → 原子替换 → 断开旧连接 → 验证 */
    private function restoreFrom(string $src, string $label): array
    {
        $check = $this->validateBackup($src);
        if (!$check['ok']) return $check;

        $db = storage_path((string) env('DB_FILE', 'app.sqlite'));
        $bak = $this->backupNow();
        if (!$bak['ok']) return ['ok' => false, 'msg' => '恢复前自动备份失败，已中止：' . $bak['msg']];

        $tmp = $db . '.restore-' . bin2hex(random_bytes(6));
        if (!@copy($src, $tmp)) return ['ok' => false, 'msg' => '无法写入数据库文件，请检查 storage 权限'];
        if (!@rename($tmp, $db)) {
            @unlink($tmp);
            return ['ok' => false, 'msg' => '数据库替换失败；当前库未改动，可用自动备份 ' . $bak['file'] . ' 恢复'];
        }
        @unlink($db . '-wal');
        @unlink($db . '-shm');
        self::resetPdo();

        try {
            $p = new \PDO('sqlite:' . $db);
            $cnt = (int) $p->query('SELECT COUNT(*) FROM resources')->fetchColumn();
        } catch (\Throwable $e) {
            return ['ok' => false, 'msg' => '恢复后校验失败：' . mb_substr($e->getMessage(), 0, 140) . '；可用自动备份 ' . $bak['file'] . ' 回退'];
        }
        return ['ok' => true, 'msg' => '已从' . $label . '恢复，资源 ' . $cnt . ' 条；恢复前已自动备份 ' . $bak['file']];
    }

    /** 中转目录堆积概览：官方无删除接口，只能提醒人工清理 */
    public function pantryStatus(): array
    {
        $row = $this->one("SELECT COUNT(*) c FROM transfers WHERE status='active'");
        $total = (int) ($row['c'] ?? 0);
        $cleanedAt = (string) setting('ops.pantry_cleaned_at', '');
        $cleanedCount = (int) setting('ops.pantry_cleaned_count', '0');
        $since = max(0, $total - $cleanedCount);
        return [
            'total' => $total,
            'since' => $since,
            'cleanedAt' => $cleanedAt,
            'needClean' => $since >= 50,
        ];
    }

    public function markPantryCleaned(): array
    {
        $row = $this->one("SELECT COUNT(*) c FROM transfers WHERE status='active'");
        $total = (int) ($row['c'] ?? 0);
        $this->saveSetting('ops', 'pantry_cleaned_at', now_utc());
        $this->saveSetting('ops', 'pantry_cleaned_count', (string) $total);
        return ['ok' => true, 'msg' => '已记录清理，当前累计转存 ' . $total . ' 份'];
    }

    /** 定时任务专用密钥：只在后台生成一次，不出现在任何命令行里 */
    public function cronToken(): string
    {
        $token = (string) setting('ops.cron_token', '');
        if (preg_match('/^[a-f0-9]{40}$/', $token) === 1) return $token;
        $token = bin2hex(random_bytes(20));
        $this->saveSetting('ops', 'cron_token', $token);
        return $token;
    }

    public function rotateCronToken(): string
    {
        $token = bin2hex(random_bytes(20));
        $this->saveSetting('ops', 'cron_token', $token);
        return $token;
    }

    /**
     * 需要 cron 的任务只剩两条：数据同步必须定时；拉新队列作为兜底（有人访问时已会自动消费）。
     * 选品、每日重置、统计聚合已改为访问触发，不再出现在 cron 列表。
     */
    public function cronUrls(): array
    {
        $token = $this->cronToken();
        $base = rtrim((string) request()->domain(), '/');
        $plan = [
            'sync' => ['由你决定（建议每 2 小时或更长）', '必配'],
            'transfer' => ['每分钟（可选兜底）', '可选'],
        ];
        $urls = [];
        foreach ($plan as $task => [$freq, $tag]) {
            $url = $base . '/cron/run?token=' . $token . '&task=' . $task;
            $urls[] = [
                'task' => $task,
                'label' => self::TASK_LABELS[$task],
                'freq' => $freq,
                'tag' => $tag,
                'url' => $url,
                // 数据同步分批跑：URL 请求类型每次只拉一批，需多次触发。
                // 循环脚本 1Panel 选「执行脚本」类型，一次追平全部变化分片。
                // 必须带浏览器 UA：Cloudflare 的 Bot 规则会拦 curl 默认 UA（表现为
                // "Sorry, you have been blocked" 的 HTML，HTTP 403/1020）。
                // 若站点套了 CF 且 WAF 按路径/查询串拦截，换 UA 也过不了——那种情况
                // 改用运维中心的「CLI 直连脚本」，容器内 php think 不走 HTTP，彻底绕开 CF。
                // 每轮打印响应+HTTP码，失败即停，面板任务日志里能直接看到原因。
                'script' => $task === 'sync'
                    ? 'UA="Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36"; for i in $(seq 1 20); do r=$(curl -sS -A "$UA" -H "Accept: application/json" -w "\nHTTP:%{http_code}\n" "' . $url . '" 2>&1); echo "--- round $i --- $r"; case "$r" in *\'\"remaining\":0\'*) break;; esac; case "$r" in *HTTP:200*) ;; *) break;; esac; done'
                    : '',
                // CLI 直连：容器内 php think，不经过 nginx/CF，站点套 Cloudflare 时用这条。
                // 路径按 1Panel 约定（容器内 /www/sites/<域名>/index），容器名/域名按实际改。
                'cli_script' => $task === 'sync'
                    ? 'docker exec -u www-data PHP84 php /www/sites/pansou.lxzt.fun/index/think sync:run --max-shards=8 --catchup'
                    : '',
            ];
        }
        return $urls;
    }

    /** 一键生成本地 token 加密密钥，免去手工执行 php -r 生成 base64 */
    public function ensureKey(): array
    {
        if ((getenv('OAUTH_ENC_KEY') ?: '') !== '') {
            return ['ok' => false, 'msg' => '已使用环境变量 OAUTH_ENC_KEY，无需生成'];
        }
        $path = storage_path('oauth.key');
        if (is_file($path)) {
            return ['ok' => false, 'msg' => '本地密钥已存在，请妥善保管，删除会导致已授权账号失效'];
        }
        $key = bin2hex(random_bytes(16));
        if (file_put_contents($path, $key, LOCK_EX) === false) {
            return ['ok' => false, 'msg' => '密钥文件写入失败，请检查 storage 目录权限'];
        }
        @chmod($path, 0600);
        return ['ok' => true, 'msg' => '已生成本地密钥 storage/oauth.key（不会随打包分发）'];
    }

    public function keyStatus(): array
    {
        if ((getenv('OAUTH_ENC_KEY') ?: '') !== '') return ['ok' => true, 'source' => '环境变量', 'needGenerate' => false];
        $exists = is_file(storage_path('oauth.key'));
        return ['ok' => $exists, 'source' => $exists ? '本地密钥文件' : '未设置', 'needGenerate' => !$exists];
    }

    private function nodeAvailable(): bool
    {
        $node = getenv('NODE_BIN') ?: 'node';
        $out = [];
        $code = -1;
        @exec(escapeshellarg($node) . ' --version 2>&1', $out, $code);
        return $code === 0;
    }

    /** 运维中心一键填入站长 IP（统计排除用） */
    public function setWebmasterIp(string $ip): void
    {
        $this->saveSetting('site', 'webmaster_ip', $ip);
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
