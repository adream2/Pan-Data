<?php
declare(strict_types=1);

namespace app\controller\admin;

use app\service\PromoService;
use app\service\SqlTrait;
use think\Response;

class Resource extends AdminBase
{
    use SqlTrait;

    protected string $navKey = 'resource';

    public function index(): Response
    {
        $where = ['1=1'];
        $bind = [];
        $q = trim((string) request()->get('q', ''));
        if ($q !== '') {
            $where[] = '(r.title LIKE ? OR r.core_title LIKE ? OR r.id = ?)';
            $like = '%' . $q . '%';
            $bind[] = $like; $bind[] = $like; $bind[] = $q;
        }
        $type = (string) request()->get('type', '');
        if ($type !== '') { $where[] = 'r.type = ?'; $bind[] = $type; }
        $provider = (string) request()->get('provider', '');
        if ($provider !== '') { $where[] = 'r.provider = ?'; $bind[] = $provider; }
        $status = (string) request()->get('status', '');
        if ($status !== '') { $where[] = 'r.status = ?'; $bind[] = $status; }
        $hidden = (string) request()->get('hidden', '');
        if ($hidden === '1' || $hidden === '0') { $where[] = 'r.hidden = ?'; $bind[] = (int) $hidden; }
        $origin = (string) request()->get('origin', '');
        if ($origin !== '') { $where[] = 'r.origin = ?'; $bind[] = $origin; }

        $w = implode(' AND ', $where);
        $page = max(1, (int) request()->get('page', 1));
        $per = 20;
        $total = (int) $this->one("SELECT COUNT(*) c FROM resources r WHERE $w", $bind)['c'];
        $rows = $this->rows(
            "SELECT r.* FROM resources r WHERE $w ORDER BY r.updated_at DESC LIMIT $per OFFSET " . (($page - 1) * $per),
            $bind
        );
        return $this->render('admin/resource', '资源管理', [
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / $per)),
            'filters' => compact('q', 'type', 'provider', 'status', 'hidden', 'origin'),
        ]);
    }

    public function edit(): Response
    {
        $id = (string) request()->post('id', '');
        $fields = ['title', 'core_title', 'type', 'year', 'season', 'episode', 'complete', 'provider',
            'share_url', 'pwd', 'status', 'channel', 'post_url', 'desc'];
        $set = [];
        $bind = [];
        foreach ($fields as $f) {
            if (!array_key_exists($f, $_POST)) continue;
            $set[] = "$f = ?";
            $bind[] = mb_substr(trim((string) $_POST[$f]), 0, 2000);
        }
        if ($set === []) return $this->fail('没有可更新的字段');
        $bind[] = $id;
        $this->exec('UPDATE resources SET ' . implode(', ', $set) . ', updated_at = ? WHERE id = ?',
            array_merge(array_slice($bind, 0, -1), [now_utc(), $id]));
        $this->audit('resource', "编辑资源 {$id}");
        return $this->ok();
    }

    public function toggleHidden(): Response
    {
        $id = (string) request()->post('id', '');
        $this->exec('UPDATE resources SET hidden = CASE hidden WHEN 1 THEN 0 ELSE 1 END, updated_at = ? WHERE id = ?', [now_utc(), $id]);
        $this->audit('resource', "切换资源隐藏状态 {$id}");
        return $this->ok();
    }

    public function batchDelete(): Response
    {
        $ids = $this->postIds();
        if ($ids === []) return $this->fail('未选择资源');
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $this->exec("DELETE FROM resources WHERE id IN ($ph)", $ids);
        $this->audit('resource', '批量删除资源 ' . count($ids) . ' 条');
        return $this->ok(['deleted' => count($ids)]);
    }

    /** 批量加入无感拉新队列 */
    public function addPromo(): Response
    {
        $ids = $this->postIds();
        if ($ids === []) return $this->fail('未选择资源');
        if ((string) setting('promo.promo_open', '0') !== '1') return $this->fail('请先开启拉新开关');
        $r = (new PromoService())->enqueueManual($ids);
        $this->audit('promo', "选品入队：成功 {$r['added']}，跳过 {$r['skipped']}");
        return $this->ok([
            'msg' => "已加入 {$r['added']} 条，跳过 {$r['skipped']} 条（非夸克/已有链接/已在队列）",
            'added' => $r['added'], 'skipped' => $r['skipped'],
        ]);
    }

    /** 从 mirrors_json 提升备用链接为主链 */
    public function switchSource(): Response
    {
        $id = (string) request()->post('id', '');
        $row = $this->one('SELECT share_url, mirrors_json FROM resources WHERE id = ?', [$id]);
        if (!$row) return $this->fail('资源不存在');
        $mirrors = json_decode((string) $row['mirrors_json'], true);
        if (!is_array($mirrors) || $mirrors === []) return $this->fail('没有可用镜像');
        $current = (string) $row['share_url'];
        $next = null;
        foreach ($mirrors as $m) {
            $u = is_array($m) ? (string) ($m['share_url'] ?? '') : (string) $m;
            if ($u !== '' && $u !== $current) { $next = $m; break; }
        }
        if ($next === null) return $this->fail('没有其他镜像可切换');
        $url = is_array($next) ? (string) ($next['share_url'] ?? '') : (string) $next;
        $pwd = is_array($next) ? (string) ($next['pwd'] ?? '') : '';
        $provider = is_array($next) ? (string) ($next['provider'] ?? '') : '';
        $left = [];
        foreach ($mirrors as $m) {
            $u = is_array($m) ? (string) ($m['share_url'] ?? '') : (string) $m;
            if ($u !== $url) $left[] = $m;
        }
        $left[] = ['provider' => (string) $row['share_url'] !== '' ? 'previous' : 'unknown', 'share_url' => $current, 'pwd' => '', 'status' => 'invalid'];
        $this->exec(
            'UPDATE resources SET share_url = ?, pwd = ?, provider = CASE WHEN ? != "" THEN ? ELSE provider END,
             mirrors_json = ?, status = "unchecked", updated_at = ? WHERE id = ?',
            [$url, $pwd, $provider, $provider, json_encode(array_values($left), JSON_UNESCAPED_UNICODE), now_utc(), $id]
        );
        $this->audit('resource', "资源换源 {$id}");
        return $this->ok(['share_url' => $url]);
    }

    private function postIds(): array
    {
        $raw = request()->post('ids', '');
        if (is_array($raw)) $ids = $raw;
        else $ids = array_filter(array_map('trim', explode(',', (string) $raw)));
        return array_values(array_slice(array_unique($ids), 0, 200));
    }
}
