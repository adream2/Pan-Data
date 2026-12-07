<?php
declare(strict_types=1);

namespace app\controller\admin;

use app\service\AdminAuthService;
use think\facade\Db;
use think\Response;

class Login
{
    public function index(): Response
    {
        if (AdminAuthService::currentId() !== null) {
            return redirect('/admin');
        }
        $html = render_view('admin/login', [
            'csrf' => AdminAuthService::csrfToken(),
            'error' => '',
        ]);
        return Response::create($html, 'html');
    }

    public function doLogin(): Response
    {
        $username = trim((string) (request()->post('username', '')));
        $password = (string) (request()->post('password', ''));
        $csrf = (string) (request()->post('csrf_token', ''));

        if (!AdminAuthService::checkCsrf($csrf)) {
            return $this->page('请求已过期，请刷新页面重试');
        }
        $ipHash = ip_hash(client_ip());
        if (AdminAuthService::loginLocked($ipHash)) {
            return $this->page('登录失败次数过多，请一小时后再试');
        }
        if ($username === '' || $password === '') {
            return $this->page('请输入账号和密码');
        }

        $row = Db::name('admins')->where('username', $username)->find();
        if (!$row || !password_verify($password, (string) $row['password_hash'])) {
            AdminAuthService::loginFail($ipHash);
            AdminAuthService::log(0, 'admin_login', "登录失败：{$username}", false);
            return $this->page('账号或密码错误');
        }

        AdminAuthService::setCookie((int) $row['id']);
        Db::name('admins')->where('id', $row['id'])->update(['last_login_at' => now_utc()]);
        AdminAuthService::log((int) $row['id'], 'admin_login', '登录成功');
        return redirect('/admin');
    }

    public function logout(): Response
    {
        AdminAuthService::log(AdminAuthService::currentId() ?? 0, 'admin_logout', '退出登录');
        AdminAuthService::clearCookie();
        return redirect('/admin/login');
    }

    private function page(string $error): Response
    {
        return Response::create(render_view('admin/login', [
            'csrf' => AdminAuthService::csrfToken(),
            'error' => $error,
        ]), 'html');
    }
}
