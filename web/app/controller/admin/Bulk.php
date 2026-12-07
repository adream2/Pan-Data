<?php
declare(strict_types=1);

namespace app\controller\admin;

use think\facade\View;
use think\Response;

/** 批量录入：粘贴多行「标题 链接」，自动识别平台/提取码、跳过重复（bulk_import_lines 平移） */
class Bulk extends AdminBase
{
    public function index(): Response
    {
        $this->guard();
        return $this->layout('bulk', [], '批量录入');
    }

    public function act(): Response
    {
        $this->guard();
        csrf_check();
        [$ok, $skip, $bad] = bulk_import_lines((string) input('post.lines', ''));
        repo_log('bulk_import', true, "批量录入 成功{$ok} 跳过{$skip} 失败{$bad}");
        flash("批量录入：成功 {$ok}，重复跳过 {$skip}，格式错误 {$bad}");
        return $this->go('/admin/bulk');
    }
}
