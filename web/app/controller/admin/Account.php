<?php
declare(strict_types=1);

namespace app\controller\admin;

use app\service\AccountService;
use app\service\Pan\DriverFactory;
use app\service\Pan\PanException;
use app\service\SqlTrait;
use think\Response;

/** 网盘账号池：CRUD + OAuth 授权 */
class Account extends AdminBase
{
    use SqlTrait;

    protected string $navKey = 'account';

    public function index(): Response
    {
        $rows = $this->rows('SELECT id, platform, label, weight, daily_limit, used_today, status, last_success_at, last_error, cooldown_until, oauth_token_enc FROM pan_accounts ORDER BY weight DESC, id');
        $svc = new AccountService();
        foreach ($rows as &$r) {
            $r['token_status'] = $svc->tokenStatus($r);
        }
        unset($r);
        return $this->render('admin/account', '网盘账号', [
            'rows' => $rows,
            'driverMode' => DriverFactory::mode(),
        ]);
    }

    /** 获取 OAuth 授权链接：管理员在浏览器打开完成授权，复制授权码回填 */
    public function authorize(): Response
    {
        $id = (int) request()->post('id', 0);
        if ($id <= 0) return $this->fail('参数无效');
        try {
            $url = DriverFactory::make()->authorizeUrl((string) $id);
            $this->audit('account', "获取授权链接 #{$id}");
            return $this->ok(['url' => $url]);
        } catch (PanException $e) {
            return $this->fail($e->getMessage());
        } catch (\Throwable $e) {
            return $this->fail('获取授权链接失败：' . $e->getMessage());
        }
    }

    /** 授权码换 token 并加密入库 */
    public function callback(): Response
    {
        $id = (int) request()->post('id', 0);
        $code = trim((string) request()->post('code', ''));
        if ($id <= 0 || $code === '') return $this->fail('参数无效');
        $acc = (new AccountService())->get($id);
        if ($acc === null) return $this->fail('账号不存在');
        try {
            $token = DriverFactory::make()->exchangeCode((string) $id, $code);
            (new AccountService())->saveToken($id, $token);
            $this->audit('account', "账号 #{$id} 完成 OAuth 授权");
            return $this->ok(['msg' => '授权成功']);
        } catch (PanException $e) {
            return $this->fail('授权失败：' . $e->getMessage());
        } catch (\Throwable $e) {
            return $this->fail('授权失败：' . $e->getMessage());
        }
    }

    /**
     * 可视化授权向导轮询：浏览器完成授权后自动换取并保存 token。
     * pending=true 表示用户尚未在授权页完成操作，前端继续轮询。
     */
    public function poll(): Response
    {
        $id = (int) request()->post('id', 0);
        if ($id <= 0) return $this->fail('参数无效');
        if ((new AccountService())->get($id) === null) return $this->fail('账号不存在');
        try {
            $token = DriverFactory::make()->pollAuth((string) $id);
            if ($token === null) return $this->ok(['pending' => true]);
            (new AccountService())->saveToken($id, $token);
            $this->audit('account', "账号 #{$id} 浏览器授权完成（自动检测）");
            return $this->ok(['pending' => false, 'msg' => '授权成功']);
        } catch (PanException $e) {
            return $this->fail($e->getMessage());
        } catch (\Throwable $e) {
            return $this->fail('授权检测失败：' . mb_substr($e->getMessage(), 0, 160));
        }
    }

    public function add(): Response
    {
        $label = mb_substr(trim((string) request()->post('label', '')), 0, 60);
        $platform = (string) request()->post('platform', 'quark');
        if ($label === '') return $this->fail('请填写账号备注');
        if (!in_array($platform, ['quark'], true)) return $this->fail('暂只支持夸克网盘');
        try {
            $this->exec(
                'INSERT INTO pan_accounts(platform,label,oauth_token_enc,weight,daily_limit,used_today,status,created_at,updated_at)
                 VALUES(?,?,"",?,?,0,"active",?,?)',
                [$platform, $label, max(1, min(100, (int) request()->post('weight', 10))),
                    max(1, min(10000, (int) request()->post('daily_limit', 200))), now_utc(), now_utc()]
            );
        } catch (\Throwable $e) {
            return $this->fail('添加失败');
        }
        $this->audit('account', "新增账号 {$label}");
        return $this->ok();
    }

    public function edit(): Response
    {
        $id = (int) request()->post('id', 0);
        if ($id <= 0) return $this->fail('参数无效');
        $this->exec(
            'UPDATE pan_accounts SET label=?, weight=?, daily_limit=?, status=?, updated_at=? WHERE id=?',
            [mb_substr(trim((string) request()->post('label', '')), 0, 60),
                max(1, min(100, (int) request()->post('weight', 10))),
                max(1, min(10000, (int) request()->post('daily_limit', 200))),
                (string) request()->post('status', 'active') === 'active' ? 'active' : 'disabled',
                now_utc(), $id]
        );
        $this->audit('account', "编辑账号 #{$id}");
        return $this->ok();
    }

    public function toggle(): Response
    {
        $id = (int) request()->post('id', 0);
        $this->exec(
            'UPDATE pan_accounts SET status = CASE status WHEN "active" THEN "disabled" ELSE "active" END, updated_at=? WHERE id=?',
            [now_utc(), $id]
        );
        $this->audit('account', "切换账号状态 #{$id}");
        return $this->ok();
    }

    public function delete(): Response
    {
        $id = (int) request()->post('id', 0);
        $this->exec('DELETE FROM pan_accounts WHERE id = ?', [$id]);
        $this->audit('account', "删除账号 #{$id}");
        return $this->ok();
    }
}
