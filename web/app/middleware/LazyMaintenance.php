<?php
declare(strict_types=1);

namespace app\middleware;

use app\service\HousekeepingService;
use Closure;
use think\Request;
use think\Response;

/**
 * 按需维护中间件：每天首次访问做额度重置；真实访问结束后顺带消费转存队列。
 * 全部静默失败，异常绝不影响页面。
 */
class LazyMaintenance
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            (new HousekeepingService())->onRequest(trim($request->pathinfo(), '/'));
        } catch (\Throwable $e) {
            // 静默
        }
        return $next($request);
    }
}
