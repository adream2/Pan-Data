<?php
declare(strict_types=1);

namespace app\controller\admin;

use app\service\SqlTrait;
use think\Response;

class Transfer extends AdminBase
{
    use SqlTrait;

    protected string $navKey = 'transfer';

    public function index(): Response
    {
        $status = (string) request()->get('status', '');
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
}
