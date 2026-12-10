<?php
declare(strict_types=1);

namespace app\service;

use PDO;

/** 轻量原生 PDO 访问，绕开 ORM 的命名参数绑定差异。 */
trait SqlTrait
{
    private static ?PDO $__pdo = null;

    private function pdo(): PDO
    {
        if (!self::$__pdo instanceof PDO) {
            self::$__pdo = new PDO('sqlite:' . storage_path((string) env('DB_FILE', 'app.sqlite')));
            self::$__pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            // SQLite 只认 PRAGMA busy_timeout（PDO::ATTR_TIMEOUT 对它无效）。
            // WAL 是库级持久设置，写一次就一直生效；读不阻塞写，导入时 FTS 触发器
            // 与前台查询/统计并发写不会再互撞。恢复备份或重装后首次连接会自动切回。
            // 注意：切模式时若有其他连接持锁，PRAGMA 会短暂等待，包 try 里不影响主流程。
            try {
                self::$__pdo->exec('PRAGMA journal_mode=WAL');
                self::$__pdo->exec('PRAGMA synchronous=NORMAL');
            } catch (\Throwable $e) {
            }
            self::$__pdo->exec('PRAGMA busy_timeout=30000');
        }
        return self::$__pdo;
    }

    /** 数据库文件被替换后必须断开旧连接，否则后续查询仍指向旧 inode */
    protected static function resetPdo(): void
    {
        self::$__pdo = null;
    }

    private function rows(string $sql, array $bind = []): array
    {
        $st = $this->pdo()->prepare($sql);
        $st->execute($bind);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    private function one(string $sql, array $bind = []): ?array
    {
        $st = $this->pdo()->prepare($sql);
        $st->execute($bind);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r === false ? null : $r;
    }

    private function exec(string $sql, array $bind = []): int
    {
        $st = $this->pdo()->prepare($sql);
        $st->execute($bind);
        return $st->rowCount();
    }
}
