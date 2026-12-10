<?php
declare(strict_types=1);

namespace app\command;

use app\service\ImportService;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;

class Sync extends Command
{
    protected function configure(): void
    {
        $this->setName('sync:run')
            ->addOption('max-shards', null, Option::VALUE_REQUIRED, '本轮最多处理几个分片', '0')
            ->addOption('force', null, Option::VALUE_NONE, '忽略无变化判断强制重跑')
            ->addOption('catchup', null, Option::VALUE_NONE, '一条命令内循环追平所有变化分片，不经过 HTTP（可绕开 Cloudflare）')
            ->setDescription('数据源增量导入');
    }

    protected function execute(Input $input, Output $output): int
    {
        $svc = (new ImportService())->forceOnline();
        $max = (int) $input->getOption('max-shards');
        $force = (bool) $input->getOption('force');
        $catchup = (bool) $input->getOption('catchup');
        if ($max < 1) $max = 8; // CLI 默认分批，避免单次事务撑爆内存

        $round = 0;
        do {
            $round++;
            $result = $svc->sync($max, $force && $round === 1);
            $output->writeln(sprintf('[round %d] %s', $round, $result['message']));
            if (!$result['ok']) {
                $output->writeln('<error>sync had errors</error>');
                return 1;
            }
            $output->writeln(sprintf('insert=%d update=%d same=%d shards=%d remaining=%d',
                $result['insert'], $result['update'], $result['same'],
                count($result['shards']), (int) ($result['remaining'] ?? 0)));
            $remaining = (int) ($result['remaining'] ?? 0);
        } while ($catchup && $remaining > 0 && $round < 100);

        return 0;
    }
}
