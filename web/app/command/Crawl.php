<?php
declare(strict_types=1);

namespace app\command;

use think\console\Command;
use think\console\Input;
use think\console\input\Argument;
use think\console\Output;

/** 本地采集（t.me/s 网页预览），平移自 bin/crawl.php */
class Crawl extends Command
{
    protected function configure()
    {
        $this->setName('crawl')
            ->addArgument('channels', Argument::OPTIONAL, '频道名，逗号分隔（缺省用配置）', '')
            ->addArgument('pages', Argument::OPTIONAL, '每频道页数', '1')
            ->setDescription('本地采集 Telegram 公开频道网页预览');
    }

    protected function execute(Input $input, Output $output)
    {
        $list = (string) $input->getArgument('channels');
        if ($list === '') {
            $list = implode(',', (array) cfg('crawler.channels', []));
        }
        $pages = max(1, (int) $input->getArgument('pages'));
        $channels = array_values(array_filter(array_map('trim', explode(',', $list))));
        if (!$channels) {
            $output->writeln('<error>用法：php think crawl <频道,逗号分隔> [页数]</error>');
            return 1;
        }
        $total = 0;
        foreach ($channels as $ch) {
            if (!preg_match('/^[A-Za-z0-9_]{3,40}$/', $ch)) {
                $output->writeln("跳过非法频道名：{$ch}");
                continue;
            }
            $stat = crawler_ingest($ch, $pages);
            $total += $stat['insert'];
            $output->writeln(sprintf(
                '%-18s 页 %d｜消息 %d｜链接 %d｜新增 %d｜重复 %d｜拦截 %d',
                $ch, $stat['pages'], $stat['messages'], $stat['links'], $stat['insert'], $stat['dup'], $stat['blocked']
            ));
        }
        $output->writeln("合计新增 {$total} 条");
        return 0;
    }
}
