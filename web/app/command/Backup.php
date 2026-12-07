<?php
declare(strict_types=1);

namespace app\command;

use think\console\Command;
use think\console\Input;
use think\console\input\Argument;
use think\console\Output;

/** 每日 SQLite 热备（方案 §12.3-9）：.backup API 不锁库，保留 14 份 */
class Backup extends Command
{
    protected function configure()
    {
        $this->setName('backup:db')
            ->addArgument('keep', Argument::OPTIONAL, '保留份数', '14')
            ->setDescription('SQLite 热备到 storage/backups（settings/Cookie/任务等不在 GitHub 仓库，重导不回来）');
    }

    protected function execute(Input $input, Output $output)
    {
        $keep = max(1, (int) $input->getArgument('keep'));
        $src = (string) cfg('db_path');
        if (!is_file($src)) {
            $output->writeln('<error>数据库不存在：' . $src . '</error>');
            return 1;
        }
        $dir = APP_ROOT . '/storage/backups';
        @mkdir($dir, 0775, true);
        $dest = $dir . '/app-' . site_day() . '.sqlite';

        // VACUUM INTO：在线一致快照，不长时间持锁（PDO 无 backup API 封装）
        $source = new \PDO('sqlite:' . $src);
        $source->exec('PRAGMA wal_checkpoint(TRUNCATE)');
        @unlink($dest);
        $source->exec('VACUUM INTO ' . $source->quote($dest));
        $source = null;

        if (!is_file($dest) || filesize($dest) < 1024) {
            $output->writeln('<error>备份失败：输出文件异常</error>');
            return 1;
        }
        $output->writeln('备份完成：' . $dest . '（' . round(filesize($dest) / 1048576, 1) . ' MB）');

        $files = glob($dir . '/app-*.sqlite') ?: [];
        sort($files);
        while (count($files) > $keep) {
            $old = array_shift($files);
            @unlink($old);
            $output->writeln('清理旧备份：' . basename((string) $old));
        }
        return 0;
    }
}
