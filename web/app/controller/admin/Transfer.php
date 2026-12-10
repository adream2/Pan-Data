<?php
declare(strict_types=1);

namespace app\controller\admin;

use app\service\SqlTrait;
use app\service\TransferService;
use think\Response;

class Transfer extends AdminBase
{
    use SqlTrait;

    protected string $navKey = 'transfer';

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
        return $this->render('admin/transfer', '转存记录', [
            'rows' => $rows, 'status' => $status,
            'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $per)),
        ]);
    }

    public function export(): Response
    {
        $rows = $this->rows('SELECT * FROM transfers ORDER BY id DESC LIMIT 5000');
        $lines = ['id,resource_id,account_id,status,share_url,created_at,expires_at'];
        foreach ($rows as $r) {
            $lines[] = implode(',', array_map(static function ($v) {
                return '"' . str_replace('"', '""', (string) $v) . '"';
            }, [$r['id'], $r['resource_id'], $r['account_id'], $r['status'], $r['share_url'], $r['created_at'], $r['expires_at']]));
        }
        return Response::create("\xEF\xBB\xBF" . implode("\r\n", $lines) . "\r\n", 'html', 200)->header([
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="transfers-' . gmdate('Ymd') . '.csv"',
        ]);
    }

    /** 批量删除选中记录：只清本地记录，不动网盘文件与资源上的有效链接 */
    public function batchDelete(): Response
    {
        $ids = $this->postIds();
        if ($ids === []) return $this->fail('未选择记录');
        $n = (new TransferService())->deleteRecords($ids);
        $this->audit('transfer', "删除转存记录 {$n} 条");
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
        $this->audit('transfer', '清空转存记录（筛选：' . ($status ?? '全部') . "）{$n} 条");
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
