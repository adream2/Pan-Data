<?php
declare(strict_types=1);

namespace app\controller\admin;

use app\service\StatsService;
use app\service\SqlTrait;
use think\Response;

class Analytics extends AdminBase
{
    use SqlTrait;

    protected string $navKey = 'analytics';

    public function index(): Response
    {
        $tab = (string) request()->get('tab', 'traffic');
        $days = max(1, min(90, (int) request()->get('days', 7)));
        $svc = new StatsService();
        $data = [
            'tab' => $tab, 'days' => $days,
            'tabs' => ['traffic' => '流量总览', 'search' => '搜索分析', 'content' => '内容分析',
                'funnel' => '转化漏斗', 'health' => '系统健康', 'limit' => '频次策略'],
            'keywords' => [],
            'zeroKeywords' => [],
            'details' => [],
            'referrers' => [],
            'accounts' => [],
        ];
        switch ($tab) {
            case 'search':
                $data['keywords'] = $svc->topKeywords($days, 20);
                $data['zeroKeywords'] = $svc->topKeywords($days, 20, true);
                break;
            case 'content':
                $data['details'] = $svc->topDetails($days, 20);
                $data['referrers'] = $svc->referrers($days);
                break;
            case 'health':
                $data['accounts'] = $svc->accountHealth($days);
                $data['submitStats'] = $this->rows(
                    'SELECT status, COUNT(*) c FROM submissions GROUP BY status'
                );
                $data['feedbackStats'] = $this->rows(
                    'SELECT status, COUNT(*) c FROM feedback GROUP BY status'
                );
                break;
            case 'limit':
                $data['limits'] = $this->rows('SELECT grp, key, value FROM settings WHERE grp IN ("limit","stats") ORDER BY grp, sort');
                $data['counters'] = $this->rows(
                    'SELECT scope, action, SUM(cnt) c FROM rate_counters WHERE window >= ? GROUP BY scope, action ORDER BY c DESC LIMIT 30',
                    [gmdate('Y-m-d', time() - 7 * 86400)]
                );
                break;
        }
        $data['trendSearch'] = $svc->dailyTrend($days, 'search');
        $data['trendDetail'] = $svc->dailyTrend($days, 'detail');
        $data['trendClick'] = $svc->dailyTrend($days, 'share_click');
        $data['funnel'] = $svc->funnel($days);
        return $this->render('admin/analytics', '运营统计', $data);
    }

    public function export(): Response
    {
        $type = (string) request()->get('type', 'keyword');
        $days = max(1, min(90, (int) request()->get('days', 7)));
        $svc = new StatsService();
        $rows = match ($type) {
            'detail' => $svc->topDetails($days, 500),
            'funnel' => [['metric' => 'funnel', 'json' => json_encode($svc->funnel($days), JSON_UNESCAPED_UNICODE)]],
            default => $svc->topKeywords($days, 500),
        };
        $lines = [];
        if ($rows !== []) {
            $lines[] = implode(',', array_keys($rows[0]));
            foreach ($rows as $r) {
                $cells = array_map(static function ($v) {
                    return '"' . str_replace('"', '""', (string) $v) . '"';
                }, array_values($r));
                $lines[] = implode(',', $cells);
            }
        }
        $csv = "\xEF\xBB\xBF" . implode("\r\n", $lines) . "\r\n";
        return Response::create($csv, 'html', 200)->header([
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="stats-' . $type . '-' . gmdate('Ymd') . '.csv"',
        ]);
    }
}
