<?php
declare(strict_types=1);

namespace app\controller\admin;

use app\service\PromoService;
use app\service\SqlTrait;
use app\service\TransferService;
use think\Response;

/** 拉新任务管理：列表、手动执行、重试、取消 */
class Promo extends AdminBase
{
    use SqlTrait;

    protected string $navKey = 'promo';

    public function index(): Response
    {
        $statusRaw = (string) request()->get('status', '');
        $status = in_array($statusRaw, ['pending', 'processing', 'active', 'failed'], true) ? $statusRaw : '';
        $page = max(1, (int) request()->get('page', 1));
        $per = 20;
        $where = $status !== '' ? 'WHERE t.status = ?' : '';
        $bind = $status !== '' ? [$status] : [];
        $total = (int) $this->one("SELECT COUNT(*) c FROM transfers t $where", $bind)['c'];
        $rows = $this->rows(
            "SELECT t.*, r.title FROM transfers t LEFT JOIN resources r ON r.id = t.resource_id
             $where ORDER BY t.id DESC LIMIT $per OFFSET " . (($page - 1) * $per),
            $bind
        );
        return $this->render('admin/promo', '拉新任务', [
            'rows' => $rows, 'status' => $status,
            'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $per)),
            'open' => (string) setting('promo.promo_open', '0') === '1',
            'auto' => (string) setting('promo.promo_auto_approve', '1') === '1',
            'queue' => (new PromoService())->queueStats(),
        ]);
    }

    /** 自动选品：热度 Top N 或关键词匹配 */
    public function select(): Response
    {
        if ((string) setting('promo.promo_open', '0') !== '1') return $this->fail('请先开启拉新开关');
        $mode = (string) request()->post('mode', 'heat');
        $keyword = mb_substr(trim((string) request()->post('keyword', '')), 0, 60);
        $limit = max(1, min(200, (int) request()->post('limit', 20)));

        if ($mode === 'keyword') {
            $r = $keyword !== '' ? (new PromoService())->enqueueByKeyword($keyword, $limit)
                : ['added' => 0, 'skipped' => 0, 'ids' => []];
        } else {
            $days = max(1, min(90, (int) request()->post('days', 7)));
            $r = (new PromoService())->enqueueByHeat($days, $limit, $keyword);
        }
        $this->audit('promo', "自动选品({$mode})：成功 {$r['added']}，跳过 {$r['skipped']}");
        return $this->ok([
            'msg' => "已加入 {$r['added']} 条，跳过 {$r['skipped']} 条",
            'added' => $r['added'], 'skipped' => $r['skipped'],
        ]);
    }

    /** 手动执行选中任务（自动模式关闭时的人工通道） */
    public function run(): Response
    {
        $ids = $this->postIds();
        if ($ids === []) return $this->fail('未选择任务');
        $svc = new TransferService();
        $ok = 0; $fail = 0; $lastMsg = '';
        foreach (array_slice($ids, 0, 20) as $id) {
            $r = $svc->runManually($id);
            if ($r['ok']) $ok++; else { $fail++; $lastMsg = $r['msg']; }
        }
        $this->audit('promo', "手动执行拉新任务：成功 {$ok}，失败 {$fail}");
        return $this->ok(['ok_cnt' => $ok, 'fail_cnt' => $fail, 'msg' => $fail ? "成功 {$ok}，失败 {$fail}：{$lastMsg}" : "成功 {$ok} 条"]);
    }

    /** 批量执行全部 pending 任务（走 worker 逻辑，含限流与冷却） */
    public function runAll(): Response
    {
        if ((string) setting('promo.promo_open', '0') !== '1') return $this->fail('请先开启拉新开关');
        $stat = (new TransferService())->process(50);
        $this->audit('promo', "批量执行队列：成功 {$stat['success']}，失败 {$stat['failed']}，跳过 {$stat['skipped']}");
        return $this->ok(['msg' => "成功 {$stat['success']}，失败 {$stat['failed']}，跳过 {$stat['skipped']}"]);
    }

    /** 手动兜底：把任务置回 pending 供 worker 消费 */
    public function retry(): Response
    {
        $ids = $this->postIds();
        if ($ids === []) return $this->fail('未选择任务');
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $this->exec("UPDATE transfers SET status='pending', error_msg='', updated_at=? WHERE id IN ($ph)",
            array_merge([now_utc()], $ids));
        $this->audit('promo', '重试拉新任务 ' . count($ids) . ' 条');
        return $this->ok();
    }

    public function cancel(): Response
    {
        $ids = $this->postIds();
        if ($ids === []) return $this->fail('未选择任务');
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $this->exec("UPDATE transfers SET status='failed', error_msg='手动取消', updated_at=? WHERE id IN ($ph)",
            array_merge([now_utc()], $ids));
        $this->audit('promo', '取消拉新任务 ' . count($ids) . ' 条');
        return $this->ok();
    }

    /** 批量删除选中记录：只清本地记录，不动网盘文件与资源上的有效链接 */
    public function batchDelete(): Response
    {
        $ids = $this->postIds();
        if ($ids === []) return $this->fail('未选择记录');
        $n = (new TransferService())->deleteRecords($ids);
        $this->audit('promo', "删除拉新记录 {$n} 条");
        return $this->ok(['count' => $n, 'msg' => "已删除 {$n} 条记录"]);
    }

    /** 清空当前筛选下的全部记录 */
    public function clear(): Response
    {
        $raw = (string) request()->post('status', '');
        $status = $raw === '' ? null : $raw;
        try {
            $n = (new TransferService())->clearRecords($status);
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage());
        }
        $this->audit('promo', '清空拉新记录（筛选：' . ($status ?? '全部') . "）{$n} 条");
        return $this->ok(['count' => $n, 'msg' => "已清空 {$n} 条记录"]);
    }

    private function postIds(): array
    {
        $raw = request()->post('ids', '');
        if (is_array($raw)) $ids = $raw;
        else $ids = array_filter(array_map('intval', explode(',', (string) $raw)));
        return array_values(array_slice(array_unique($ids), 0, 200));
    }
}
