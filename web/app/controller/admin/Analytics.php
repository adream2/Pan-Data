<?php
declare(strict_types=1);

namespace app\controller\admin;

use think\facade\View;
use think\Response;

/** 数据分析（方案 §8）：五页签报表，聚合表直读 + 60s 缓存 */
class Analytics extends AdminBase
{
    private const TABS = ['traffic' => '流量总览', 'search' => '搜索分析', 'content' => '内容分析', 'funnel' => '转化漏斗', 'health' => '系统健康'];

    public function index(): Response
    {
        $this->guard();
        $tab = (string) input('get.tab', 'traffic');
        if (!isset(self::TABS[$tab])) {
            $tab = 'traffic';
        }
        $days = (int) input('get.days', 30);
        if (!in_array($days, [7, 30, 90], true)) {
            $days = 30;
        }
        $from = stats3_from_day($days);

        $data = ['tab' => $tab, 'tabs' => self::TABS, 'days' => $days];
        switch ($tab) {
            case 'traffic':
                $data['series'] = stats3_series($days);
                $data['uaShare'] = stats3_ua_share($days);
                $data['referrers'] = stats3_referrers($days, 12);
                break;
            case 'search':
                $data['hot'] = stats3_hot_search($days, 20);
                $data['zero'] = stats3_zero_hits($days, 20);
                $data['synRate'] = stats3_synonym_rate($days);
                // 搜索→点击转化：近 N 天搜索次数 vs clicks
                $st = sdb()->prepare("SELECT SUM(count) FROM search_logs WHERE day >= ? AND q != ''");
                $st->execute([$from]);
                $searches = (int) $st->fetchColumn();
                $st = sdb()->prepare('SELECT COALESCE(SUM(count),0) FROM clicks WHERE day >= ?');
                $st->execute([$from]);
                $clicks = (int) $st->fetchColumn();
                $data['searches'] = $searches;
                $data['clicks'] = $clicks;
                $data['ctr'] = $searches > 0 ? round($clicks / $searches * 100, 1) : 0.0;
                break;
            case 'content':
                $data['byType'] = sdb()->query('SELECT type, COUNT(*) c, SUM(CASE WHEN status = \'invalid\' THEN 1 ELSE 0 END) bad FROM resources WHERE hidden = 0 GROUP BY type ORDER BY c DESC')->fetchAll();
                $data['byProvider'] = sdb()->query("SELECT provider, COUNT(*) c, SUM(CASE WHEN status = 'invalid' THEN 1 ELSE 0 END) bad FROM resources WHERE hidden = 0 GROUP BY provider ORDER BY c DESC")->fetchAll();
                $data['channels'] = sdb()->query('SELECT channel, COUNT(*) c, MAX(posted_at) latest FROM resources WHERE hidden = 0 GROUP BY channel ORDER BY c DESC LIMIT 15')->fetchAll();
                $data['switchCount'] = (int) sdb()->query("SELECT COUNT(*) FROM logs WHERE kind = 'report' AND ok = 1 AND message LIKE '%切换%'")->fetchColumn();
                break;
            case 'funnel':
                $data['funnel'] = [
                    'submitted' => (int) sdb()->query('SELECT COUNT(*) FROM submissions')->fetchColumn(),
                    'approved' => (int) sdb()->query("SELECT COUNT(*) FROM submissions WHERE status = 'approved'")->fetchColumn(),
                    'rejected' => (int) sdb()->query("SELECT COUNT(*) FROM submissions WHERE status = 'rejected'")->fetchColumn(),
                    'reports' => (int) sdb()->query('SELECT COUNT(*) FROM reports')->fetchColumn(),
                    'openReports' => (int) sdb()->query("SELECT COUNT(*) FROM reports WHERE status = 'open'")->fetchColumn(),
                ];
                break;
            case 'health':
                $state = repo_sync_state();
                $data['lastRun'] = (string) ($state['last_run'] ?? '');
                $data['dataVersion'] = (string) ($state['generated_at'] ?? '');
                $data['dropCount'] = stats_drop_count();
                $data['dropLast'] = stats_drop_last();
                $data['backups'] = glob(APP_ROOT . '/storage/backups/app-*.sqlite') ?: [];
                $data['recentErrors'] = sdb()->query('SELECT kind, message, created_at FROM logs WHERE ok = 0 ORDER BY id DESC LIMIT 5')->fetchAll();
                break;
        }
        return $this->layout('analytics', $data, '数据分析');
    }

    /** CSV 导出：搜索分析两个榜 */
    public function export(): Response
    {
        $this->guard();
        $days = (int) input('get.days', 30);
        $rows = [['热搜词', '次数']];
        foreach (stats3_hot_search(max(1, min(90, $days)), 100) as $r) {
            $rows[] = [$r['q'], $r['c']];
        }
        $rows[] = ['', ''];
        $rows[] = ['零结果词', '次数'];
        foreach (stats3_zero_hits(max(1, min(90, $days)), 100) as $r) {
            $rows[] = [$r['q'], $r['z']];
        }
        $csv = "\xEF\xBB\xBF";
        foreach ($rows as $r) {
            $csv .= implode(',', array_map(fn($c) => '"' . str_replace('"', '""', (string) $c) . '"', $r)) . "\n";
        }
        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="search-analytics.csv"',
        ]);
    }
}
