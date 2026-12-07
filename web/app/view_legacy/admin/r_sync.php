<?php
/** 同步与采集（原版结构）。变量：$index $indexErr $lastRun $dataVersion $dbTotal $logs $ghConfigured $crawlChannels */
$state = $lastRun !== '' ? e(ui_rel_time($lastRun) ?: $lastRun) : '从未';
$shardRows = '';
foreach ((array) ($index['shards'] ?? []) as $s) {
    $shardRows .= '<tr class="border-b border-neutral-100 last:border-0">'
        . '<td class="px-3 py-2 font-mono text-xs">' . e((string) $s['id']) . '</td>'
        . '<td class="px-3 py-2 text-xs tabular-nums text-neutral-500">' . number_format((int) $s['resources']) . '</td>'
        . '<td class="px-3 py-2 text-[11px] text-neutral-400">' . e((string) $s['from']) . ' ~ ' . e((string) $s['to']) . '</td>'
        . '<td class="px-3 py-2 text-right"><form method="post" action="/admin/sync" class="inline"><input type="hidden" name="_csrf" value="' . csrf_token() . '">'
        . '<input type="hidden" name="action" value="sync_shard"><input type="hidden" name="shard" value="' . e((string) $s['id']) . '">'
        . '<button class="btn-ghost">导入</button></form></td></tr>';
}
$logRows = '';
foreach ((array) ($logs ?? []) as $l) {
    $logRows .= '<tr class="border-b border-neutral-100 last:border-0">'
        . '<td class="px-3 py-2 text-xs text-neutral-600">' . e((string) $l['kind']) . '</td>'
        . '<td class="px-3 py-2 text-xs ' . ($l['ok'] ? 'text-emerald-600' : 'text-rose-600') . '">' . ($l['ok'] ? '成功' : '失败') . '</td>'
        . '<td class="px-3 py-2 text-[11px] text-neutral-400">' . e((string) $l['message']) . '</td>'
        . '<td class="px-3 py-2 font-mono text-[11px] text-neutral-400">' . e(substr((string) $l['created_at'], 0, 16)) . '</td></tr>';
}
?>
<section class="mb-5 rounded-lg bg-white p-5 shadow-sm">
  <div class="flex flex-wrap items-start justify-between gap-3">
    <div class="min-w-0">
      <h2 class="text-sm font-semibold">自动同步（增量）</h2>
      <p class="mt-1 text-xs leading-relaxed text-neutral-500">
        线上靠 cron 每 30 分钟跑一次 <code class="rounded bg-neutral-100 px-1">php think sync auto</code>：
        先读 index.json 比对，只下载变化的热文件与分片，内容一致的条目不重写库。
      </p>
      <p class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-neutral-400">
        <span>上次同步 <span class="text-neutral-600"><?= $state ?></span></span>
        <span>数据版本 <span class="font-mono text-neutral-600"><?= $dataVersion !== '' ? e(substr($dataVersion, 0, 16)) : '—' ?></span></span>
        <span>库内 <span class="tabular-nums text-neutral-600"><?= number_format((int) $dbTotal) ?></span> 条</span>
      </p>
      <p class="mt-2 text-[11px] text-neutral-400">建议 cron：<code class="rounded bg-neutral-50 px-1 ring-1 ring-neutral-200">15,45 * * * * php /path/to/web2/think sync auto</code></p>
    </div>
    <form method="post" action="/admin/sync" class="shrink-0"><input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="sync_auto">
      <button class="btn" type="submit">立即同步</button>
      <p class="mt-1 text-[10px] text-neutral-400">热文件 + 最多 2 个分片</p></form>
  </div>
</section>
<div class="grid gap-5 lg:grid-cols-2">
  <section class="rounded-lg bg-white p-5 shadow-sm">
    <h2 class="text-sm font-semibold">仓库导入</h2>
    <p class="mt-1 text-xs text-neutral-500">从数据仓库拉热文件，覆盖最近 90 天。
      <?= $indexErr !== '' ? '<span class="ml-1 text-rose-600">' . e($indexErr) . '</span>' : '' ?></p>
    <form method="post" action="/admin/sync" class="mt-3"><input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="sync_hot">
      <button class="btn" type="submit">同步热文件</button></form>
    <h3 class="mb-2 mt-5 text-[11px] uppercase tracking-wide text-neutral-400">历史分片</h3>
    <div class="max-h-64 overflow-auto rounded-lg ring-1 ring-neutral-100"><table class="w-full text-left">
      <?= $shardRows !== '' ? $shardRows : '<tr><td class="px-3 py-6 text-center text-xs text-neutral-400">没有拿到分片清单</td></tr>' ?>
    </table></div>
  </section>
  <section class="rounded-lg bg-white p-5 shadow-sm">
    <h2 class="text-sm font-semibold">本地采集</h2>
    <p class="mt-1 text-xs text-neutral-500">直接抓 t.me/s 网页预览，兜底用。</p>
    <form method="post" action="/admin/sync" class="mt-3 space-y-3"><input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="crawl">
      <div><label class="mb-1 block text-[11px] text-neutral-500">频道（逗号分隔）</label>
        <input class="input" name="channels" value="<?= e($crawlChannels) ?>"></div>
      <div><label class="mb-1 block text-[11px] text-neutral-500">每频道翻页</label>
        <input class="input w-24" name="pages" type="number" value="1" min="1" max="10"></div>
      <button class="btn" type="submit">开始采集</button></form>
    <h3 class="mb-2 mt-5 text-[11px] uppercase tracking-wide text-neutral-400">触发云端</h3>
    <?php if ($ghConfigured): ?>
    <form method="post" action="/admin/sync" class="flex items-center gap-2"><input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="trigger">
      <select class="input" name="workflow"><option value="collect">collect 增量</option>
        <option value="backfill">backfill 深挖</option><option value="mtproto">mtproto 追新</option></select>
      <button class="btn shrink-0" type="submit">触发</button></form>
    <?php else: ?><p class="text-xs text-neutral-400">未配置 github.token，无法从后台触发</p><?php endif; ?>
  </section>
</div>
<section class="mt-5 rounded-lg bg-white p-5 shadow-sm">
  <h2 class="mb-3 text-sm font-semibold">最近日志</h2><table class="w-full text-left">
  <?= $logRows !== '' ? $logRows : '<tr><td class="py-6 text-center text-xs text-neutral-400">暂无</td></tr>' ?></table>
</section>
