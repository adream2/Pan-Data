<?php
declare(strict_types=1);

namespace app\middleware;

use app\service\AdminAuthService;
use Closure;
use think\Request;
use think\Response;

/** 后台鉴权：登录态 + POST CSRF 双提交校验。 */
class AdminAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $path = trim($request->pathinfo(), '/');
        if ($path === 'admin/login') {
            return $next($request);
        }

        if (AdminAuthService::currentId() === null) {
            if ($request->isAjax()) {
                return json(['ok' => false, 'msg' => '登录已过期，请重新登录', 'code' => 401], 401);
            }
            return redirect('/admin/login');
        }

        if ($request->method() === 'POST') {
            $csrf = (string) ($request->post('csrf_token', '') ?: $request->header('X-CSRF-Token', ''));
            if (!AdminAuthService::checkCsrf($csrf)) {
                return json(['ok' => false, 'msg' => 'CSRF 校验失败'], 403);
            }
        }

        return $next($request);
    }
}
