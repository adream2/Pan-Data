<?php
/** 拉新任务（原版结构）。变量：$open $counts $quotaLeft $quotaLimit $minInterval $accCount $noQuark $tasks */
$statMap = [
    'pending'   => ['待执行', 'bg-neutral-100 text-neutral-600'],
    'executing' => ['执行中', 'bg-blue-50 text-blue-700'],
    'done'      => ['已完成', 'bg-emerald-50 text-emerald-700'],
    'failed'    => ['失败', 'bg-rose-50 text-rose-700'],
    'canceled'  => ['已取消', 'bg-neutral-100 text-neutral-500'],
];
?>
<div class="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
  <div class="kpi"><div class="text-2xl font-semibold tabular-nums"><?= $open ? '开' : '关' ?></div><div class="mt-0.5 text-xs text-neutral-400">拉新总开关</div></div>
  <div class="kpi"><div class="text-2xl font-semibold tabular-nums"><?= (int) ($counts['pending'] ?? 0) ?></div><div class="mt-0.5 text-xs text-neutral-400">待执行</div></div>
  <div class="kpi"><div class="text-2xl font-semibold tabular-nums"><?= (int) ($counts['done'] ?? 0) ?></div><div class="mt-0.5 text-xs text-neutral-400">已完成</div></div>
  <div class="kpi"><div class="text-2xl font-semibold tabular-nums"><?= (int) ($counts['failed'] ?? 0) ?></div><div class="mt-0.5 text-xs text-neutral-400">失败</div></div>
</div>
<?php if (!$open): ?>
<div class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-200">拉新总开关是关的，任务可以创建但不会执行。去 <a class="underline" href="/admin/settings">设置 → 拉新</a> 打开。</div>
<?php elseif ($noQuark): ?>
<div class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-200">还没有启用的夸克账号，转存会失败。去 <a class="underline" href="/admin/accounts">网盘账号</a> 添加 Cookie。</div>
<?php endif; ?>
<div class="mb-4 flex flex-wrap items-center gap-2">
  <form method="post" action="/admin/promo"><input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
    <input type="hidden" name="action" value="promo_run_all">
    <button class="btn" type="submit"<?= $open ? '' : ' disabled' ?>>批量执行待处理（最多 5 条）</button></form>
  <span class="text-xs text-neutral-400">今日配额 <?= $quotaLimit > 0 ? max(0, $quotaLeft) . ' / ' . $quotaLimit : '不限' ?>
    · 间隔 <?= $minInterval ?> 秒 · 启用账号 <?= $accCount ?> 个</span>
</div>
<div class="overflow-hidden rounded-lg bg-white shadow-sm"><table class="w-full text-left">
  <thead class="bg-slate-800 text-[11px] uppercase tracking-wide text-white">
    <tr><th class="px-4 py-2.5 font-medium">资源</th><th class="px-4 py-2.5 font-medium">状态</th>
    <th class="px-4 py-2.5 font-medium">新分享链接</th><th class="px-4 py-2.5 font-medium">创建</th><th class="px-4 py-2.5 font-medium">操作</th></tr></thead><tbody>
  <?php foreach (($tasks ?? []) as $t):
      [$label, $cls] = $statMap[$t['status']] ?? [$t['status'], 'bg-neutral-100 text-neutral-600']; ?>
  <tr class="border-b border-neutral-100 last:border-0">
    <td class="px-4 py-3"><div class="text-[13px] font-medium text-neutral-900"><?= e(mb_substr((string) $t['title'], 0, 40)) ?></div>
      <div class="mt-0.5 break-all font-mono text-[11px] text-neutral-400"><?= e((string) $t['source_url']) ?></div>
      <?= $t['error'] !== '' ? '<div class="mt-1 text-[11px] text-rose-600">' . e((string) $t['error']) . '</div>' : '' ?></td>
    <td class="whitespace-nowrap px-4 py-3"><span class="rounded-full px-2 py-0.5 text-[11px] <?= $cls ?>"><?= $label ?></span></td>
    <td class="px-4 py-3"><?= $t['target_url'] !== ''
        ? '<a class="break-all text-blue-600 hover:underline" href="' . e((string) $t['target_url']) . '" target="_blank" rel="noopener">' . e((string) $t['target_url']) . '</a>'
          . ($t['target_pwd'] !== '' ? ' <span class="tag-pwd">' . e((string) $t['target_pwd']) . '</span>' : '')
        : '<span class="text-neutral-300">—</span>' ?></td>
    <td class="whitespace-nowrap px-4 py-3 font-mono text-[11px] text-neutral-400"><?= e(substr((string) $t['created_at'], 0, 16)) ?></td>
    <td class="whitespace-nowrap px-4 py-3">
      <?php if (in_array($t['status'], ['pending', 'failed'], true)): ?>
      <form method="post" action="/admin/promo" class="inline"><input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="promo_run"><input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
        <button class="rounded-md bg-blue-50 px-2.5 py-1 text-xs font-medium text-blue-700 ring-1 ring-blue-200 hover:bg-blue-100">执行</button></form>
      <?php endif;
      if ($t['status'] !== 'executing' && $t['status'] !== 'done'): ?>
      <form method="post" action="/admin/promo" class="inline"><input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="promo_cancel"><input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
        <button class="btn-ghost">取消</button></form>
      <?php endif;
      if ($t['status'] === 'failed'): ?>
      <form method="post" action="/admin/promo" class="inline"><input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="promo_retry"><input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
        <button class="btn-ghost">重排</button></form>
      <?php endif; ?>
    </td>
  </tr>
  <?php endforeach; ?>
  <?php if (empty($tasks)): ?><tr><td colspan="5" class="px-4 py-12 text-center text-sm text-neutral-400">还没有拉新任务。去 <a class="text-blue-600 underline" href="/admin/resources">资源管理</a> 点「拉新」创建。</td></tr><?php endif; ?>
  </tbody></table></div>
