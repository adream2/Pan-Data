<?php
/** @var array $rows @var string $kind @var array $kinds @var int $page @var int $pages @var array $admins */
?>
<div class="mb-4 flex flex-wrap gap-2 text-sm">
    <a href="/admin/log" class="rounded px-3 py-1.5 <?= $kind === '' ? 'bg-blue-600 text-white' : 'border border-slate-300 bg-white' ?>">全部</a>
    <?php foreach ($kinds as $k): ?>
        <a href="/admin/log?kind=<?= e($k['kind']) ?>" class="rounded px-3 py-1.5 <?= $kind === $k['kind'] ? 'bg-blue-600 text-white' : 'border border-slate-300 bg-white' ?>"><?= e($k['kind']) ?> (<?= (int) $k['c'] ?>)</a>
    <?php endforeach; ?>
</div>

<div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
    <table class="w-full text-left text-sm">
        <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-3 py-2">时间</th><th class="px-3 py-2">类型</th><th class="px-3 py-2">结果</th><th class="px-3 py-2">内容</th><th class="px-3 py-2">IP</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            <?php foreach ($rows as $r): ?>
                <tr><td class="px-3 py-2 text-xs text-slate-500"><?= e($r['created_at']) ?></td><td class="px-3 py-2"><?= e($r['kind']) ?></td>
                    <td class="px-3 py-2"><?= (int) $r['ok'] === 1 ? '<span class="text-emerald-600">成功</span>' : '<span class="text-rose-600">失败</span>' ?></td>
                    <td class="px-3 py-2"><?= e($r['message']) ?></td><td class="px-3 py-2 text-xs text-slate-400"><?= e($r['ip_hash']) ?></td></tr>
            <?php endforeach; ?>
            <?php if ($rows === []): ?><tr><td colspan="5" class="px-3 py-8 text-center text-slate-400">暂无日志</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>

<div class="mt-4 flex justify-between text-sm text-slate-500">
    <span>第 <?= $page ?> / <?= $pages ?> 页，共 <?= $total ?> 条</span>
    <div class="flex gap-2">
        <?php if ($page > 1): ?><a href="/admin/log?kind=<?= e($kind) ?>&page=<?= $page - 1 ?>" class="rounded border border-slate-300 bg-white px-3 py-1">上一页</a><?php endif; ?>
        <?php if ($page < $pages): ?><a href="/admin/log?kind=<?= e($kind) ?>&page=<?= $page + 1 ?>" class="rounded border border-slate-300 bg-white px-3 py-1">下一页</a><?php endif; ?>
    </div>
</div>

<div class="mt-8 grid gap-6 md:grid-cols-2">
    <section class="rounded-lg border border-slate-200 bg-white p-5">
        <h2 class="text-sm font-semibold">修改我的密码</h2>
        <form id="pwForm" class="mt-4 space-y-3 text-sm">
            <label class="block">原密码<input type="password" name="old_password" required class="mt-1 w-full rounded border border-slate-300 px-2 py-1.5"></label>
            <label class="block">新密码（至少 8 位）<input type="password" name="new_password" required minlength="8" class="mt-1 w-full rounded border border-slate-300 px-2 py-1.5"></label>
            <button class="rounded bg-slate-800 px-4 py-1.5 text-white">修改</button>
            <span id="pwMsg" class="text-slate-500"></span>
        </form>
    </section>
    <section class="rounded-lg border border-slate-200 bg-white p-5">
        <h2 class="text-sm font-semibold">管理员</h2>
        <form id="addForm" class="mt-4 flex flex-wrap gap-2 text-sm">
            <input name="username" placeholder="账号" required class="rounded border border-slate-300 px-2 py-1.5">
            <input name="password" type="password" placeholder="密码（至少 8 位）" required minlength="8" class="rounded border border-slate-300 px-2 py-1.5">
            <button class="rounded bg-slate-800 px-4 py-1.5 text-white">添加</button>
        </form>
        <div class="mt-4 divide-y divide-slate-100 text-sm">
            <?php foreach ($admins as $a): ?>
                <div class="flex items-center justify-between py-2">
                    <span><?= e($a['username']) ?> <span class="text-xs text-slate-400"><?= e($a['last_login_at'] ?: '从未登录') ?></span></span>
                    <span class="flex items-center gap-2">
                        <button onclick="resetPw(<?= (int) $a['id'] ?>)" class="text-blue-600">重置密码</button>
                        <?php if ((int) $a['id'] !== (int) ($admin['id'] ?? 0)): ?>
                            <button onclick="delAdmin(<?= (int) $a['id'] ?>)" class="text-rose-600">删除</button>
                        <?php endif; ?>
                    </span>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</div>

<script>
function show(el, msg) { el.textContent = msg; setTimeout(function () { el.textContent = ''; }, 4000); }
document.getElementById('pwForm').addEventListener('submit', function (e) {
  e.preventDefault();
  post('/admin/log/changePassword', Object.fromEntries(new FormData(e.target).entries()), function () { show(document.getElementById('pwMsg'), '已修改'); e.target.reset(); }, function (j) { show(document.getElementById('pwMsg'), j.msg); });
});
document.getElementById('addForm').addEventListener('submit', function (e) {
  e.preventDefault();
  post('/admin/log/addAdmin', Object.fromEntries(new FormData(e.target).entries()), function () { location.reload(); });
});
function resetPw(id) {
  var p = prompt('新密码（至少 8 位）');
  if (p) post('/admin/log/resetPassword', {id: id, new_password: p}, function () { alert('已重置'); });
}
function delAdmin(id) {
  if (!confirm('确认删除该管理员？')) return;
  post('/admin/log/deleteAdmin', {id: id}, function () { location.reload(); });
}
</script>
