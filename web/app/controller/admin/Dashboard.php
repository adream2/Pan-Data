<?php
declare(strict_types=1);

namespace app\controller\admin;

use app\service\SqlTrait;
use app\service\StatsService;
use think\Response;

class Dashboard extends AdminBase
{
    use SqlTrait;

    protected string $navKey = 'dash';

    public function index(): Response
    {
        $stats = new StatsService();
        $cards = [
            '资源总数' => (int) $this->one('SELECT COUNT(*) c FROM resources')['c'],
            '夸克资源' => (int) $this->one('SELECT COUNT(*) c FROM resources WHERE provider = "quark"')['c'],
            '网盘账号' => (int) $this->one('SELECT COUNT(*) c FROM pan_accounts')['c'],
            '今日转存' => (int) $this->one('SELECT COUNT(*) c FROM transfers WHERE date(created_at) = date("now")')['c'],
        ];
        return $this->render('admin/dashboard', '控制台', [
            'cards' => $cards,
            'trend' => $stats->dailyTrend(7, 'search'),
            'detailTrend' => $stats->dailyTrend(7, 'detail'),
            'funnel' => $stats->funnel(7),
            'topKeywords' => $stats->topKeywords(7, 8),
            'pendingSubmit' => (new \app\service\SubmitService())->pendingCount(),
            'pendingFeedback' => (new \app\service\FeedbackService())->openCount(),
        ]);
    }
}
