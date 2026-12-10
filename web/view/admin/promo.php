<?php /** @var array $rows @var string $status @var int $page @var int $pages @var int $total @var bool $open @var bool $auto @var array $queue */ ?>
<div class="mb-4 rounded-lg border border-slate-200 bg-white p-4 text-sm">
    <div class="flex flex-wrap gap-6">
        <span>拉新开关：<strong class="<?= $open ? 'text-emerald-600' : 'text-slate-400' ?>"><?= $open ? '已开启' : '已关闭' ?></strong></span>
        <span>执行方式：<strong><?= $auto ? '自动队列' : '手动触发' ?></strong></span>
        <span>队列：<strong><?= (int) ($queue['pending'] ?? 0) ?> 待处理</strong></span>
        <span>有效链接：<strong class="text-emerald-600"><?= (int) ($queue['links']['active'] ?? 0) ?></strong></span>
        <a href="/admin/promo-setting" class="ml-auto text-blue-600">修改策略 →</a>
    </div>
    <p class="mt-2 text-xs text-slate-400">
        <strong>无感拉新</strong>：用户无需任何操作。worker 将选中资源转存到管理员网盘账号并生成 1 天有效分享链接，自动替换详情页主链接；过期后自动回退原始链接。官方 API 不提供撤销与删除能力。
    </p>
</div>

<div class="mb-4 rounded-lg border border-slate-200 bg-white p-4 text-sm">
    <h3 class="mb-3 font-semibold">自动选品</h3>
    <form id="selectForm" class="flex flex-wrap items-end gap-3">
        <label>方式
            <select name="mode" class="mt-1 rounded border border-slate-300 px-2 py-1.5">
                <option value="heat">热度 Top N（近 N 天详情页访问）</option>
                <option value="keyword">关键词匹配标题</option>
            </select>
        </label>
        <label>关键词（可选）<input name="keyword" placeholder="如：课程、三体" class="mt-1 w-40 rounded border border-slate-300 px-2 py-1.5"></label>
        <label>天数<input name="days" type="number" value="7" min="1" max="90" class="mt-1 w-20 rounded border border-slate-300 px-2 py-1.5"></label>
        <label>数量<input name="limit" type="number" value="20" min="1" max="200" class="mt-1 w-20 rounded border border-slate-300 px-2 py-1.5"></label>
        <button class="rounded bg-slate-800 px-4 py-1.5 text-white">加入队列</button>
    </form>
    <p class="mt-2 text-xs text-slate-400">仅夸克资源可选；已有有效链接、已在队列、标题命中敏感词的资源自动跳过。也可在「资源管理」页勾选资源批量加入。</p>
</div>

<div class="mb-4 flex flex-wrap gap-2 text-sm">
    <?php foreach (['' => '全部', 'pending' => '待处理', 'processing' => '处理中', 'active' => '已生成', 'failed' => '失败'] as $k => $label): ?>
        <a href="/admin/promo?status=<?= e($k) ?>" class="rounded px-3 py-1.5 <?= $status === $k ? 'bg-blue-600 text-white' : 'border border-slate-300 bg-white' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>

<div class="mb-3 flex gap-2 text-sm">
    <button onclick="bulk('run')" class="rounded border border-emerald-300 bg-white px-3 py-1.5 text-emerald-700">手动执行</button>
    <button onclick="runAll()" class="rounded border border-blue-300 bg-white px-3 py-1.5 text-blue-700">批量执行队列</button>
    <button onclick="bulk('retry')" class="rounded border border-slate-300 bg-white px-3 py-1.5">重新排队</button>
    <button onclick="bulk('cancel')" class="rounded border border-rose-200 bg-white px-3 py-1.5 text-rose-600">取消</button>
    <button onclick="bulk('batchDelete')" class="rounded border border-rose-300 bg-rose-50 px-3 py-1.5 text-rose-700">删除选中记录</button>
    <button onclick="clearRecords()" class="rounded border border-rose-300 bg-rose-50 px-3 py-1.5 text-rose-700">清空当前筛选</button>
</div>

