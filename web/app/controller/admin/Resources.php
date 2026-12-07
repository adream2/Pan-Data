<?php
declare(strict_types=1);

namespace app\controller\admin;

use think\facade\View;
use think\Response;

/** 资源管理：搜索 / 下架 / 一键拉新 */
class Resources extends AdminBase
{
    public function index(): Response
    {
        $this->guard();
        $q = trim((string) input('get.q', ''));
        $page = max(1, (int) input('get.page', 1));
        $res = $q !== ''
            ? repo_search(['q' => $q, 'includeHidden' => true], $page, 20)
            : repo_search([], $page, 20);
        $promoOpen = cfg_get('promo_open') === '1' && promo_accounts(true) !== [];
        return $this->layout('resources', [
            'q' => $q, 'res' => $res, 'promoOpen' => $promoOpen,
        ], '资源管理');
    }

    public function act(): Response
    {
        $this->guard();
        csrf_check();
        $action = (string) input('post.action', '');
        if ($action === 'toggle') {
            $id = (string) input('post.id', '');
            $field = (string) input('post.field', '');
            if (in_array($field, ['hidden', 'featured'], true) && $id !== '') {
                sdb()->prepare("UPDATE resources SET {$field} = 1 - {$field}, updated_at = ? WHERE id = ?")
                    ->execute([now_iso(), $id]);
                flash('已更新');
            }
            return $this->go('/admin/resources?q=' . urlencode((string) input('post.q', '')));
        }
        if ($action === 'promo_create') {
            if (cfg_get('promo_open') !== '1') {
                flash('拉新总开关未开启，先去设置里打开', 'err');
            } else {
                $rid = (string) input('post.resource_id', '');
                $row = $rid !== '' ? promo_resource($rid) : null;
                if ($row === null) {
                    flash('资源不存在', 'err');
                } else {
                    $id = promo_task_create($row, (string) ($row['status'] ?? ''));
                    if ($id > 0 && cfg_get_bool('promo_auto_approve')) {
                        flash(promo_run_one($id));
                    } else {
                        flash($id > 0 ? '拉新任务已创建 #' . $id . '，去「拉新任务」执行' : '创建失败');
                    }
                }
            }
            return $this->go('/admin/promo');
        }
        return $this->go('/admin/resources');
    }
}
