<?php
declare(strict_types=1);

namespace app\controller\admin;

use think\facade\View;
use think\Response;

/** 网盘账号：夸克等多平台 Cookie 的增删启停（平移 admin_extra_actions） */
class Accounts extends AdminBase
{
    public function index(): Response
    {
        $this->guard();
        $rows = sdb()->query('SELECT * FROM pan_accounts ORDER BY id DESC')->fetchAll();
        foreach ($rows as &$a) {
            $a['masked'] = promo_mask_cookie((string) $a['cookie']);
            $a['providerName'] = ui_provider_name((string) $a['provider']);
        }
        unset($a);
        return $this->layout('accounts', [
            'rows' => $rows,
            'providers' => \UI_PROVIDERS ?? [],
        ], '网盘账号');
    }

    public function act(): Response
    {
        $this->guard();
        csrf_check();
        $action = (string) input('post.action', '');
        if ($action === 'account_save') {
            $provider = (string) input('post.provider', 'quark');
            $label = trim((string) input('post.label', ''));
            $cookie = trim((string) input('post.cookie', ''));
            $id = (int) input('post.id', 0);
            if ($cookie === '') {
                flash('Cookie 不能为空', 'err');
            } elseif ($id > 0) {
                sdb()->prepare('UPDATE pan_accounts SET provider = ?, label = ?, cookie = ? WHERE id = ?')
                    ->execute([$provider, $label, $cookie, $id]);
                flash('账号已更新');
            } else {
                sdb()->prepare('INSERT INTO pan_accounts(provider, label, cookie, created_at) VALUES(?,?,?,?)')
                    ->execute([$provider, $label, $cookie, now_iso()]);
                flash('账号已添加');
            }
        } elseif ($action === 'account_toggle') {
            sdb()->prepare('UPDATE pan_accounts SET enabled = 1 - enabled WHERE id = ?')
                ->execute([(int) input('post.id', 0)]);
            flash('状态已切换');
        } elseif ($action === 'account_delete') {
            sdb()->prepare('DELETE FROM pan_accounts WHERE id = ?')->execute([(int) input('post.id', 0)]);
            flash('账号已删除');
        }
        return $this->go('/admin/accounts');
    }
}