<div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
    <table class="w-full text-left text-sm">
        <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="w-10 px-3 py-2"><input type="checkbox" id="checkAll"></th><th class="px-3 py-2">ID</th><th class="px-3 py-2">资源</th><th class="px-3 py-2">账号</th><th class="px-3 py-2">状态</th><th class="px-3 py-2">分享链接</th><th class="px-3 py-2">错误信息</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td class="px-3 py-2"><input type="checkbox" class="row-check" value="<?= (int) $r['id'] ?>"></td>
                    <td class="px-3 py-2 text-slate-400">#<?= (int) $r['id'] ?></td>
                    <td class="px-3 py-2"><?= e(mb_substr((string) ($r['title'] ?: $r['resource_id']), 0, 50)) ?></td>
                    <td class="px-3 py-2">#<?= (int) $r['account_id'] ?></td>
                    <td class="px-3 py-2"><?= e(['pending' => '待处理', 'processing' => '处理中', 'active' => '已生成', 'failed' => '失败'][$r['status']] ?? $r['status']) ?></td>
                    <td class="px-3 py-2"><?php if ($r['share_url']): ?><a href="<?= e($r['share_url']) ?>" target="_blank" class="text-blue-600">打开</a><?php else: ?><span class="text-slate-400">—</span><?php endif; ?></td>
                    <td class="px-3 py-2 text-xs text-rose-500"><?= e(mb_substr((string) $r['error_msg'], 0, 80)) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($rows === []): ?><tr><td colspan="7" class="px-3 py-8 text-center text-slate-400">暂无任务，拉新闭环将在下一阶段接入</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>

<div class="mt-4 flex justify-between text-sm text-slate-500">
    <span>第 <?= $page ?> / <?= $pages ?> 页，共 <?= $total ?> 条</span>
    <div class="flex gap-2">
        <?php if ($page > 1): ?><a href="/admin/promo?status=<?= e($status) ?>&page=<?= $page - 1 ?>" class="rounded border border-slate-300 bg-white px-3 py-1">上一页</a><?php endif; ?>
        <?php if ($page < $pages): ?><a href="/admin/promo?status=<?= e($status) ?>&page=<?= $page + 1 ?>" class="rounded border border-slate-300 bg-white px-3 py-1">下一页</a><?php endif; ?>
    </div>
</div>
<script>
function bulk(what) {
  var ids = Array.from(document.querySelectorAll('.row-check:checked')).map(function (el) { return el.value; });
  if (!ids.length) return alert('请先选择任务');
  if (what === 'batchDelete' && !confirm('确认删除选中的 ' + ids.length + ' 条记录？\n只清本地记录：不会删除网盘文件，也不会影响已生效的详情页链接。')) return;
  post('/admin/promo/' + what, {ids: ids.join(',')}, function (d) {
    if (d.msg) alert(d.msg);
    location.reload();
  });
}
function clearRecords() {
  var labels = {'': '全部', pending: '待处理', processing: '处理中', active: '已生成', failed: '失败'};
  var st = '<?= e($status) ?>';
  if (!confirm('确认清空当前筛选（' + (labels[st] || st) + '）的 <?= (int) $total ?> 条记录？\n此操作不可恢复，只清本地记录：不会删除网盘文件，也不会影响已生效的详情页链接。')) return;
  post('/admin/promo/clear', {status: st}, function (d) { alert(d.msg || '已清空'); location.reload(); });
}
document.getElementById('checkAll').addEventListener('change', function (e) {
  document.querySelectorAll('.row-check').forEach(function (el) { el.checked = e.target.checked; });
});
function runAll() {
  if (!confirm('批量执行所有待处理任务？将按限流与冷却规则处理。')) return;
  post('/admin/promo/runAll', {}, function (d) { alert(d.msg || '已执行'); location.reload(); });
}
document.getElementById('selectForm').addEventListener('submit', function (e) {
  e.preventDefault();
  post('/admin/promo/select', Object.fromEntries(new FormData(e.target).entries()), function (d) {
    alert(d.msg || '已加入'); location.reload();
  });
});
</script>
