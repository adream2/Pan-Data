<?php
declare(strict_types=1);

namespace app\command;

use PDO;
use think\console\Command;
use think\console\Input;
use think\console\Output;

class Diagnose extends Command
{
    protected function configure(): void
    {
        $this->setName('diagnose')->setDescription('部署诊断：扩展 / 权限 / FTS5 / 数据源');
    }

    protected function execute(Input $input, Output $output): int
    {
        $bad = 0;
        $check = static function (string $label, bool $ok, string $detail = '') use ($output, &$bad) {
            if (!$ok) $bad++;
            $output->writeln(($ok ? '<info>[OK]</info> ' : '<error>[NG]</error> ') . $label . ($detail !== '' ? ' — ' . $detail : ''));
        };

        $check('PHP >= 8.1', PHP_VERSION_ID >= 80100, PHP_VERSION);
        foreach (['pdo_sqlite', 'mbstring', 'curl', 'openssl'] as $ext) {
            $check('扩展 ' . $ext, extension_loaded($ext));
        }
        $db = storage_path('app.sqlite');
        $check('数据库文件', is_file($db), $db);
        $check('storage 可写', is_writable(storage_path()));
        $check('install.lock', is_file(storage_path('install.lock')));

        try {
            $pdo = new PDO('sqlite:' . $db);
            $fts = (int) $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE name = 'resources_fts'")->fetchColumn();
            $check('FTS5 虚表', $fts > 0);
            $check('资源数', (int) $pdo->query('SELECT COUNT(*) FROM resources')->fetchColumn() > 0,
                (string) $pdo->query('SELECT COUNT(*) FROM resources')->fetchColumn());
        } catch (\Throwable $e) {
            $check('数据库可查询', false, $e->getMessage());
        }

        $check('Tailwind CSS 产物', is_file(app_root() . '/public/assets/app.css'));

        // Web 根目录必须指向 public/，否则 storage/ 里的数据库与凭证可被直接下载
        $docRoot = (string) ($_SERVER['DOCUMENT_ROOT'] ?? '');
        $publicDir = realpath(app_root() . '/public');
        $actualRoot = $docRoot !== '' ? realpath($docRoot) : false;
        if ($docRoot !== '' && $actualRoot !== false && $publicDir !== false) {
            $check('Web 根目录指向 public', $actualRoot === $publicDir,
                $actualRoot === $publicDir ? '' : '当前 ' . $actualRoot . '，应为 ' . $publicDir);
        }

        // P4 拉新闭环相关
        $mode = \app\service\Pan\DriverFactory::mode();
        $output->writeln("\n<comment>拉新闭环（驱动：{$mode}）</comment>");
        if ($mode === 'http') {
            $check('curl 扩展（HTTP 驱动必需）', extension_loaded('curl'));
            $check('PHP 原生 HTTP 直连', true, '无需 node/CLI；官方接口签名由 PHP 实现');
        } elseif ($mode === 'cli') {
            $cli = getenv('QUARK_CLI_PATH') ?: storage_path('pan/quark-drive.cjs');
            $check('夸克 CLI 脚本', is_file($cli), $cli);
            $node = getenv('NODE_BIN') ?: 'node';
            $code = -1;
            if (function_exists('exec')) @exec(escapeshellarg($node) . ' --version 2>&1', $o, $code);
            $check('Node 可执行文件', $code === 0, $node);
        } else {
            $check('Mock 驱动（验证用）', true, '模拟模式，不产生真实分享（可在后台运维中心切换）');
        }
        $keySet = (getenv('OAUTH_ENC_KEY') ?: '') !== '' || is_file(storage_path('oauth.key'));
        $check('Token 加密密钥', $keySet, 'OAUTH_ENC_KEY 或 storage/oauth.key');
        try {
            $tpdo = new PDO('sqlite:' . $db);
            $cols = array_column($tpdo->query('PRAGMA table_info(transfers)')->fetchAll(PDO::FETCH_ASSOC), 'name');
            $check('转存表 task_id 列', in_array('task_id', $cols, true));
        } catch (\Throwable $e) {
            $check('转存表 task_id 列', false, $e->getMessage());
        }

        $output->writeln($bad === 0 ? "\n全部通过" : "\n有 {$bad} 项未通过");
        return $bad === 0 ? 0 : 1;
    }
}
