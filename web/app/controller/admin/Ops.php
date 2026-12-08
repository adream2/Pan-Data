<?php
declare(strict_types=1);

namespace app\controller\admin;

use app\service\AdminAuthService;
use app\service\OpsService;
use app\service\Pan\DriverFactory;
use app\service\SqlTrait;
use think\Response;

/** 运维中心：所有维护动作都在网页上完成，不再依赖服务器命令行。 */
class Ops extends AdminBase
{
    use SqlTrait;

    protected string $navKey = 'ops';

    public function index(): Response
    {
        $svc = new OpsService();
        return $this->render('admin/ops', '运维中心', [
            'diag' => $svc->diagnose(),
            'errorLog' => $svc->lastErrorLog(),
            'urls' => $svc->cronUrls(),
            'backups' => $svc->backups(),
            'keyStatus' => $svc->keyStatus(),
            'pantry' => $svc->pantryStatus(),
            'webmasterIp' => (string) setting('site.webmaster_ip', ''),
            'myIp' => client_ip(),
            'driver' => DriverFactory::mode(),
            'promoOpen' => (string) setting('promo.promo_open', '0') === '1',
            'logs' => $this->rows(
                "SELECT created_at, kind, ok, message FROM logs
                 WHERE kind IN ('ops','cron') ORDER BY id DESC LIMIT 15"
            ),
        ]);
    }

    public function diagnose(): Response
    {
        return $this->ok(['diag' => (new OpsService())->diagnose()]);
    }

    /** 一键执行：transfer / daily / aggregate / fts / backup / reset_stats / all */
    public function run(): Response
    {
        $task = (string) request()->post('task', '');
        $allowed = array_merge(array_keys(OpsService::TASK_LABELS), ['reset_stats']);
        if (!in_array($task, $allowed, true)) return $this->fail('未知操作');

        try {
            $svc = new OpsService();
            $r = $task === 'reset_stats' ? $svc->resetStats() : $svc->runTask($task);
            $label = $task === 'reset_stats' ? '清空统计明细' : OpsService::TASK_LABELS[$task];
            $this->audit('ops', $label . '：' . $r['msg'], $r['ok']);
            return $this->ok(['msg' => $r['msg'], 'result' => $r]);
        } catch (\Throwable $e) {
            $msg = mb_substr($e->getMessage(), 0, 200);
            // 500 页在前端只会露出一截 CSS；完整异常写本地文件，1Panel 里直接看。
            try {
                $dir = storage_path('logs');
                if (!is_dir($dir)) @mkdir($dir, 0775, true);
                $line = sprintf(
                    "[%s] task=%s\n%s\n%s:%d\n%s\n\n",
                    date('Y-m-d H:i:s'), $task, $msg,
                    $e->getFile(), $e->getLine(),
                    mb_substr($e->getTraceAsString(), 0, 4000)
                );
                @file_put_contents($dir . '/ops_error.log', $line, FILE_APPEND | LOCK_EX);
            } catch (\Throwable $ignore) {
            }
            $this->audit('ops', $task . ' 失败：' . $msg, false);
            return $this->fail($msg);
        }
    }

    /** 恢复数据库：可选已有备份名，或上传 .sqlite 文件 */
    public function restore(): Response
    {
        $svc = new OpsService();
        $up = $_FILES['backup'] ?? null;
        try {
            if (is_array($up) && (int) ($up['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $r = $svc->restoreUploaded($up);
            } else {
                $r = $svc->restoreBackup((string) request()->post('name', ''));
            }
            $this->audit('ops', '恢复数据库：' . $r['msg'], $r['ok']);
            return $r['ok'] ? $this->ok($r) : $this->fail($r['msg']);
        } catch (\Throwable $e) {
            $msg = mb_substr($e->getMessage(), 0, 200);
            $this->audit('ops', '恢复数据库异常：' . $msg, false);
            return $this->fail($msg);
        }
    }

    /** 标记夸克中转目录已人工清空 */
    public function markPantry(): Response
    {
        $r = (new OpsService())->markPantryCleaned();
        $this->audit('ops', '标记中转目录已清理');
        return $this->ok($r);
    }

    /** 把当前访问 IP 一键填入站长 IP（统计排除） */
    public function fillIp(): Response
    {
        $ip = client_ip();
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) return $this->fail('当前 IP 无法识别，请在站点设置中手动填写');
        (new OpsService())->setWebmasterIp($ip);
        $this->audit('ops', '一键填入站长 IP：' . $ip);
        return $this->ok(['msg' => '已填入站长 IP：' . $ip, 'ip' => $ip]);
    }

    /** 一键切换拉新模式（生产 HTTP / 模拟 Mock），无需改配置和重启 */
    public function switchMode(): Response
    {
        $mode = (string) request()->post('mode', '');
        try {
            $r = (new OpsService())->switchMode($mode);
            if (!$r['ok']) return $this->fail($r['msg']);
            $this->audit('ops', '切换拉新模式：' . $r['mode']);
            return $this->ok($r);
        } catch (\Throwable $e) {
            return $this->fail(mb_substr($e->getMessage(), 0, 200));
        }
    }

    /** 重置定时任务链接中的密钥（旧链接立即失效） */
    public function rotateToken(): Response
    {
        $token = (new OpsService())->rotateCronToken();
        $this->audit('ops', '重置定时任务密钥');
        return $this->ok(['token' => $token]);
    }

    /** 一键生成本地 token 加密密钥，无需手工运行 php -r */
    public function ensureKey(): Response
    {
        $r = (new OpsService())->ensureKey();
        $this->audit('ops', '生成 Token 加密密钥：' . $r['msg'], $r['ok']);
        return $this->ok($r);
    }

    public function download(): Response
    {
        $name = (string) request()->get('name', '');
        $path = (new OpsService())->backupPath($name);
        if ($path === null) return response('文件不存在', 404)->contentType('text/plain');
        return response((string) file_get_contents($path), 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="' . basename($path) . '"',
        ]);
    }
}
