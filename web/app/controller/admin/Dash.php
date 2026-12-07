<?php
declare(strict_types=1);

namespace app\controller\admin;

use think\facade\View;
use think\Response;

/** 概览：库存 KPI + 口径统计（今日入库/搜索/点击/举报，站点时区分日）+ v3 流量快览 */
class Dash extends AdminBase
{
    public function index(): Response
    {
        $this->guard();
        $s = repo_stats();

        $today = site_day();
        [$tStart, $tEnd] = site_day_utc_bounds($today);
        $stmt = sdb()->prepare('SELECT COUNT(*) FROM resources WHERE created_at >= ? AND created_at < ?');
        $stmt->execute([$tStart, $tEnd]);
        $todayNew = (int) $stmt->fetchColumn();

        $sumOn = function (string $table, string $day): int {
            $st = sdb()->prepare("SELECT COALESCE(SUM(count),0) FROM {$table} WHERE day = ?");
            $st->execute([$day]);
            return (int) $st->fetchColumn();
        };
        $openReports = (int) sdb()->query("SELECT COUNT(*) FROM reports WHERE status = 'open'")->fetchColumn();
        [$wStart] = site_day_utc_bounds(site_day(time() - 6 * 86400));
        $st = sdb()->prepare('SELECT COUNT(*) FROM resources WHERE created_at >= ? AND created_at < ?');
        $st->execute([$wStart, $tEnd]);
        $weekNew = (int) $st->fetchColumn();

        $pv = sdb()->prepare("SELECT SUM(count) FROM page_views WHERE day = ? AND class = 'human'");
        $pv->execute([$today]);
        $todayPv = (int) $pv->fetchColumn();

        return $this->layout('dash', [
            'stats' => $s,
            'todayNew' => $todayNew,
            'weekNew' => $weekNew,
            'todaySearch' => $sumOn('search_logs', $today),
            'todayClick' => $sumOn('clicks', $today),
            'todayPv' => $todayPv,
            'openReports' => $openReports,
            'byType' => $s['by_type'] ?? [],
            'byProvider' => $s['by_provider'] ?? [],
        ], '概览');
    }
}
