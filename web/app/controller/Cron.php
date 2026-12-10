<?php
declare(strict_types=1);

namespace app\controller;

use app\service\AdminAuthService;
use app\service\OpsService;
use think\Response;

/**
 * 定时任务的网页入口：供 1Panel「计划任务 → URL 请求」调用。
 * 无需登录服务器、无需敲 PHP 命令，仅凭后台生成的 token 鉴权。
 */
class Cron
{
    public function run(): Response
    {
        $token = (string) (request()->param('token', ''));
        $task = (string) (request()->param('task', 'all'));
        $svc = new OpsService();

        if (!hash_equals($svc->cronToken(), $token)) {
            return json(['ok' => false, 'msg' => 'invalid token'], 403);
        }
        if (!in_array($task, array_merge(array_keys(OpsService::TASK_LABELS), ['all']), true)) {
            return json(['ok' => false, 'msg' => 'invalid task'], 400);
        }

        try {
            $r = $svc->runTask($task);
            AdminAuthService::log(0, 'cron', OpsService::TASK_LABELS[$task] . '：' . $r['msg'], $r['ok']);
            // 业务失败也返回非 2xx：1Panel「URL 请求」只看 HTTP 状态码，
            // 全回 200 会让锁冲突/同步失败被误判成「任务跑成功了」。
            return json(array_merge(['task' => $task, 'time' => now_utc()], $r), $r['ok'] ? 200 : 500);
        } catch (\Throwable $e) {
            $msg = mb_substr($e->getMessage(), 0, 200);
            AdminAuthService::log(0, 'cron', $task . ' 失败：' . $msg, false);
            return json(['ok' => false, 'msg' => $msg], 500);
        }
    }
}
