<?php
declare(strict_types=1);

namespace app\command;

use app\service\PromoService;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;

/** 无感拉新自动选品：php think promo:select [--top=20] [--days=7] [--keyword=] */
class PromoSelect extends Command
{
    protected function configure(): void
    {
        $this->setName('promo:select')
            ->setDescription('自动选品加入拉新队列（热度 Top N / 关键词匹配）')
            ->addOption('top', 't', Option::VALUE_REQUIRED, '选品数量', '20')
            ->addOption('days', 'd', Option::VALUE_REQUIRED, '热度统计天数', '7')
            ->addOption('keyword', 'k', Option::VALUE_REQUIRED, '关键词匹配标题', '')
            ->addOption('mode', 'm', Option::VALUE_REQUIRED, 'heat=热度 / keyword=关键词', 'heat');
    }

    protected function execute(Input $input, Output $output): int
    {
        if ((string) setting('promo.promo_open', '0') !== '1') {
            $output->writeln('<error>拉新开关未开启（promo.promo_open=0）</error>');
            return 1;
        }
        $svc = new PromoService();
        $limit = max(1, min(200, (int) $input->getOption('top')));
        $keyword = trim((string) $input->getOption('keyword'));
        $mode = (string) $input->getOption('mode');

        if ($mode === 'keyword') {
            $r = $keyword !== '' ? $svc->enqueueByKeyword($keyword, $limit) : ['added' => 0, 'skipped' => 0];
        } else {
            $r = $svc->enqueueByHeat(max(1, min(90, (int) $input->getOption('days'))), $limit, $keyword);
        }
        $output->writeln(sprintf('选品完成：加入 %d 条，跳过 %d 条', $r['added'], $r['skipped']));
        return 0;
    }
}
