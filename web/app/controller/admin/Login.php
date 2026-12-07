<?php
declare(strict_types=1);

namespace app\controller\admin;

use think\facade\View;
use think\Response;

class Login extends AdminBase
{
    public function index(): Response
    {
        if (current_admin() !== null) {
            return $this->go('/admin');
        }
        return \think\Response::create(render_view('admin/login', ['flash' => flash()]), 'html');
    }

    public function doLogin(): Response
    {
        $this->ensureSession();
        if (!rate_limit('login', (int) cfg('security.login_max_try', 8), 900)) {
            flash('尝试次数过多，15 分钟后再试', 'err');
            return $this->go('/admin/login');
        }
        $username = trim((string) input('post.username', ''));
        $password = (string) input('post.password', '');
        if (admin_login($username, $password)) {
            return $this->go('/admin');
        }
        flash('用户名或密码错误', 'err');
        return $this->go('/admin/login');
    }

    public function logout(): Response
    {
        admin_logout();
        return $this->go('/admin/login');
    }
}
