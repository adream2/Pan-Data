<?php /** @var array $rows @var string $status @var int $page @var int $pages @var int $total */ ?>
<div class="mb-4 flex flex-wrap gap-2 text-sm">
    <?php foreach (['' => '全部', 'pending' => '待处理', 'processing' => '处理中', 'active' => '已生成', 'failed' => '失败'] as $k => $label): ?>
        <a href="/admin/transfer?status=<?= e($k) ?>" class="rounded px-3 py-1.5 <?= $status === $k ? 'bg-blue-600 text-white' : 'border border-slate-300 bg-white' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
    <a href="/admin/transfer/export" class="ml-auto rounded border border-slate-300 bg-white px-3 py-1.5">导出 CSV</a>
</div>

<div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
    <table class="w-full text-left text-sm">
        <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-3 py-2">ID</th><th class="px-3 py-2">资源</th><th class="px-3 py-2">账号</th><th class="px-3 py-2">状态</th><th class="px-3 py-2">分享链接</th><th class="px-3 py-2">过期</th><th class="px-3 py-2">时间</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td class="px-3 py-2 text-slate-400">#<?= (int) $r['id'] ?></td>
                    <td class="px-3 py-2"><?= e(mb_substr((string) ($r['title'] ?: $r['resource_id']), 0, 40)) ?></td>
                    <td class="px-3 py-2">#<?= (int) $r['account_id'] ?></td>
                    <td class="px-3 py-2"><?= e(['pending' => '待处理', 'processing' => '处理中', 'active' => '已生成', 'failed' => '失败'][$r['status']] ?? $r['status']) ?></td>
                    <td class="px-3 py-2"><?php if ($r['share_url']): ?><a href="<?= e($r['share_url']) ?>" target="_blank" class="text-blue-600 hover:underline">打开</a> <span class="text-xs text-slate-400"><?= e($r['passcode']) ?></span><?php else: ?><span class="text-slate-400">—</span><?php endif; ?></td>
                    <td class="px-3 py-2 text-xs text-slate-500"><?= e($r['expires_at'] ?: '—') ?></td>
                    <td class="px-3 py-2 text-xs text-slate-500"><?= e($r['created_at']) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($rows === []): ?><tr><td colspan="7" class="px-3 py-8 text-center text-slate-400">暂无转存记录</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>

<div class="mt-4 flex justify-between text-sm text-slate-500">
    <span>第 <?= $page ?> / <?= $pages ?> 页，共 <?= $total ?> 条</span>
    <div class="flex gap-2">
        <?php if ($page > 1): ?><a href="/admin/transfer?status=<?= e($status) ?>&page=<?= $page - 1 ?>" class="rounded border border-slate-300 bg-white px-3 py-1">上一页</a><?php endif; ?>
        <?php if ($page < $pages): ?><a href="/admin/transfer?status=<?= e($status) ?>&page=<?= $page + 1 ?>" class="rounded border border-slate-300 bg-white px-3 py-1">下一页</a><?php endif; ?>
    </div>
</div>
