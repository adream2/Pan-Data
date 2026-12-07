<?php
declare(strict_types=1);

namespace app\command;

use app\service\AccountService;
use app\service\RateLimitService;
use think\console\Command;
use think\console\Input;
use think\console\Output;

/** 每日 0 点重置账号额度与频次窗口：php think account:reset-daily */
class AccountResetDaily extends Command
{
    protected function configure(): void
    {
        $this->setName('account:reset-daily')
            ->setDescription('重置网盘账号每日额度、冷却状态与过期频次窗口');
    }

    protected function execute(Input $input, Output $output): int
    {
        $n = (new AccountService())->resetDaily();
        $pruned = (new RateLimitService())->prune();
        $output->writeln("已重置 {$n} 个账号的每日额度，清理 {$pruned} 条过期频次记录");
        return 0;
    }
}
