<?php
declare(strict_types=1);

namespace app\command;

use app\service\SubmitService;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;

class SubmitModerate extends Command
{
    protected function configure(): void
    {
        $this->setName('submit:moderate')
            ->addOption('approve', null, Option::VALUE_NONE, '批量通过待审投稿')
            ->addOption('reject', null, Option::VALUE_NONE, '批量拒绝待审投稿')
            ->setDescription('投稿批量审核（默认只列出待审）');
    }

    protected function execute(Input $input, Output $output): int
    {
        $svc = new SubmitService();
        if (!$input->getOption('approve') && !$input->getOption('reject')) {
            $rows = \think\facade\Db::name('submissions')->where('status', 'pending')
                ->field('id,title,share_url,type,created_at')->limit(100)->select()->toArray();
            $output->writeln('待审投稿：' . count($rows));
            foreach ($rows as $r) {
                $output->writeln(sprintf('#%d [%s] %s — %s', $r['id'], $r['type'], $r['title'], $r['share_url']));
            }
            return 0;
        }
        $ids = \think\facade\Db::name('submissions')->where('status', 'pending')->limit(200)->column('id');
        $n = 0;
        foreach ($ids as $id) {
            try {
                if ($input->getOption('approve')) $svc->approve((int) $id, 0);
                else $svc->reject((int) $id, 0, '批量拒绝');
                $n++;
            } catch (\Throwable $e) {
            }
        }
        $output->writeln('已处理 ' . $n . ' 条');
        return 0;
    }
}
