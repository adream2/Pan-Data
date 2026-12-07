<?php
declare(strict_types=1);

/**
 * 后台扩展模块：用户管理 / 网盘账号 / 举报处理 / 批量录入 / 概览增强
 * 独立成文件，避免 admin.php 越写越长。
 */

function admin_extra_actions(string $action): bool
{
    switch ($action) {
        case 'account_save':
            $provider = (string) ($_POST['provider'] ?? 'quark');
            $label = trim((string) ($_POST['label'] ?? ''));
            $cookie = trim((string) ($_POST['cookie'] ?? ''));
            $id = (int) ($_POST['id'] ?? 0);
            if ($cookie === '') {
                flash('Cookie 不能为空', 'err');
            } elseif ($id > 0) {
                db()->prepare('UPDATE pan_accounts SET provider = ?, label = ?, cookie = ? WHERE id = ?')
                    ->execute([$provider, $label, $cookie, $id]);
                flash('账号已更新');
            } else {
                db()->prepare('INSERT INTO pan_accounts(provider, label, cookie, created_at) VALUES(?,?,?,?)')
                    ->execute([$provider, $label, $cookie, now_iso()]);
                flash('账号已添加');
            }
            redirect('/admin/accounts');
        case 'account_toggle':
            db()->prepare('UPDATE pan_accounts SET enabled = 1 - enabled WHERE id = ?')
                ->execute([(int) ($_POST['id'] ?? 0)]);
            flash('状态已切换');
            redirect('/admin/accounts');
        case 'account_delete':
            db()->prepare('DELETE FROM pan_accounts WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
            flash('账号已删除');
            redirect('/admin/accounts');
        case 'report_handle':
            $status = (string) ($_POST['status'] ?? 'rejected') === 'resolved' ? 'resolved' : 'rejected';
            db()->prepare('UPDATE reports SET status = ? WHERE id = ?')
                ->execute([$status, (int) ($_POST['id'] ?? 0)]);
            $rid = (string) ($_POST['resource_id'] ?? '');
            if ($status === 'resolved' && $rid !== '') {
                db()->prepare("UPDATE resources SET status = 'invalid', checked_at = ?, updated_at = ? WHERE id = ?")
                    ->execute([now_iso(), now_iso(), $rid]);
                // 只标失效太浪费：mirrors 里往往躺着同内容的另一个平台链接
                $switched = function_exists('health_promote_mirror') && health_promote_mirror($rid);
                flash($switched ? '已标记失效，并切换到备用来源' : '已标记失效并处理');
            } else {
                flash($status === 'resolved' ? '已处理' : '已忽略该举报');
            }
            redirect('/admin/reports');
        case 'report_requeue':
            $rid = (string) ($_POST['resource_id'] ?? '');
            if ($rid !== '') {
                health_requeue($rid);
                db()->prepare("UPDATE reports SET status = 'resolved' WHERE resource_id = ? AND status = 'open'")
                    ->execute([$rid]);
                flash('已重新排队，等下次巡检复核');
            }
            redirect('/admin/reports');
        case 'report_ignore_all':
            $rid = (string) ($_POST['resource_id'] ?? '');
            if ($rid !== '') {
                db()->prepare("UPDATE reports SET status = 'rejected' WHERE resource_id = ? AND status = 'open'")
                    ->execute([$rid]);
                flash('已忽略该资源的全部待处理举报');
            }
            redirect('/admin/reports');
        case 'report_invalidate':
            $rid = (string) ($_POST['resource_id'] ?? '');
            if ($rid !== '') {
                db()->prepare("UPDATE resources SET status = 'invalid', checked_at = ?, updated_at = ? WHERE id = ?")
                    ->execute([now_iso(), now_iso(), $rid]);
                db()->prepare("UPDATE reports SET status = 'resolved' WHERE resource_id = ? AND status = 'open'")
                    ->execute([$rid]);
                $switched = health_promote_mirror($rid);
                flash($switched ? '已标记失效，并切换到备用来源' : '已标记失效');
            }
            redirect('/admin/reports');
        case 'bulk_import':
            [$ok, $skip, $bad] = bulk_import_lines((string) ($_POST['lines'] ?? ''));
            repo_log('bulk_import', true, "批量录入 成功{$ok} 跳过{$skip} 失败{$bad}",
                ['ok' => $ok, 'skip' => $skip, 'bad' => $bad]);
            flash("批量录入：成功 {$ok}，重复跳过 {$skip}，格式错误 {$bad}");
            redirect('/admin/bulk');
    }
    return false;
}

/** @return array{0:int,1:int,2:int} [成功, 跳过, 失败] */
function bulk_import_lines(string $raw): array
{
    $ok = $skip = $bad = 0;
    foreach (preg_split('/\R/u', $raw) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (!preg_match('#(https?://\S+)#', $line, $m)) {
            $bad++;
            continue;
        }
        $url = rtrim($m[1], ')|,');
        $provider = mod_provider_of($url);
        if ($provider === null) {
            $bad++;
            continue;
        }
        $title = trim(str_replace($m[1], '', $line), " \t|,，　");
        $title = $title !== '' ? $title : $url;
        $pwd = preg_match('/[?&]pwd=([0-9a-zA-Z]{2,8})/', $url, $pm) ? $pm[1] : null;

        $dup = db()->prepare('SELECT id FROM resources WHERE share_url = ?');
        $dup->execute([$url]);
        if ($dup->fetchColumn() !== false) {
            $skip++;
            continue;
        }
        repo_upsert([
            'id'         => 'b' . substr(sha1($url), 0, 15),
            'title'      => mb_substr($title, 0, 120),
            'core_title' => mb_substr($title, 0, 60),
            'type'       => 'other',
            'provider'   => $provider,
            'share_url'  => $url,
            'pwd'        => $pwd,
            'status'     => 'unchecked',
            'channel'    => 'bulk',
            'posted_at'  => now_iso(),
        ], 'bulk');
        $ok++;
    }
    return [$ok, $skip, $bad];
}

function admin_extra_body(string $route): string
{
    switch ($route) {

        case 'accounts':
            $rows = db()->query('SELECT * FROM pan_accounts ORDER BY id DESC')->fetchAll();
            $tr = '';
            foreach ($rows as $a) {
                $masked = mb_substr((string) $a['cookie'], 0, 18) . '…（' . mb_strlen((string) $a['cookie']) . ' 字符）';
                $enabled = (int) $a['enabled'] === 1;
                $tr .= '<tr class="border-b border-neutral-100 last:border-0">'
                    . '<td class="px-4 py-3"><span class="rounded-md bg-neutral-100 px-1.5 py-0.5 text-[11px] font-medium">' . e((string) $a['provider']) . '</span></td>'
                    . '<td class="px-4 py-3 text-[13px]">' . e((string) $a['label']) . '</td>'
                    . '<td class="px-4 py-3 font-mono text-[11px] text-neutral-400">' . e($masked) . '</td>'
                    . '<td class="px-4 py-3 text-xs">' . ($enabled
                        ? '<span class="text-emerald-600">启用</span>' : '<span class="text-neutral-400">停用</span>') . '</td>'
                    . '<td class="px-4 py-3"><div class="flex gap-1">'
                    . '<form method="post" class="inline"><input type="hidden" name="_csrf" value="' . csrf_token() . '">'
                    . '<input type="hidden" name="action" value="account_toggle"><input type="hidden" name="id" value="' . (int) $a['id'] . '">'
                    . '<button class="rounded-md bg-white px-2 py-1 text-[11px] ring-1 ring-neutral-200 hover:bg-neutral-50">' . ($enabled ? '停用' : '启用') . '</button></form>'
                    . '<form method="post" class="inline" onsubmit="return confirm(\'确认删除该账号？\')"><input type="hidden" name="_csrf" value="' . csrf_token() . '">'
                    . '<input type="hidden" name="action" value="account_delete"><input type="hidden" name="id" value="' . (int) $a['id'] . '">'
                    . '<button class="rounded-md bg-rose-50 px-2 py-1 text-[11px] text-rose-700 ring-1 ring-rose-200 hover:bg-rose-100">删除</button></form>'
                    . '</div></td></tr>';
            }
            return '<div class="grid gap-5 lg:grid-cols-2">'
                . '<section class="rounded-lg bg-white p-5 shadow-sm">'
                . '<h2 class="text-sm font-semibold">添加网盘账号</h2>'
                . '<p class="mt-1 text-xs text-neutral-500">Cookie 用于自动转存/分享，明文存库，建议只在可信内网使用。</p>'
                . '<form method="post" class="mt-3 space-y-3"><input type="hidden" name="_csrf" value="' . csrf_token() . '">'
                . '<input type="hidden" name="action" value="account_save">'
                . '<div class="grid grid-cols-2 gap-3">'
                . '<div><label class="mb-1 block text-[11px] text-neutral-500">平台</label>'
                . '<select class="input" name="provider"><option value="quark">夸克</option><option value="baidu">百度</option>'
                . '<option value="aliyun">阿里云盘</option><option value="xunlei">迅雷</option><option value="uc">UC</option></select></div>'
                . '<div><label class="mb-1 block text-[11px] text-neutral-500">备注名</label>'
                . '<input class="input" name="label" placeholder="主号 / 备用"></div></div>'
                . '<div><label class="mb-1 block text-[11px] text-neutral-500">Cookie</label>'
                . '<textarea class="input h-24 py-2 font-mono text-[11px]" name="cookie" placeholder="粘贴浏览器整条 Cookie"></textarea></div>'
                . '<button class="btn" type="submit">保存账号</button></form></section>'
                . '<section class="rounded-lg bg-white p-5 shadow-sm">'
                . '<h2 class="mb-3 text-sm font-semibold">已配置账号</h2>'
                . '<table class="w-full text-left">' . ($tr ?: '<tr><td class="py-8 text-center text-xs text-neutral-400">还没有账号</td></tr>')
                . '</table></section></div>';

        case 'reports':
            $queueRows = function_exists('health_review_queue') ? health_review_queue(40) : [];
            $queue = h_admin_report_queue(40);
            $rows = db()->query("SELECT r.*, s.title FROM reports r LEFT JOIN resources s ON s.id = r.resource_id
                WHERE r.status = 'open' ORDER BY r.id DESC LIMIT 60")->fetchAll();
            $open = count($rows);
            $tr = '';
            foreach ($rows as $r) {
                $tr .= '<tr class="border-b border-neutral-100 last:border-0">'
                    . '<td class="px-4 py-2.5"><div class="text-[13px]">' . e(mb_substr((string) ($r['title'] ?? $r['resource_id']), 0, 30)) . '</div>'
                    . '<div class="font-mono text-[11px] text-neutral-400">' . e((string) $r['resource_id']) . '</div></td>'
                    . '<td class="px-4 py-2.5 text-xs text-neutral-500">' . e(h_kind_label((string) $r['kind'])) . '</td>'
                    . '<td class="px-4 py-2.5 text-[11px] text-neutral-400">' . e((string) ($r['note'] ?? '')) . '</td>'
                    . '<td class="px-4 py-2.5 font-mono text-[11px] text-neutral-400">' . e(substr((string) $r['created_at'], 0, 16)) . '</td>'
                    . '<td class="px-4 py-2.5"><div class="flex gap-1">'
                    . '<form method="post" class="inline"><input type="hidden" name="_csrf" value="' . csrf_token() . '">'
                    . '<input type="hidden" name="action" value="report_handle"><input type="hidden" name="status" value="resolved">'
                    . '<input type="hidden" name="id" value="' . (int) $r['id'] . '"><input type="hidden" name="resource_id" value="' . e((string) $r['resource_id']) . '">'
                    . '<button class="rounded-md bg-emerald-50 px-2 py-1 text-[11px] text-emerald-700 ring-1 ring-emerald-200 hover:bg-emerald-100">标失效</button></form>'
                    . '<form method="post" class="inline"><input type="hidden" name="_csrf" value="' . csrf_token() . '">'
                    . '<input type="hidden" name="action" value="report_handle"><input type="hidden" name="status" value="rejected">'
                    . '<input type="hidden" name="id" value="' . (int) $r['id'] . '">'
                    . '<button class="rounded-md bg-white px-2 py-1 text-[11px] text-neutral-600 ring-1 ring-neutral-200 hover:bg-neutral-50">忽略</button></form>'
                    . '</div></td></tr>';
            }

            $hint = '<div class="mb-4 flex flex-wrap items-center gap-2 text-xs text-neutral-500">'
                . '<span class="rounded-full bg-amber-50 px-2.5 py-1 text-amber-700 ring-1 ring-amber-200">待处理举报 ' . $open . '</span>'
                . '<span class="rounded-full bg-white px-2.5 py-1 ring-1 ring-neutral-200">待复核资源 ' . count($queueRows) . '</span>'
                . '<span>独立 IP 举报达 <b>' . (int) cfg_get_int('report_auto_invalid') . '</b> 条会自动标记失效'
                . (cfg_get_bool('report_auto_switch') ? '，并自动切换到备用来源' : '（备用来源切换已关闭）')
                . '；0 表示只人工处理</span></div>';

            $queueHtml = '<div class="mt-6 overflow-hidden rounded-lg bg-white shadow-sm">'
                . '<div class="border-b border-neutral-100 px-4 py-3 text-sm font-semibold">按资源汇总 · 待复核</div>'
                . '<table class="w-full text-left"><thead class="bg-slate-50 text-[11px] uppercase tracking-wide text-neutral-400"><tr>'
                . '<th class="px-4 py-2 font-medium">资源</th><th class="px-4 py-2 font-medium">当前状态</th>'
                . '<th class="px-4 py-2 font-medium">举报</th><th class="px-4 py-2 font-medium">备用源</th>'
                . '<th class="px-4 py-2 font-medium">最近</th><th class="px-4 py-2 font-medium">操作</th></tr></thead><tbody>'
                . ($queue ?: '<tr><td colspan="6" class="px-4 py-10 text-center text-sm text-neutral-400">没有待复核的资源</td></tr>')
                . '</tbody></table></div>';

            return $hint
                . '<div class="overflow-hidden rounded-lg bg-white shadow-sm"><table class="w-full text-left">'
                . '<thead class="bg-slate-800 text-[11px] uppercase tracking-wide text-white"><tr>'
                . '<th class="px-4 py-2.5 font-medium">资源</th><th class="px-4 py-2.5 font-medium">类型</th>'
                . '<th class="px-4 py-2.5 font-medium">备注</th><th class="px-4 py-2.5 font-medium">时间</th>'
                . '<th class="px-4 py-2.5 font-medium">处理</th></tr></thead><tbody>'
                . ($tr ?: '<tr><td colspan="5" class="px-4 py-10 text-center text-sm text-neutral-400">没有待处理举报</td></tr>')
                . '</tbody></table></div>'
                . $queueHtml;

        case 'bulk':
            return '<div class="grid gap-5 lg:grid-cols-3">'
                . '<section class="rounded-lg bg-white p-5 shadow-sm lg:col-span-2">'
                . '<h2 class="text-sm font-semibold">批量录入</h2>'
                . '<p class="mt-1 text-xs text-neutral-500">每行一条：<code class="rounded bg-neutral-100 px-1">标题 链接</code> 或只贴链接。重复链接自动跳过。</p>'
                . '<form method="post" class="mt-3"><input type="hidden" name="_csrf" value="' . csrf_token() . '">'
                . '<input type="hidden" name="action" value="bulk_import">'
                . '<textarea class="input h-72 py-3 font-mono text-[12px]" name="lines" placeholder="Python 全栈课 https://pan.quark.cn/s/xxxx&#10;https://pan.baidu.com/s/yyyy pwd=abcd"></textarea>'
                . '<button class="btn mt-3" type="submit">开始导入</button></form></section>'
                . '<aside class="rounded-xl bg-white p-5 text-xs leading-relaxed text-neutral-500 ring-1 ring-neutral-200/80">'
                . '<h3 class="mb-2 text-[11px] uppercase tracking-wide text-neutral-400">说明</h3>'
                . '<p>· 自动识别平台，未知平台记为格式错误</p>'
                . '<p class="mt-1.5">· 支持 <code class="rounded bg-neutral-100 px-1">?pwd=</code> 提取码</p>'
                . '<p class="mt-1.5">· 与已有链接重复的直接跳过</p>'
                . '<p class="mt-1.5">· 录入后状态为「未巡检」，建议跑一次巡检</p>'
                . '</aside></div>';
    }
    return '';
}

/** 举报类型的中文名，后台不该直接显示 invalid / wrong */
function h_kind_label(string $kind): string
{
    return [
        'invalid' => '链接失效',
        'wrong'   => '内容不符',
        'illegal' => '违规内容',
        'other'   => '其它',
    ][$kind] ?? $kind;
}

/**
 * 待复核队列（按资源聚合）。
 *
 * 单条举报列表看不出「这条被 5 个人报坏了」这种信号，还得人工数。
 * 这里聚合成资源维度，并把 mirrors 里还能用的备用源数量算出来——
 * 决定点「标失效」还是「换源重排」就看这个数。
 */
function h_admin_report_queue(int $limit = 40): string
{
    $rows = function_exists('health_review_queue') ? health_review_queue($limit) : [];
    if ($rows === []) {
        return '';
    }
    $html = '';
    foreach ($rows as $r) {
        $mirrors = json_decode((string) ($r['mirrors_json'] ?? '[]'), true) ?: [];
        $usable = function_exists('health_mirror_candidates') ? count(health_mirror_candidates($mirrors)) : 0;
        $status = (string) $r['status'];
        $badge = match ($status) {
            'valid'   => '<span class="rounded bg-emerald-50 px-1.5 py-0.5 text-[11px] text-emerald-700">有效</span>',
            'invalid' => '<span class="rounded bg-rose-50 px-1.5 py-0.5 text-[11px] text-rose-700">已失效</span>',
            default   => '<span class="rounded bg-neutral-100 px-1.5 py-0.5 text-[11px] text-neutral-500">未巡检</span>',
        };
        $bad = (int) $r['bad'];
        $badCls = $bad >= 2 ? 'bg-rose-50 text-rose-700 ring-rose-200'
            : ($bad >= 1 ? 'bg-amber-50 text-amber-700 ring-amber-200' : 'bg-neutral-50 text-neutral-500 ring-neutral-200');

        $csrf = csrf_token();
        $rid = e((string) $r['id']);
        $op = '<div class="flex flex-wrap gap-1">'
            . '<form method="post" class="inline"><input type="hidden" name="_csrf" value="' . $csrf . '">'
            . '<input type="hidden" name="action" value="report_invalidate"><input type="hidden" name="resource_id" value="' . $rid . '">'
            . '<button class="rounded-md bg-emerald-50 px-2 py-1 text-[11px] text-emerald-700 ring-1 ring-emerald-200 hover:bg-emerald-100">'
            . ($usable > 0 ? '标失效并换源' : '标失效') . '</button></form>'
            . '<form method="post" class="inline"><input type="hidden" name="_csrf" value="' . $csrf . '">'
            . '<input type="hidden" name="action" value="report_requeue"><input type="hidden" name="resource_id" value="' . $rid . '">'
            . '<button class="rounded-md bg-white px-2 py-1 text-[11px] text-neutral-600 ring-1 ring-neutral-200 hover:bg-neutral-50">重排复核</button></form>'
            . '<form method="post" class="inline"><input type="hidden" name="_csrf" value="' . $csrf . '">'
            . '<input type="hidden" name="action" value="report_ignore_all"><input type="hidden" name="resource_id" value="' . $rid . '">'
            . '<button class="rounded-md bg-white px-2 py-1 text-[11px] text-neutral-400 ring-1 ring-neutral-200 hover:bg-neutral-50">忽略</button></form>'
            . '</div>';

        $html .= '<tr class="border-b border-neutral-100 last:border-0">'
            . '<td class="px-4 py-2.5"><div class="text-[13px]">'
            . '<a class="hover:text-blue-600" target="_blank" href="/s/' . e(urlencode((string) $r['id'])) . '">'
            . e(mb_substr((string) $r['title'], 0, 34)) . '</a></div>'
            . '<div class="font-mono text-[11px] text-neutral-400">' . e((string) $r['provider']) . ' · ' . e((string) $r['id']) . '</div></td>'
            . '<td class="px-4 py-2.5">' . $badge . '</td>'
            . '<td class="px-4 py-2.5"><span class="rounded px-1.5 py-0.5 text-[11px] ring-1 ' . $badCls . '">'
            . $bad . ' 人报坏 / 共 ' . (int) $r['reports'] . ' 条</span></td>'
            . '<td class="px-4 py-2.5 text-[11px] ' . ($usable > 0 ? 'text-emerald-600' : 'text-neutral-300') . '">'
            . ($usable > 0 ? $usable . ' 个可用' : '无') . '</td>'
            . '<td class="px-4 py-2.5 font-mono text-[11px] text-neutral-400">' . e(substr((string) $r['last_at'], 0, 16)) . '</td>'
            . '<td class="px-4 py-2.5">' . $op . '</td></tr>';
    }
    return $html;
}

/** 概览页增强：今日/昨日环比 + 热搜 + 热门资源 */
function admin_dashboard_extra(): string
{
    // 统计口径全部按站点时区（默认北京时间），不用 UTC 日界：
    // 否则北京时间 0–8 点的访问被算到前一天，早上打开后台「今日搜索」永远是 0
    $today = site_day();
    $yesterday = site_day(time() - 86400);
    [$tStart, $tEnd] = site_day_utc_bounds($today);
    [$yStart, $yEnd] = site_day_utc_bounds($yesterday);

    $countResources = static function (string $start, string $end): int {
        $stmt = db()->prepare('SELECT COUNT(*) FROM resources WHERE created_at >= ? AND created_at < ?');
        $stmt->execute([$start, $end]);
        return (int) $stmt->fetchColumn();
    };
    $sumOn = static function (string $table, string $day): int {
        $stmt = db()->prepare("SELECT COALESCE(SUM(count),0) FROM {$table} WHERE day = ?");
        $stmt->execute([$day]);
        return (int) $stmt->fetchColumn();
    };

    $todayNew = $countResources($tStart, $tEnd);
    $yNew = $countResources($yStart, $yEnd);
    $todaySearch = $sumOn('search_logs', $today);
    $todayClick = $sumOn('clicks', $today);
    $openReports = (int) db()->query("SELECT COUNT(*) FROM reports WHERE status = 'open'")->fetchColumn();

    // 环比在导入当天必然是 -100%，纯噪音；改成"近 7 日"更有信息量
    [$wStart] = site_day_utc_bounds(site_day(time() - 6 * 86400));
    $weekNew = $countResources($wStart, $tEnd);
    $weekHint = ' · 近 7 日 ' . number_format($weekNew);

    $kpi = '<div class="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">'
        . '<div class="kpi"><div class="text-2xl font-semibold tabular-nums">' . $todayNew . '</div>'
        . '<div class="mt-0.5 text-xs text-neutral-400">今日入库' . $weekHint . '</div></div>'
        . '<div class="kpi"><div class="text-2xl font-semibold tabular-nums">' . $todaySearch . '</div>'
        . '<div class="mt-0.5 text-xs text-neutral-400">今日搜索</div></div>'
        . '<div class="kpi"><div class="text-2xl font-semibold tabular-nums">' . $todayClick . '</div>'
        . '<div class="mt-0.5 text-xs text-neutral-400">今日详情点击</div></div>'
        . '<div class="kpi"><div class="text-2xl font-semibold tabular-nums">' . $openReports . '</div>'
        . '<div class="mt-0.5 text-xs text-neutral-400">待处理举报</div></div></div>';

    // 统计写入失败必须看得见。以前 catch 完就吞，丢数据完全无感知
    $drop = stats_drop_count();
    $dropBanner = '';
    if ($drop > 0) {
        $last = stats_drop_last();
        $dropBanner = '<div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-800">'
            . '<div class="font-medium">今日有 ' . number_format($drop) . ' 次统计写入失败，相关数据未入库</div>'
            . ($last !== '' ? '<div class="mt-0.5 opacity-80">最近原因：' . e($last) . '</div>' : '')
            . '<div class="mt-0.5 opacity-80">多半是同步任务写库时占了锁，等同步结束会自动恢复。</div></div>';
    }

    $days = stats_hot_days();
    $wordRows = '';
    foreach (top_searches($days, 8) as $w) {
        $wordRows .= '<tr class="border-b border-neutral-100 last:border-0"><td class="py-2 text-xs">' . e((string) $w['q'])
            . '</td><td class="py-2 text-right text-xs tabular-nums text-neutral-500">' . (int) $w['c'] . '</td></tr>';
    }
    $resRows = '';
    foreach (top_resources($days, 8) as $r) {
        $resRows .= '<tr class="border-b border-neutral-100 last:border-0"><td class="py-2 text-xs">'
            . e(mb_substr((string) ($r['title'] ?? $r['resource_id']), 0, 24)) . '</td>'
            . '<td class="py-2 text-right text-xs tabular-nums text-neutral-500">' . (int) $r['hits'] . '</td></tr>';
    }

    // 口径说明：让看榜的人知道这些数字是什么、不是什么
    $scope = '<p class="mt-2 text-[11px] text-neutral-400">只统计真人访问，已排除搜索引擎爬虫与站长本人；'
        . '分日按站点时区（' . e((string) cfg('timezone', 'Asia/Shanghai')) . '）。</p>';

    return $kpi . $dropBanner . '<div class="mt-5 grid items-start gap-5 lg:grid-cols-2">'
        . '<section class="rounded-lg bg-white p-5 shadow-sm"><h2 class="mb-2 text-sm font-semibold">近 ' . $days . ' 天热搜</h2>'
        . '<table class="w-full">' . ($wordRows ?: '<tr><td class="py-6 text-center text-xs text-neutral-400">暂无数据</td></tr>') . '</table>'
        . $scope . '</section>'
        . '<section class="rounded-lg bg-white p-5 shadow-sm"><h2 class="mb-2 text-sm font-semibold">近 ' . $days . ' 天热门资源</h2>'
        . '<table class="w-full">' . ($resRows ?: '<tr><td class="py-6 text-center text-xs text-neutral-400">暂无数据</td></tr>') . '</table>'
        . $scope . '</section>'
        . '</div>';
}
