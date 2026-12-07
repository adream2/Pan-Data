<?php
declare(strict_types=1);

namespace app\controller\admin;

use app\service\SqlTrait;
use think\Response;

class Log extends AdminBase
{
    use SqlTrait;

    protected string $navKey = 'log';

    public function index(): Response
    {
        $kind = (string) request()->get('kind', '');
        $page = max(1, (int) request()->get('page', 1));
        $per = 30;
        $where = $kind !== '' ? 'WHERE kind = ?' : '';
        $bind = $kind !== '' ? [$kind] : [];
        $total = (int) $this->one("SELECT COUNT(*) c FROM logs $where", $bind)['c'];
        $rows = $this->rows(
            "SELECT * FROM logs $where ORDER BY id DESC LIMIT $per OFFSET " . (($page - 1) * $per),
            $bind
        );
        $kinds = $this->rows('SELECT kind, COUNT(*) c FROM logs GROUP BY kind ORDER BY c DESC LIMIT 20');
        return $this->render('admin/log', '日志与管理', [
            'rows' => $rows, 'kind' => $kind, 'kinds' => $kinds,
            'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $per)),
            'admins' => $this->rows('SELECT id, username, last_login_at, created_at FROM admins ORDER BY id'),
        ]);
    }

    public function changePassword(): Response
    {
        $old = (string) request()->post('old_password', '');
        $new = (string) request()->post('new_password', '');
        if (mb_strlen($new) < 8) return $this->fail('新密码至少 8 位');
        $row = $this->one('SELECT password_hash FROM admins WHERE id = ?', [$this->adminId()]);
        if (!$row || !password_verify($old, (string) $row['password_hash'])) return $this->fail('原密码错误');
        $this->exec('UPDATE admins SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $this->adminId()]);
        $this->audit('admin', '修改密码');
        return $this->ok();
    }

    public function resetPassword(): Response
    {
        $id = (int) request()->post('id', 0);
        $new = (string) request()->post('new_password', '');
        if ($id <= 0 || mb_strlen($new) < 8) return $this->fail('参数无效或密码不足 8 位');
        $this->exec('UPDATE admins SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $id]);
        $this->audit('admin', "重置管理员 #{$id} 密码");
        return $this->ok();
    }

    public function addAdmin(): Response
    {
        $username = strtolower(trim((string) request()->post('username', '')));
        $password = (string) request()->post('password', '');
        if (!preg_match('/^[a-z0-9_]{3,30}$/', $username)) return $this->fail('账号格式不合法');
        if (mb_strlen($password) < 8) return $this->fail('密码至少 8 位');
        try {
            $this->exec('INSERT INTO admins(username,password_hash,created_at) VALUES(?,?,?)',
                [$username, password_hash($password, PASSWORD_DEFAULT), now_utc()]);
        } catch (\Throwable $e) {
            return $this->fail('账号已存在');
        }
        $this->audit('admin', "新增管理员 {$username}");
        return $this->ok();
    }

    public function deleteAdmin(): Response
    {
        $id = (int) request()->post('id', 0);
        if ($id === $this->adminId()) return $this->fail('不能删除当前账号');
        $this->exec('DELETE FROM admins WHERE id = ?', [$id]);
        $this->audit('admin', "删除管理员 #{$id}");
        return $this->ok();
    }
}
