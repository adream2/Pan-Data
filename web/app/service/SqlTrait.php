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
            // 不设的话导入时触发器写 FTS 与 ORM 另开连接查询一撞锁就立即报 "database is locked"。
            self::$__pdo->exec('PRAGMA busy_timeout=15000');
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
