<?php
/** @var array $rows @var string $status @var array $counts @var int $page @var int $pages */
$tabs = ['open' => '待处理', 'processing' => '处理中', 'resolved' => '已解决', 'ignored' => '已忽略', '' => '全部'];
$kinds = ['invalid' => '失效', 'illegal' => '违规', 'wrong_info' => '信息错误', 'other' => '其他'];
?>
<div class="mb-4 flex flex-wrap gap-2 text-sm">
    <?php foreach ($tabs as $k => $label): ?>
        <a href="/admin/feedback?status=<?= e($k) ?>" class="rounded px-3 py-1.5 <?= $status === $k ? 'bg-blue-600 text-white' : 'border border-slate-300 bg-white text-slate-600' ?>">
            <?= e($label) ?> <?= isset($counts[$k]) ? '(' . $counts[$k] . ')' : '' ?>
        </a>
    <?php endforeach; ?>
</div>

<div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
    <table class="w-full text-left text-sm">
        <thead class="bg-slate-50 text-xs uppercase text-slate-500">
            <tr><th class="px-3 py-2">类型</th><th class="px-3 py-2">资源</th><th class="px-3 py-2">详情</th><th class="px-3 py-2">联系方式</th><th class="px-3 py-2">状态</th><th class="px-3 py-2">时间</th><th class="px-3 py-2">操作</th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td class="px-3 py-2"><?= e($kinds[$r['kind']] ?? $r['kind']) ?></td>
                    <td class="px-3 py-2">
                        <?php if ($r['resource_id']): ?>
                            <a href="/s/<?= e($r['resource_id']) ?>" target="_blank" class="text-blue-600 hover:underline"><?= e(mb_substr((string) ($r['title'] ?: $r['resource_id']), 0, 40)) ?></a>
                        <?php else: ?><span class="text-slate-400">—</span><?php endif; ?>
                    </td>
                    <td class="px-3 py-2"><?= e(mb_substr((string) $r['detail'], 0, 120)) ?></td>
                    <td class="px-3 py-2 text-xs text-slate-500"><?= e($r['contact']) ?></td>
                    <td class="px-3 py-2"><?= e(['open' => '待处理', 'processing' => '处理中', 'resolved' => '已解决', 'ignored' => '已忽略'][$r['status']] ?? $r['status']) ?></td>
                    <td class="px-3 py-2 text-xs text-slate-500"><?= e($r['created_at']) ?></td>
                    <td class="px-3 py-2 whitespace-nowrap">
                        <button onclick="change(<?= (int) $r['id'] ?>, 'process')" class="text-blue-600">处理</button>
                        <button onclick="change(<?= (int) $r['id'] ?>, 'resolve')" class="ml-2 text-emerald-600">解决</button>
                        <button onclick="change(<?= (int) $r['id'] ?>, 'ignore')" class="ml-2 text-slate-500">忽略</button>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($rows === []): ?><tr><td colspan="7" class="px-3 py-8 text-center text-slate-400">没有记录</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>

<div class="mt-4 flex items-center justify-between text-sm text-slate-500">
    <span>第 <?= $page ?> / <?= $pages ?> 页</span>
    <div class="flex gap-2">
        <?php if ($page > 1): ?><a href="/admin/feedback?status=<?= e($status) ?>&page=<?= $page - 1 ?>" class="rounded border border-slate-300 bg-white px-3 py-1">上一页</a><?php endif; ?>
        <?php if ($page < $pages): ?><a href="/admin/feedback?status=<?= e($status) ?>&page=<?= $page + 1 ?>" class="rounded border border-slate-300 bg-white px-3 py-1">下一页</a><?php endif; ?>
    </div>
</div>

<script>
function change(id, what) {
  var note = prompt('处理备注（可选）') || '';
  post('/admin/feedback/' + what, {id: id, note: note}, function () { location.reload(); });
}
</script>
