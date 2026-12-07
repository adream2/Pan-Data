<?php
declare(strict_types=1);

namespace app\command;

use think\console\Command;
use think\console\Input;
use think\console\input\Argument;
use think\console\Output;

class ResetPassword extends Command
{
    protected function configure()
    {
        $this->setName('reset:password')
            ->addArgument('username', Argument::REQUIRED, '用户名')
            ->addArgument('password', Argument::REQUIRED, '新密码')
            ->setDescription('重置（或创建）管理员密码，幂等');
    }

    protected function execute(Input $input, Output $output)
    {
        $username = (string) $input->getArgument('username');
        $password = (string) $input->getArgument('password');
        if ($username === '' || $password === '') {
            $output->writeln('<error>用法：php think reset:password <用户名> <新密码></error>');
            return 1;
        }
        $stmt = sdb()->prepare('SELECT id FROM admins WHERE username = ?');
        $stmt->execute([$username]);
        $hash = password_hash($password, PASSWORD_ARGON2ID);
        if ($row = $stmt->fetch()) {
            sdb()->prepare('UPDATE admins SET pass_hash = ? WHERE id = ?')->execute([$hash, $row['id']]);
            $output->writeln("已重置密码：{$username}");
        } else {
            admin_create($username, $password);
            $output->writeln("账号不存在，已新建：{$username}");
        }
        return 0;
    }
}
