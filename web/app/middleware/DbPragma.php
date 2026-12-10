<?php
declare(strict_types=1);

namespace app\middleware;

use Closure;
use think\facade\Db;
use think\Request;
use think\Response;

/**
 * 给 ORM（think\Db）连接补 busy_timeout。
 *
 * SqlTrait 的原生 PDO 连接已设 busy_timeout，但 ORM 是另一条独立连接，
 * 默认 0 —— 同步/队列/统计并发写时，前台请求一撞锁就立即抛
 * "database is locked"。WAL 是库级持久设置（由 SqlTrait 首次连接时开启），
 * 这里只负责每个请求连接上的 busy_timeout。
 *
 * 静默失败：未安装时数据库/表不存在，不能因此挡住 install 页面。
 */
class DbPragma
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            Db::query('PRAGMA busy_timeout=30000');
        } catch (\Throwable $e) {
            // 忽略
        }
        return $next($request);
    }
}
