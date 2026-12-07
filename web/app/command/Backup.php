<?php
declare(strict_types=1);

namespace app\command;

use PDO;
use think\console\Command;
use think\console\Input;
use think\console\Output;

class Backup extends Command
{
    protected function configure(): void
    {
        $this->setName('backup:run')->setDescription('SQLite 在线备份到 storage/backup/');
    }

    protected function execute(Input $input, Output $output): int
    {
        $src = storage_path('app.sqlite');
        if (!is_file($src)) {
            $output->writeln('<error>数据库不存在</error>');
            return 1;
        }
        $dir = storage_path('backup');
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        $dst = $dir . '/app-' . gmdate('Ymd-His') . '.sqlite';
        $pdo = new PDO('sqlite:' . $src);
        $pdo->exec("VACUUM INTO '" . str_replace("'", "''", $dst) . "'");
        // 只保留最近 14 份
        $files = glob($dir . '/app-*.sqlite') ?: [];
        rsort($files);
        foreach (array_slice($files, 14) as $old) @unlink($old);
        $output->writeln('备份完成：' . $dst . '（' . round(filesize($dst) / 1048576, 2) . ' MB）');
        return 0;
    }
}
