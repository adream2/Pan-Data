<?php
declare(strict_types=1);

namespace app\service;

/**
 * 安装向导的环境自检。
 *
 * 目标与既有 web 方案一致：上传解压 → 打开浏览器 → 点几下 → 站点可用，
 * 全程不需要 SSH。error 级不满足就不该继续；warn 级只提示。
 */
class InstallerService
{
    /**
     * @return array<int,array{name:string,ok:bool,value:string,need:string,level:string,note:string}>
     */
    public function envChecks(): array
    {
        $checks = [];

        $checks[] = [
            'name' => 'PHP 版本', 'ok' => PHP_VERSION_ID >= 80100,
            'value' => PHP_VERSION, 'need' => '≥ 8.1', 'level' => 'error',
            'note' => PHP_VERSION_ID >= 80100 ? '' : '升级到 PHP 8.1 以上',
        ];

        $exts = [
            'pdo_sqlite' => '数据库（SQLite）',
            'curl'       => '从 GitHub 拉数据',
            'mbstring'   => '中文标题处理',
            'json'       => 'JSON 解析',
        ];
        foreach ($exts as $ext => $label) {
            $has = extension_loaded($ext);
            $checks[] = [
                'name' => $label . ' · ' . $ext, 'ok' => $has,
                'value' => $has ? '已安装' : '缺失', 'need' => '必须', 'level' => 'error',
                'note' => $has ? '' : '安装 php-' . str_replace('_', '-', $ext) . ' 扩展后重启 PHP-FPM',
            ];
        }

        // storage 必须可写：SQLite、限流、同步状态、密钥都放这里
        $dir = storage_path();
        @mkdir($dir, 0775, true);
        $probe = $dir . '/.install_probe';
        $writable = @file_put_contents($probe, 'ok') !== false;
        @unlink($probe);
        $checks[] = [
            'name' => 'storage 目录可写', 'ok' => $writable,
            'value' => $writable ? '可写' : '不可写', 'need' => '必须', 'level' => 'error',
            'note' => $writable ? '' : '把站点目录属主设为 www-data 并给 storage 775 权限',
        ];

        // FTS5 只影响搜索速度，没有也能跑（搜索降级 LIKE），所以是 warn
        $fts = false;
        try {
            $p = new \PDO('sqlite::memory:');
            $p->exec('CREATE VIRTUAL TABLE t USING fts5(x)');
            $fts = true;
        } catch (\Throwable $e) {
            $fts = false;
        }
        $checks[] = [
            'name' => 'SQLite FTS5 全文索引', 'ok' => $fts,
            'value' => $fts ? '支持' : '不支持', 'need' => '推荐', 'level' => 'warn',
            'note' => $fts ? '' : '没有也能用，搜索会降级成 LIKE 模糊匹配（大库下变慢）',
        ];

        // Web 根目录必须是 public/。指到包根的话 storage/app.sqlite（管理员密码 hash、
        // 网盘 token）可被直接下载，这是最危险的一种部署错误。
        $docRoot = (string) ($_SERVER['DOCUMENT_ROOT'] ?? '');
        $publicDir = realpath(app_root() . '/public');
        $actualRoot = $docRoot !== '' ? realpath($docRoot) : false;
        if ($docRoot === '' || $actualRoot === false || $publicDir === false) {
            $checks[] = [
                'name' => 'Web 根目录', 'ok' => true, 'value' => '无法判断',
                'need' => '应为 public/', 'level' => 'warn',
                'note' => '当前环境取不到 DOCUMENT_ROOT，命令行安装可忽略',
            ];
        } else {
            $rootOk = $actualRoot === $publicDir;
            $checks[] = [
                'name' => 'Web 根目录指向 public', 'ok' => $rootOk,
                'value' => $rootOk ? '正确' : $actualRoot, 'need' => '必须', 'level' => 'error',
                'note' => $rootOk ? '' : '把站点根目录改成 ' . $publicDir . '，否则 storage/ 可被直接下载',
            ];
        }

        $css = app_root() . '/public/assets/app.css';
        $checks[] = [
            'name' => '前端样式文件', 'ok' => is_file($css),
            'value' => is_file($css) ? '存在' : '缺失', 'need' => '必须', 'level' => 'error',
            'note' => is_file($css) ? '' : '包不完整，重新解压',
        ];

        if (is_file(storage_path('install.lock'))) {
            $checks[] = [
                'name' => '重复安装保护', 'ok' => false, 'value' => '站点已安装',
                'need' => '—', 'level' => 'warn',
                'note' => '要重装请先删除 storage/install.lock 与 storage/app.sqlite',
            ];
        }

        return $checks;
    }

    public function envOk(array $checks): bool
    {
        foreach ($checks as $c) {
            if ($c['level'] === 'error' && !$c['ok']) return false;
        }
        return true;
    }
}
