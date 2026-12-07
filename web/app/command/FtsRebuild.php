<?php
declare(strict_types=1);

namespace app\command;

use app\service\ImportService;
use think\console\Command;
use think\console\Input;
use think\console\Output;

class FtsRebuild extends Command
{
    protected function configure(): void
    {
        $this->setName('fts:rebuild')->setDescription('重建 FTS5 全文索引');
    }

    protected function execute(Input $input, Output $output): int
    {
        $n = (new ImportService())->ftsRebuild();
        $output->writeln("fts indexed: {$n}");
        return 0;
    }
}
