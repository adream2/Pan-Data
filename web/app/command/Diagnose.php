<?php
declare(strict_types=1);

namespace app\command;

use think\console\Command;
use think\console\Input;
use think\console\Output;

/** 线上排障：一条命令查环境/库表/数据/权限（延续原 bin/diagnose.php 的角色） */
class Diagnose extends Command
{
    protected function configure()
    {
        $this->setName('diagnose')->setDescription('环境自检：扩展/库表/数据量/可写性/管理员');
    }

    protected function execute(Input $input, Output $output)
    {
        $ok = fn(bool $b) => $b ? '<info>✓</info>' : '<error>✗</error>';

        $output->writeln('PHP ' . PHP_VERSION . ' · ' . PHP_EOL);
        foreach (['pdo_sqlite', 'curl', 'mbstring', 'json', 'fileinfo'] as $ext) {
            $output->writeln($ok(extension_loaded($ext)) . " 扩展 $ext");
        }

        // 可写性
        foreach (['storage', 'storage/cache', 'runtime'] as $dir) {
            $path = APP_ROOT . '/' . $dir;
            @mkdir($path, 0775, true);
            $w = @file_put_contents($path . '/.diag_probe', 'x') !== false;
            @unlink($path . '/.diag_probe');
            $output->writeln($ok($w) . " 可写 $dir");
        }

        // 数据库与表
        try {
            $db = sdb();
            $output->writeln($ok(true) . ' 数据库连接：' . cfg('db_path'));
            $required = ['resources', 'settings', 'admins', 'search_logs', 'clicks',
                'page_views', 'visitor_days', 'visitor_classes', 'visitor_ips', 'referrers'];
            $existing = [];
            foreach ($db->query("SELECT name FROM sqlite_master WHERE type='table'") as $r) {
                $existing[] = $r['name'];
            }
            foreach ($required as $t) {
                $output->writeln($ok(in_array($t, $existing, true)) . " 表 $t"
                    . (!in_array($t, $existing, true) ? '  ← 缺表！跑 php think init 或重装' : ''));
            }
            $output->writeln('  资源总数：' . number_format((int) $db->query('SELECT COUNT(*) FROM resources')->fetchColumn()));
            $output->writeln('  管理员数：' . (int) $db->query('SELECT COUNT(*) FROM admins')->fetchColumn());
            $fts = $db->query("SELECT COUNT(*) FROM sqlite_master WHERE name='resources_fts'")->fetchColumn();
            $output->writeln($ok((int) $fts === 1) . ' FTS5 索引' . ((int) $fts === 1
                ? '（' . number_format((int) $db->query('SELECT COUNT(*) FROM resources_fts')->fetchColumn()) . ' 条）'
                : '  ← 缺失，跑 php think sync all 会重建'));
        } catch (\Throwable $e) {
            $output->writeln('<error>数据库异常：' . $e->getMessage() . '</error>');
        }

        // 关键文件
        foreach (['public/assets/app.css', 'vendor/autoload.php', 'lib/bootstrap.php'] as $f) {
            $output->writeln($ok(is_file(APP_ROOT . '/' . $f)) . " 文件 $f");
        }
        return 0;
    }
}
