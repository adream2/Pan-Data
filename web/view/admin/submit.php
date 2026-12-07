<?php
/** @var array $rows @var string $status @var array $counts @var int $page @var int $pages */
$tabs = ['pending' => '待审核', 'approved' => '已通过', 'rejected' => '已拒绝', 'duplicate' => '重复', '' => '全部'];
?>
<div class="mb-4 flex flex-wrap gap-2 text-sm">
    <?php foreach ($tabs as $k => $label): ?>
        <a href="/admin/submit?status=<?= e($k) ?>" class="rounded px-3 py-1.5 <?= $status === $k ? 'bg-blue-600 text-white' : 'border border-slate-300 bg-white text-slate-600' ?>">
            <?= e($label) ?> <?= isset($counts[$k]) ? '(' . $counts[$k] . ')' : '' ?>
        </a>
    <?php endforeach; ?>
</div>

<div class="mb-3 flex gap-2 text-sm">
    <button onclick="act('approve')" class="rounded bg-emerald-600 px-3 py-1.5 text-white">批量通过</button>
    <button onclick="act('reject')" class="rounded bg-amber-500 px-3 py-1.5 text-white">批量拒绝</button>
    <button onclick="act('batchDelete')" class="rounded border border-rose-200 bg-white px-3 py-1.5 text-rose-600">删除</button>
    <a href="/admin/submit/words" class="ml-auto text-slate-500 hover:text-blue-600">敏感词管理 →</a>
</div>

<div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
    <table class="w-full text-left text-sm">
        <thead class="bg-slate-50 text-xs uppercase text-slate-500">
            <tr><th class="w-10 px-3 py-2"></th><th class="px-3 py-2">标题</th><th class="px-3 py-2">链接</th><th class="px-3 py-2">类型/平台</th><th class="px-3 py-2">状态</th><th class="px-3 py-2">时间</th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td class="px-3 py-2"><input type="checkbox" class="row-check" value="<?= (int) $r['id'] ?>"></td>
                    <td class="px-3 py-2">
                        <div class="font-medium"><?= e(mb_substr((string) $r['title'], 0, 70)) ?></div>
                        <?php if ($r['note']): ?><div class="text-xs text-slate-500">备注：<?= e(mb_substr((string) $r['note'], 0, 80)) ?></div><?php endif; ?>
                        <?php if ($r['review_note']): ?><div class="text-xs text-rose-500">审核：<?= e($r['review_note']) ?></div><?php endif; ?>
                    </td>
                    <td class="px-3 py-2"><a href="<?= e($r['share_url']) ?>" target="_blank" class="text-blue-600 hover:underline">打开</a> <span class="text-xs text-slate-400"><?= e($r['pwd']) ?></span></td>
                    <td class="px-3 py-2"><?= e(type_label((string) $r['type'])) ?> / <?= e(provider_label((string) $r['provider'])) ?></td>
                    <td class="px-3 py-2"><?= e(['pending' => '待审', 'approved' => '已通过', 'rejected' => '已拒绝', 'duplicate' => '重复'][$r['status']] ?? $r['status']) ?></td>
                    <td class="px-3 py-2 text-xs text-slate-500"><?= e($r['created_at']) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($rows === []): ?><tr><td colspan="6" class="px-3 py-8 text-center text-slate-400">没有记录</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>

<div class="mt-4 flex items-center justify-between text-sm text-slate-500">
    <span>第 <?= $page ?> / <?= $pages ?> 页</span>
    <div class="flex gap-2">
        <?php if ($page > 1): ?><a href="/admin/submit?status=<?= e($status) ?>&page=<?= $page - 1 ?>" class="rounded border border-slate-300 bg-white px-3 py-1">上一页</a><?php endif; ?>
        <?php if ($page < $pages): ?><a href="/admin/submit?status=<?= e($status) ?>&page=<?= $page + 1 ?>" class="rounded border border-slate-300 bg-white px-3 py-1">下一页</a><?php endif; ?>
    </div>
</div>

<script>
function act(what) {
  var ids = Array.from(document.querySelectorAll('.row-check:checked')).map(function (el) { return el.value; });
  if (!ids.length) return alert('请先选择投稿');
  var data = {ids: ids.join(',')};
  if (what === 'reject') data.note = prompt('拒绝原因（可选）') || '';
  if (what === 'batchDelete' && !confirm('确认删除选中的投稿？')) return;
  post('/admin/submit/' + what, data, function () { location.reload(); });
}
</script>
