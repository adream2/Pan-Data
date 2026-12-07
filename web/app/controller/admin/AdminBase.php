<?php
declare(strict_types=1);

namespace app\controller\admin;

use app\controller\Index;
use think\facade\View;
use think\Response;

/** 后台基类：登录守卫 + 后台 layout 渲染 */
class AdminBase extends \app\BaseController
{
    protected function guard(): array
    {
        $this->ensureSession();
        $admin = current_admin();
        if ($admin === null) {
            throw new \think\exception\HttpResponseException(redirect('/admin/login'));
        }
        return $admin;
    }

    /** lib 层的 flash/csrf/session_regenerate_id 依赖原生会话激活；TP 懒启动时手动开启 */
    protected function ensureSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
    }

    protected function layout(string $tpl, array $data, string $title): Response
    {
        $data['adminName'] = current_admin()['name'] ?? '';
        $data['pageLabel'] = $title;
        $data['flash'] = flash();
        $data['pendingCount'] = (int) sdb()->query("SELECT COUNT(*) FROM submissions WHERE status = 'pending'")->fetchColumn();
        $data['openReports'] = (int) sdb()->query("SELECT COUNT(*) FROM reports WHERE status = 'open'")->fetchColumn();
        $content = render_view('admin/r_' . $tpl, $data);
        $data['content'] = $content;
        return Response::create(render_view('admin/layout', $data), 'html');
    }

    protected function go(string $path): Response
    {
        return redirect($path);
    }
}
