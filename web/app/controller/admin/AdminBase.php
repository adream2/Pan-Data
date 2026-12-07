<?php
declare(strict_types=1);

namespace app\controller\admin;

use app\service\AdminAuthService;
use app\service\SubmitService;
use app\service\FeedbackService;
use think\Response;

/** 后台控制器基类：统一后台 layout + 侧边栏 + 角标。 */
abstract class AdminBase
{
    protected string $navKey = '';

    protected function render(string $tpl, string $title, array $data = []): Response
    {
        $viewData = array_merge($data, [
            'title' => $title,
            'navKey' => $this->navKey,
            'admin' => AdminAuthService::currentUser(),
            'csrf' => AdminAuthService::csrfToken(),
            'pendingSubmit' => $this->safeCount(fn () => (new SubmitService())->pendingCount()),
            'pendingFeedback' => $this->safeCount(fn () => (new FeedbackService())->openCount()),
        ]);
        return Response::create(render_view($tpl, $viewData, 'admin/layout'), 'html');
    }

    protected function ok(array $data = []): Response
    {
        return json(array_merge(['ok' => true], $data));
    }

    protected function fail(string $msg, int $code = 200): Response
    {
        return json(['ok' => false, 'msg' => $msg], $code);
    }

    protected function adminId(): int
    {
        return AdminAuthService::currentId() ?? 0;
    }

    protected function audit(string $kind, string $message, bool $ok = true): void
    {
        AdminAuthService::log($this->adminId(), $kind, $message, $ok);
    }

    private function safeCount(callable $fn): int
    {
        try {
            return (int) $fn();
        } catch (\Throwable $e) {
            return 0;
        }
    }
}
