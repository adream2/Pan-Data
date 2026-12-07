<?php
declare(strict_types=1);

namespace app\middleware;

use Closure;
use think\Request;
use think\Response;

/**
 * 安装检查中间件。
 * P0 阶段只做透传（骨架），P1 建好安装向导后启用：
 * 未安装时非 install 路由 302 到 /install。
 */
class CheckInstalled
{
    public function handle(Request $request, Closure $next): Response
    {
        $path = trim($request->pathinfo(), '/');
        if ($path === 'install' || str_starts_with($path, 'install/') || $path === 'health'
            || $path === 'favicon.ico' || $path === 'favicon.svg' || str_starts_with($path, 'assets/')) {
            return $next($request);
        }
        if (!is_file(storage_path('install.lock'))) {
            return redirect('/install');
        }
        return $next($request);
    }
}
