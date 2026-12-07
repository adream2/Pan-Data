<?php
declare(strict_types=1);

namespace app\controller\admin;

use app\service\SettingService;
use think\Response;

/** 所有设置页共用一个控制器，路由 append group 参数区分。 */
class Setting extends AdminBase
{
    public function index(string $group = 'site'): Response
    {
        $meta = SettingService::group($group);
        if ($meta === null) {
            return Response::create(render_view('admin/404', ['msg' => '设置组不存在'], 'admin/layout'), 'html', 404);
        }
        $this->navKey = $group === 'promo' ? 'promo_set' : ($group === 'stats' ? 'stats_set' : $group);
        return $this->render('admin/setting', $meta['label'], [
            'group' => $group,
            'meta' => $meta,
            'values' => SettingService::values($group),
        ]);
    }

    public function save(string $group = 'site'): Response
    {
        $meta = SettingService::group($group);
        if ($meta === null) return $this->fail('设置组不存在', 404);
        $input = request()->post();
        unset($input['csrf_token']);
        $n = SettingService::save($group, $input, $this->adminId());

        // 审计：注入组只记槽位名，不记代码正文
        if ($group === 'inject') {
            $slots = [];
            foreach (['head', 'footer'] as $s) {
                if (array_key_exists($s . '_enable', $input)) $slots[] = $s . ' 开关';
                if (array_key_exists($s . '_code', $input)) $slots[] = $s . ' 代码';
            }
            $this->audit('inject', '更新代码注入：' . implode('、', $slots));
        } elseif ($group === 'limit' && (string) ($input['enabled'] ?? '1') !== '1') {
            $this->audit('limit', '关闭频次控制（调试）', false);
        } else {
            $this->audit('setting', "更新设置：{$group}（{$n} 项）");
        }
        return $this->ok(['updated' => $n]);
    }
}
