<?php
declare(strict_types=1);

namespace app\command;

use app\service\StatsService;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;

class StatsAggregate extends Command
{
    protected function configure(): void
    {
        $this->setName('stats:aggregate')
            ->addOption('days', null, Option::VALUE_REQUIRED, '回溯天数', '1')
            ->setDescription('统计明细聚合进 stats_daily（按天幂等）');
    }

    protected function execute(Input $input, Output $output): int
    {
        $r = (new StatsService())->aggregate((int) $input->getOption('days'));
        $output->writeln('聚合完成：' . $r['since']);
        return 0;
    }
}
