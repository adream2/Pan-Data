<?php
declare(strict_types=1);

namespace app\controller\admin;

use think\facade\View;
use think\Response;

/** 拉新任务：总开关状态 / 配额 / 列表 / 执行 / 批量 / 取消 / 重排 */
class Promo extends AdminBase
{
    public function index(): Response
    {
        $this->guard();
        $open = cfg_get('promo_open') === '1';
        $accs = promo_accounts(true);
        $qkAccs = array_values(array_filter($accs, fn($a) => $a['provider'] === 'quark'));
        return $this->layout('promo', [
            'open' => $open,
            'counts' => promo_task_counts(),
            'quotaLeft' => promo_quota_left(),
            'quotaLimit' => cfg_get_int('promo_daily_limit'),
            'minInterval' => cfg_get_int('promo_min_interval'),
            'accCount' => count($accs),
            'noQuark' => $qkAccs === [],
            'tasks' => promo_task_list('', 100),
        ], '拉新任务');
    }

    public function act(): Response
    {
        $this->guard();
        csrf_check();
        $action = (string) input('post.action', '');
        switch ($action) {
            case 'promo_retry':
                promo_task_retry((int) input('post.id', 0));
                flash('已重置为待执行');
                break;
            case 'promo_cancel':
                promo_task_cancel((int) input('post.id', 0));
                flash('任务已取消');
                break;
            case 'promo_run':
                $msg = promo_run_one((int) input('post.id', 0));
                flash($msg, str_starts_with($msg, '转存成功') ? 'ok' : 'err');
                break;
            case 'promo_run_all':
                [$ok, $fail, $note] = promo_run_pending();
                flash("批量执行：成功 {$ok}，失败 {$fail}（{$note}）", $fail > 0 ? 'err' : 'ok');
                break;
        }
        return $this->go('/admin/promo');
    }
}
