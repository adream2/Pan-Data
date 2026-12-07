<?php
declare(strict_types=1);

namespace app\command;

use app\service\StatsService;
use think\console\Command;
use think\console\Input;
use think\console\Output;

class StatsPrune extends Command
{
    protected function configure(): void
    {
        $this->setName('stats:prune')->setDescription('按 retention_days 清理统计明细');
    }

    protected function execute(Input $input, Output $output): int
    {
        $n = (new StatsService())->prune();
        $output->writeln('已清理 ' . $n . ' 条明细');
        return 0;
    }
}
