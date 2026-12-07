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
            ->setDescription('数据源增量导入');
    }

    protected function execute(Input $input, Output $output): int
    {
        $svc = new ImportService();
        $result = $svc->sync((int) $input->getOption('max-shards'), (bool) $input->getOption('force'));
        $output->writeln($result['message']);
        if (!$result['ok']) {
            $output->writeln('<error>sync had errors</error>');
            return 1;
        }
        $output->writeln(sprintf('insert=%d update=%d same=%d shards=%d',
            $result['insert'], $result['update'], $result['same'], count($result['shards'])));
        return 0;
    }
}
