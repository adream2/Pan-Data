<?php
declare(strict_types=1);

namespace app\command;

use think\console\Command;
use think\console\Input;
use think\console\input\Argument;
use think\console\Output;

class Init extends Command
{
    protected function configure()
    {
        $this->setName('init')
            ->addArgument('username', Argument::OPTIONAL, '管理员用户名', 'admin')
            ->addArgument('password', Argument::OPTIONAL, '管理员密码（缺省随机生成）')
            ->setDescription('建表 + 统计 v3 迁移 + 默认设置 + 创建管理员');
    }

    protected function execute(Input $input, Output $output)
    {
        $tables = schema_migrate();
        $output->writeln('建表完成：' . implode(', ', $tables));
        stats3_migrate();
        $output->writeln('统计 v3 迁移完成（page_views/visitor/referrers/search_logs 扩列）');

        $defaults = [
            'site_name'   => (string) cfg('site_name'),
            'site_desc'   => (string) cfg('site_slogan'),
            'notice'      => '',
            'submit_open' => '1',
        ];
        foreach ($defaults as $k => $v) {
            if (setting($k) === null) {
                set_setting($k, $v);
            }
        }
        $output->writeln('默认设置写入完成');

        $username = (string) $input->getArgument('username');
        $password = (string) ($input->getArgument('password') ?: bin2hex(random_bytes(6)));
        if (admin_count() === 0) {
            admin_create($username, $password);
            $output->writeln("已创建管理员：{$username} / {$password}");
            $output->writeln('请登录后台后立刻修改密码。');
        } else {
            $output->writeln('管理员已存在，跳过创建（重置：php think reset:password <用户名> <新密码>）');
        }
        $output->writeln('数据库：' . cfg('db_path'));
        return 0;
    }
}
