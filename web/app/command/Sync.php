<?php
declare(strict_types=1);

namespace app\command;

use think\console\Command;
use think\console\Input;
use think\console\input\Argument;
use think\console\Output;

/**
 * 数据同步（平移自 bin/sync.php，逻辑不改）。
 * cron 用：php think sync auto
 */
class Sync extends Command
{
    protected function configure()
    {
        $this->setName('sync')
            ->addArgument('mode', Argument::OPTIONAL, 'index|hot|auto|all|shard', 'hot')
            ->addArgument('shard', Argument::OPTIONAL, '分片 id（mode=shard 时必填）')
            ->setDescription('从 GitHub 数据仓库同步资源（增量用 auto）');
    }

    protected function execute(Input $input, Output $output)
    {
        $mode = (string) $input->getArgument('mode');
        try {
            switch ($mode) {
                case 'index':
                    $index = repo_index();
                    if ($index === null) {
                        $output->writeln('<error>拉取 index.json 失败</error>');
                        return 1;
                    }
                    $output->writeln('总库存 ' . ($index['totals']['resources'] ?? '?') . ' 条，分片 ' . count($index['shards'] ?? []) . ' 个');
                    foreach (($index['shards'] ?? []) as $s) {
                        $output->writeln(sprintf('  %-9s %6d 条  %s ~ %s', $s['id'], $s['resources'], $s['from'], $s['to']));
                    }
                    break;

                case 'hot':
                    $stat = repo_import_hot();
                    $output->writeln(sprintf(
                        '热文件导入：新增 %d，更新 %d，未变 %d，跳过 %d',
                        $stat['insert'], $stat['update'], $stat['same'] ?? 0, $stat['skip']
                    ));
                    break;

                case 'shard':
                    $id = (string) $input->getArgument('shard');
                    if ($id === '') {
                        $output->writeln('<error>用法：php think sync shard 2026-10</error>');
                        return 1;
                    }
                    $stat = repo_import_shard($id);
                    $output->writeln(sprintf(
                        '分片 %s 导入：新增 %d，更新 %d，未变 %d',
                        $id, $stat['insert'], $stat['update'], $stat['same'] ?? 0
                    ));
                    break;

                case 'auto':
                    $r = repo_auto_sync(0);
                    $output->writeln($r['message']);
                    return $r['ok'] ? 0 : 1;

                case 'all':
                    $index = repo_index();
                    if ($index === null) {
                        $output->writeln('<error>拉取 index.json 失败，检查网络/代理/Token</error>');
                        return 1;
                    }
                    $st = repo_import_hot();
                    $output->writeln(sprintf('热文件：新增 %d，更新 %d，跳过 %d', $st['insert'], $st['update'], $st['skip']));
                    $shards = $index['shards'] ?? [];
                    $totalIns = $st['insert'];
                    $totalUpd = $st['update'];
                    $failed = [];
                    foreach ($shards as $i => $s) {
                        $id = (string) ($s['id'] ?? '');
                        if ($id === '') {
                            continue;
                        }
                        try {
                            $r = repo_import_shard($id);
                            $totalIns += $r['insert'];
                            $totalUpd += $r['update'];
                            $output->writeln(sprintf(
                                '  [%2d/%2d] %-9s 新增 %4d 更新 %4d',
                                $i + 1, count($shards), $id, $r['insert'], $r['update']
                            ));
                        } catch (\Throwable $e) {
                            $failed[] = $id;
                            $output->writeln(sprintf('  [%2d/%2d] %-9s 失败：%s', $i + 1, count($shards), $id, $e->getMessage()));
                        }
                    }
                    $output->writeln(sprintf(
                        '全部完成：新增 %d，更新 %d，库内 %d 条%s',
                        $totalIns, $totalUpd,
                        (int) sdb()->query('SELECT COUNT(*) FROM resources')->fetchColumn(),
                        $failed !== [] ? '（失败分片：' . implode(',', $failed) . '）' : ''
                    ));
                    break;

                default:
                    $output->writeln('<error>用法：php think sync [index|hot|auto|all|shard <id>]</error>');
                    return 1;
            }
        } catch (\Throwable $e) {
            repo_log('cli_sync', false, $e->getMessage());
            $output->writeln('<error>同步失败：' . $e->getMessage() . '</error>');
            return 1;
        }
        return 0;
    }
}
