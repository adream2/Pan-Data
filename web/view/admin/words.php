<?php /** @var array $rows */ ?>
<div class="mb-4 rounded-lg border border-slate-200 bg-white p-4">
    <form id="wordForm" class="flex flex-wrap items-end gap-3 text-sm">
        <label class="flex-1 min-w-40">敏感词<input name="word" required class="mt-1 w-full rounded border border-slate-300 px-2 py-1.5"></label>
        <label>分组<input name="grp" value="default" class="mt-1 rounded border border-slate-300 px-2 py-1.5"></label>
        <button class="rounded bg-slate-800 px-4 py-1.5 text-white">添加</button>
        <span id="msg" class="text-slate-500"></span>
    </form>
    <p class="mt-2 text-xs text-slate-400">命中敏感词的投稿会强制进入人工审核，不会自动通过。</p>
</div>

<div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
    <table class="w-full text-left text-sm">
        <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-3 py-2">词</th><th class="px-3 py-2">分组</th><th class="px-3 py-2">状态</th><th class="px-3 py-2">操作</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            <?php foreach ($rows as $r): ?>
                <tr><td class="px-3 py-2"><?= e($r['word']) ?></td><td class="px-3 py-2"><?= e($r['grp']) ?></td><td class="px-3 py-2"><?= (int) $r['enabled'] === 1 ? '启用' : '停用' ?></td>
                    <td class="px-3 py-2"><button onclick="del(<?= (int) $r['id'] ?>)" class="text-rose-600">删除</button></td></tr>
            <?php endforeach; ?>
            <?php if ($rows === []): ?><tr><td colspan="4" class="px-3 py-8 text-center text-slate-400">暂无敏感词</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<script>
document.getElementById('wordForm').addEventListener('submit', function (e) {
  e.preventDefault();
  post('/admin/submit/wordAdd', Object.fromEntries(new FormData(e.target).entries()), function () { location.reload(); }, function (j) { document.getElementById('msg').textContent = j.msg; });
});
function del(id) { post('/admin/submit/wordDelete', {id: id}, function () { location.reload(); }); }
</script>
