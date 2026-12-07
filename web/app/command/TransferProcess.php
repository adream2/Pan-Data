<?php
declare(strict_types=1);

namespace app\command;

use app\service\TransferService;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;

/** 消费转存队列（cron 每分钟）：php think transfer:process [--limit=20] */
class TransferProcess extends Command
{
    protected function configure(): void
    {
        $this->setName('transfer:process')
            ->setDescription('消费网盘转存队列，生成 1 天有效分享链接')
            ->addOption('limit', 'l', Option::VALUE_REQUIRED, '单轮最多处理条数', '20')
            ->addOption('force', 'f', Option::VALUE_NONE, '忽略 promo_auto_approve=0 强制消费');
    }

    protected function execute(Input $input, Output $output): int
    {
        if ((string) setting('promo.promo_open', '0') !== '1') {
            $output->writeln('拉新开关未开启（promo.promo_open=0），跳过');
            return 0;
        }
        if ((string) setting('promo.promo_auto_approve', '1') !== '1' && !$input->getOption('force')) {
            $output->writeln('自动执行已关闭（promo.promo_auto_approve=0），跳过；可用 --force 强制消费');
            return 0;
        }

        $limit = max(1, min(200, (int) $input->getOption('limit')));
        $stat = (new TransferService())->process($limit);
        $output->writeln(sprintf(
            '处理完成：领取 %d，成功 %d，失败 %d，跳过 %d',
            $stat['processed'], $stat['success'], $stat['failed'], $stat['skipped']
        ));
        return 0;
    }
}
