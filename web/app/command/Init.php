<?php
declare(strict_types=1);

namespace app\command;

use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use think\facade\Db;

class Init extends Command
{
    protected function configure(): void
    {
        $this->setName('init')
            ->addOption('force', 'f', Option::VALUE_NONE, '库已存在时仍重跑 schema（幂等），不删数据')
            ->addOption('admin', null, Option::VALUE_REQUIRED, '管理员用户名', 'admin')
            ->addOption('password', null, Option::VALUE_REQUIRED, '管理员密码', '')
            ->setDescription('建库 / 建表 / 预置设置 / 建管理员');
    }

    protected function execute(Input $input, Output $output): int
    {
        $dbPath = storage_path(env('DB_FILE', 'app.sqlite'));
        @mkdir(dirname($dbPath), 0775, true);

        $schema = app_root() . '/install/schema.sql';
        if (!is_file($schema)) {
            $output->writeln('<error>schema.sql not found</error>');
            return 1;
        }

        $pdo = new \PDO('sqlite:' . $dbPath);
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

        $sql = file_get_contents($schema);
        $pdo->exec($sql);

        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")
            ->fetchAll(\PDO::FETCH_COLUMN);
        $output->writeln(sprintf('schema ok: %d tables', count($tables)));

        $this->seedSettings($pdo);
        $output->writeln('settings seeded');

        $admin = (string) $input->getOption('admin');
        $pass = (string) $input->getOption('password');
        if ($pass !== '') {
            $exists = $pdo->prepare('SELECT id FROM admins WHERE username = ?');
            $exists->execute([$admin]);
            if ($exists->fetchColumn()) {
                $output->writeln("admin '{$admin}' already exists, skipped");
            } else {
                $stmt = $pdo->prepare('INSERT INTO admins(username, password_hash, created_at) VALUES(?,?,?)');
                $stmt->execute([$admin, password_hash($pass, PASSWORD_DEFAULT), now_utc()]);
                $output->writeln("admin '{$admin}' created");
            }
        } else {
            $output->writeln('<comment>no password supplied, admin not created</comment>');
        }

        @file_put_contents(storage_path('install.lock'), now_utc());
        $output->writeln('<info>init done</info>');
        return 0;
    }

    private function seedSettings(\PDO $pdo): void
    {
        $defaults = json_decode((string) file_get_contents(app_root() . '/install/settings.json'), true) ?: [];

        $stmt = $pdo->prepare('INSERT OR IGNORE INTO settings(grp,key,value,type,label,sort,updated_at)
            VALUES(?,?,?,\'text\',?,?,?)');
        $sort = 0;
        foreach ($defaults as $grp => $items) {
            foreach ($items as $key => $value) {
                $stmt->execute([$grp, $key, $value, $key, $sort++, now_utc()]);
            }
        }
    }
}
