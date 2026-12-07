<?php
/** 数据分析五页签（新增模块，原版视觉语言）。变量：$tab $tabs $days + 各页签数据 */
?>
<div class="mb-4 flex flex-wrap gap-1.5">
  <?php foreach ($tabs as $tk => $label): ?>
  <a class="pill <?= $tab === $tk ? 'pill-active' : '' ?>" href="/admin/analytics?tab=<?= e($tk) ?>&days=<?= (int) $days ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</div>
<div class="mb-4 flex flex-wrap items-center gap-1.5">
  <a class="pager-link <?= $days === 7 ? 'pager-active' : '' ?>" href="/admin/analytics?tab=<?= e($tab) ?>&days=7">7 天</a>
  <a class="pager-link <?= $days === 30 ? 'pager-active' : '' ?>" href="/admin/analytics?tab=<?= e($tab) ?>&days=30">30 天</a>
  <a class="pager-link <?= $days === 90 ? 'pager-active' : '' ?>" href="/admin/analytics?tab=<?= e($tab) ?>&days=90">90 天</a>
  <?php if ($tab === 'search'): ?><a class="btn-ghost ml-auto" href="/admin/analytics/export?days=<?= (int) $days ?>">导出 CSV</a><?php endif; ?>
</div>

<?php if ($tab === 'traffic'): ?>
<div class="panel mb-5"><div id="chartPvUv" style="height:320px" class="p-2"></div></div>
<div class="grid items-start gap-5 lg:grid-cols-2">
  <div class="panel"><div id="chartUa" style="height:280px" class="p-2"></div></div>
  <section class="rounded-lg bg-white p-5 shadow-sm">
    <h2 class="mb-3 text-sm font-semibold">来源域 Top（仅真人）</h2>
    <table class="admin-table w-full"><tbody>
      <?php foreach (($referrers ?? []) as $r): ?>
      <tr><td class="text-blue-600"><?= e((string) $r['host']) ?></td><td class="text-right tabular-nums"><?= number_format((int) $r['c']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (empty($referrers)): ?><tr><td class="py-6 text-center text-xs text-neutral-400">暂无来源数据</td></tr><?php endif; ?>
    </tbody></table>
  </section>
</div>
<?php endif; ?>

<?php if ($tab === 'search'): ?>
<div class="grid items-start gap-5 lg:grid-cols-2">
  <section class="overflow-hidden rounded-lg bg-white shadow-sm">
    <div class="bg-slate-800 px-4 py-2.5 text-[11px] uppercase tracking-wide text-white">热搜 Top 20</div>
    <table class="admin-table w-full"><tbody>
      <?php foreach (($hot ?? []) as $h): ?>
      <tr><td><?= e((string) $h['q']) ?></td><td class="text-right tabular-nums"><?= number_format((int) $h['c']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (empty($hot)): ?><tr><td class="py-6 text-center text-xs text-neutral-400">暂无</td></tr><?php endif; ?>
    </tbody></table>
  </section>
  <section class="overflow-hidden rounded-lg bg-white shadow-sm">
    <div class="bg-slate-800 px-4 py-2.5 text-[11px] uppercase tracking-wide text-white">零结果词 Top 20（选题扩容依据）</div>
    <table class="admin-table w-full"><tbody>
      <?php foreach (($zero ?? []) as $z): ?>
      <tr><td><?= e((string) $z['q']) ?></td><td class="text-right tabular-nums"><?= (int) $z['z'] ?></td></tr>
      <?php endforeach; ?>
      <?php if (empty($zero)): ?><tr><td class="py-6 text-center text-xs text-neutral-400">暂无</td></tr><?php endif; ?>
    </tbody></table>
  </section>
</div>
<div class="mt-5 flex flex-wrap gap-4 rounded-lg bg-white p-4 text-xs text-neutral-600 shadow-sm">
  <span>总搜索 <strong class="text-neutral-900"><?= number_format((int) ($searches ?? 0)) ?></strong> 次</span>
  <span>详情点击 <strong class="text-neutral-900"><?= number_format((int) ($clicks ?? 0)) ?></strong> 次</span>
  <span>搜索→点击转化率 <strong class="text-blue-600"><?= e((string) ($ctr ?? 0)) ?>%</strong>（搜了没点 = 白搜）</span>
  <span>同义词触发率 <strong class="text-blue-600"><?= e((string) ($synRate ?? 0)) ?>%</strong></span>
</div>
<?php endif; ?>

<?php if ($tab === 'content'): ?>
<div class="grid items-start gap-5 lg:grid-cols-2">
  <?php foreach ([['类型分布与失效率', $byType, 'type'], ['平台分布与失效率', $byProvider, 'provider']] as [$head, $rows, $key]): ?>
  <section class="overflow-hidden rounded-lg bg-white shadow-sm">
    <div class="bg-slate-800 px-4 py-2.5 text-[11px] uppercase tracking-wide text-white"><?= e($head) ?></div>
    <table class="admin-table w-full">
      <thead><tr><th>项目</th><th>数量</th><th>失效</th><th>失效率</th></tr></thead><tbody>
      <?php foreach (($rows ?? []) as $r): $name = $key === 'type' ? ui_type_name((string) $r[$key]) : ui_provider_name((string) $r[$key]); ?>
      <tr><td><?= e($name) ?></td><td class="tabular-nums"><?= number_format((int) $r['c']) ?></td>
        <td class="tabular-nums"><?= number_format((int) $r['bad']) ?></td>
        <td class="tabular-nums"><?= $r['c'] > 0 ? round($r['bad'] / $r['c'] * 100, 1) : 0 ?>%</td></tr>
      <?php endforeach; ?>
      </tbody></table>
  </section>
  <?php endforeach; ?>
</div>
<section class="mt-5 overflow-hidden rounded-lg bg-white shadow-sm">
  <div class="bg-slate-800 px-4 py-2.5 text-[11px] uppercase tracking-wide text-white">频道产出榜 Top 15（哪个频道在凉）</div>
  <table class="admin-table w-full"><tbody>
    <?php foreach (($channels ?? []) as $c): ?>
    <tr><td><a class="text-blue-600 hover:underline" href="/c/<?= e((string) $c['channel']) ?>" target="_blank">@<?= e((string) $c['channel']) ?></a></td>
      <td class="tabular-nums"><?= number_format((int) $c['c']) ?></td>
      <td class="text-[11px] text-neutral-400"><?= e(ui_rel_time((string) $c['latest'])) ?></td></tr>
    <?php endforeach; ?>
  </tbody></table>
</section>
<p class="mt-2 text-xs text-neutral-400">自动换源累计 <?= (int) ($switchCount ?? 0) ?> 次</p>
<?php endif; ?>

<?php if ($tab === 'funnel'): ?>
<div class="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
  <div class="kpi"><div class="text-2xl font-semibold tabular-nums"><?= number_format((int) $funnel['submitted']) ?></div><div class="mt-0.5 text-xs text-neutral-400">总投稿</div></div>
  <div class="kpi"><div class="text-2xl font-semibold tabular-nums"><?= number_format((int) $funnel['approved']) ?></div><div class="mt-0.5 text-xs text-neutral-400">已入库</div></div>
  <div class="kpi"><div class="text-2xl font-semibold tabular-nums"><?= number_format((int) $funnel['rejected']) ?></div><div class="mt-0.5 text-xs text-neutral-400">已拒绝</div></div>
  <div class="kpi"><div class="text-2xl font-semibold tabular-nums"><?= number_format((int) $funnel['reports']) ?></div><div class="mt-0.5 text-xs text-neutral-400">累计举报（待处理 <?= (int) $funnel['openReports'] ?>）</div></div>
</div>
<p class="text-xs text-neutral-400">投稿→入库通过率：<?= $funnel['submitted'] > 0 ? round($funnel['approved'] / $funnel['submitted'] * 100, 1) : 0 ?>%</p>
<?php endif; ?>

<?php if ($tab === 'health'): ?>
<div class="grid items-start gap-5 lg:grid-cols-2">
  <section class="rounded-lg bg-white p-5 shadow-sm">
    <h2 class="text-sm font-semibold">数据同步</h2>
    <p class="mt-2 text-xs text-neutral-500">上次同步：<strong class="text-neutral-700"><?= $lastRun !== '' ? e(ui_rel_time($lastRun) ?: $lastRun) : '从未' ?></strong></p>
    <p class="mt-1 text-xs text-neutral-500">数据版本：<code class="font-mono"><?= $dataVersion !== '' ? e(substr($dataVersion, 0, 16)) : '—' ?></code></p>
    <p class="mt-1 text-xs text-neutral-500">cron 示例：<code class="rounded bg-neutral-100 px-1">php think sync auto</code></p>
    <h3 class="mb-2 mt-5 text-[11px] uppercase tracking-wide text-neutral-400">每日备份（保留 14 份）</h3>
    <?php if (empty($backups)): ?><p class="text-xs text-neutral-400">还没有备份。cron 每日跑 <code class="rounded bg-neutral-100 px-1">php think backup:db</code>。</p>
    <?php else: ?><ul class="space-y-1 text-xs text-neutral-600">
      <?php foreach (array_slice(array_reverse($backups), 0, 5) as $b): ?>
      <li class="break-all"><?= e(basename((string) $b)) ?>（<?= round(filesize((string) $b) / 1048576, 1) ?> MB）</li>
      <?php endforeach; ?></ul><?php endif; ?>
  </section>
  <section class="rounded-lg bg-white p-5 shadow-sm">
    <h2 class="text-sm font-semibold">统计写入健康（掉单）</h2>
    <p class="mt-2 text-xs text-neutral-500">今日掉单次数：<strong class="<?= ($dropCount ?? 0) > 0 ? 'text-rose-600' : 'text-emerald-600' ?>"><?= (int) ($dropCount ?? 0) ?></strong></p>
    <p class="mt-1 break-all text-xs text-neutral-400">最近原因：<?= ($dropLast ?? '') !== '' ? e((string) $dropLast) : '—' ?></p>
    <h3 class="mb-2 mt-5 text-[11px] uppercase tracking-wide text-neutral-400">最近失败日志</h3>
    <table class="admin-table w-full"><tbody>
      <?php foreach (($recentErrors ?? []) as $e2): ?>
      <tr><td class="text-xs"><?= e((string) $e2['kind']) ?></td><td class="break-all text-[11px]"><?= e((string) $e2['message']) ?></td>
        <td class="font-mono text-[11px] text-neutral-400"><?= e(substr((string) $e2['created_at'], 0, 16)) ?></td></tr>
      <?php endforeach; ?>
      <?php if (empty($recentErrors)): ?><tr><td class="py-4 text-center text-xs text-neutral-400">没有失败记录</td></tr><?php endif; ?>
    </tbody></table>
  </section>
</div>
<?php endif; ?>

<?php if ($tab === 'traffic'): ?>
<script src="https://cdn.bootcdn.net/ajax/libs/echarts/5.6.0/echarts.min.js" integrity="sha384-pPi0zxBAoDu6+JXW/C68UZLvBUUtU+7zonhif43rqj7pxsGyqyqzcian2Rj37Rss" crossorigin="anonymous"></script>
<script>typeof echarts === 'undefined' && document.write('<script src="\/assets\/fallback\/echarts.min.js"><\/script>');</script>
<script>
const pv = <?= json_encode(array_column($series, 'pv')) ?>;
const uv = <?= json_encode(array_column($series, 'uv')) ?>;
const days = <?= json_encode(array_column($series, 'day')) ?>;
const ua = <?= json_encode(array_map(fn($r) => ['name' => ['human' => '真人', 'search_bot' => '搜索引擎', 'ai_bot' => 'AI 爬虫', 'other' => '其他'][$r['class']] ?? $r['class'], 'value' => (int) $r['c']], $uaShare)) ?>;
const chart = echarts.init(document.getElementById('chartPvUv'));
chart.setOption({
  tooltip: { trigger: 'axis' },
  legend: { data: ['真人 PV', 'UV'] },
  grid: { left: 44, right: 20, top: 40, bottom: 28 },
  xAxis: { type: 'category', data: days },
  yAxis: { type: 'value' },
  series: [
    { name: '真人 PV', type: 'line', data: pv, smooth: true, color: '#2563eb', areaStyle: { opacity: .08 } },
    { name: 'UV', type: 'line', data: uv, smooth: true, color: '#0ea5e9' }
  ]
});
const pie = echarts.init(document.getElementById('chartUa'));
pie.setOption({
  tooltip: { trigger: 'item' },
  series: [{ type: 'pie', radius: ['42%', '70%'], data: ua, color: ['#2563eb', '#0ea5e9', '#f59e0b', '#94a3b8'] }]
});
</script>
<?php endif; ?>
