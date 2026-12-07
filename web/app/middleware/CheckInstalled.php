<?php
declare(strict_types=1);

namespace app\middleware;

/**
 * 安装引导：未安装（无管理员且无 installed_at 标记）时，除 /install 外的一切
 * 页面请求都引导到安装向导；已安装后访问 /install 会看到"已安装"提示并锁定。
 */
class CheckInstalled
{
    public function handle($request, \Closure $next)
    {
        $path = strtolower(trim($request->pathinfo(), '/'));
        $isInstallPage = $path === 'install';
        if (!$isInstallPage && !installer_installed()) {
            return redirect('/install');
        }
        return $next($request);
    }
}
