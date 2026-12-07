<?php
declare(strict_types=1);

namespace app\controller\admin;

use think\facade\View;
use think\Response;

/** 设置：7 组 35 项 + 注入/GEO 组（§7），三层回落；改管理员密码 */
class SettingsC extends AdminBase
{
    public function index(): Response
    {
        $this->guard();
        return $this->layout('settings', [
            'spec' => cfg_spec(),
            'groups' => CFG_GROUPS,
            'values' => $this->collectValues(),
        ], '设置');
    }

    private function collectValues(): array
    {
        $out = [];
        foreach (cfg_spec() as $key => $meta) {
            $out[$key] = [
                'val' => cfg_get($key),
                'kind' => $meta['kind'],
                'label' => $meta['label'],
                'desc' => $meta['desc'],
                'group' => $meta['group'],
                'options' => $meta['options'] ?? [],
            ];
        }
        return $out;
    }

    public function act(): Response
    {
        $this->guard();
        csrf_check();
        $action = (string) input('post.action', '');
        if ($action === 'settings') {
            $saved = cfg_save($_POST);
            // 注入槽位变更留审计痕迹（§7.2）：记键名与长度，不存内容
            foreach (array_keys($saved) as $k) {
                if (str_starts_with($k, 'inject_') || str_starts_with($k, 'ad_')) {
                    repo_log('setting_inject', true, $k . ' (' . strlen((string) ($_POST[$k] ?? '')) . ' bytes)');
                }
            }
            flash($saved !== [] ? '已保存 ' . count($saved) . ' 项设置，即时生效' : '没有有效改动');
        } elseif ($action === 'password') {
            $new = (string) input('post.new_password', '');
            if (mb_strlen($new) < 8) {
                flash('新密码至少 8 位', 'err');
            } else {
                $admin = current_admin();
                sdb()->prepare('UPDATE admins SET pass_hash = ? WHERE id = ?')
                    ->execute([password_hash($new, PASSWORD_ARGON2ID), (int) ($admin['id'] ?? 0)]);
                flash('密码已更新');
            }
        }
        return $this->go('/admin/settings');
    }
}
