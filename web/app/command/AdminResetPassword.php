<?php
declare(strict_types=1);

namespace app\command;

use think\console\Command;
use think\console\Input;
use think\console\input\Argument;
use think\console\Output;
use think\facade\Db;

class AdminResetPassword extends Command
{
    protected function configure(): void
    {
        $this->setName('admin:reset-password')
            ->addArgument('username', Argument::REQUIRED, '管理员账号')
            ->addArgument('password', Argument::OPTIONAL, '新密码（省略则随机生成）')
            ->setDescription('重置管理员密码');
    }

    protected function execute(Input $input, Output $output): int
    {
        $username = (string) $input->getArgument('username');
        $row = Db::name('admins')->where('username', $username)->find();
        if (!$row) {
            $output->writeln('<error>账号不存在：' . $username . '</error>');
            return 1;
        }
        $password = (string) ($input->getArgument('password') ?: bin2hex(random_bytes(6)));
        if (mb_strlen($password) < 8) {
            $output->writeln('<error>密码至少 8 位</error>');
            return 1;
        }
        Db::name('admins')->where('id', $row['id'])->update(['password_hash' => password_hash($password, PASSWORD_DEFAULT)]);
        $output->writeln('已重置 ' . $username . ' 的密码：' . $password);
        return 0;
    }
}
