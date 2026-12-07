<?php
/** @var string $tab @var int $days @var array $tabs @var array $keywords @var array $zeroKeywords @var array $details @var array $referrers @var array $accounts @var array $funnel @var array $limits @var array $counters */
$max = 1;
foreach ([$trendSearch, $trendDetail, $trendClick] as $series) foreach ($series as $r) $max = max($max, (int) $r['c']);
$seriesMap = [];
foreach (['search' => $trendSearch, 'detail' => $trendDetail, 'click' => $trendClick] as $k => $series) {
    foreach ($series as $r) $seriesMap[$r['day']][$k] = (int) $r['c'];
}
$colors = ['search' => 'bg-blue-500', 'detail' => 'bg-emerald-400', 'click' => 'bg-amber-400'];
$labels = ['search' => '搜索', 'detail' => '详情', 'click' => '点击链接'];
?>
<div class="mb-4 flex flex-wrap items-center gap-2 text-sm">
    <?php foreach ($tabs as $k => $label): ?>
        <a href="/admin/analytics?tab=<?= e($k) ?>&days=<?= $days ?>" class="rounded px-3 py-1.5 <?= $tab === $k ? 'bg-blue-600 text-white' : 'border border-slate-300 bg-white text-slate-600' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
    <span class="ml-auto flex items-center gap-2 text-slate-500">
        天数
        <select id="daysSel" class="rounded border border-slate-300 px-2 py-1">
            <?php foreach ([7, 14, 30, 90] as $d): ?><option value="<?= $d ?>" <?= $days === $d ? 'selected' : '' ?>><?= $d ?> 天</option><?php endforeach; ?>
        </select>
        <a href="/admin/analytics/export?type=<?= e($tab === 'content' ? 'detail' : 'keyword') ?>&days=<?= $days ?>" class="rounded border border-slate-300 bg-white px-3 py-1">导出 CSV</a>
    </span>
</div>

<?php if ($tab === 'traffic' || $tab === 'funnel'): ?>
    <section class="rounded-lg border border-slate-200 bg-white p-5">
        <h2 class="text-sm font-semibold">访问趋势</h2>
        <div class="mt-5 flex h-48 items-end gap-2">
            <?php for ($i = $days - 1; $i >= 0 && $i >= $days - 30; $i--): $d = gmdate('Y-m-d', time() - $i * 86400); ?>
                <div class="flex flex-1 flex-col items-center gap-1">
                    <div class="flex h-36 w-full items-end justify-center gap-0.5">
                        <?php foreach ($colors as $k => $c): $v = $seriesMap[$d][$k] ?? 0; ?>
                            <div class="w-1/3 rounded-t <?= $c ?>" style="height:<?= max(1, (int) round($v / $max * 100)) ?>%" title="<?= e($labels[$k]) ?> <?= $v ?>"></div>
                        <?php endforeach; ?>
                    </div>
                    <span class="text-[9px] text-slate-400"><?= e(substr($d, 5)) ?></span>
                </div>
            <?php endfor; ?>
        </div>
        <div class="mt-3 flex gap-4 text-xs text-slate-500">
            <?php foreach ($colors as $k => $c): ?><span><i class="mr-1 inline-block h-2 w-2 rounded <?= $c ?>"></i><?= e($labels[$k]) ?></span><?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<?php if ($tab === 'funnel'): ?>
    <section class="mt-6 rounded-lg border border-slate-200 bg-white p-5">
        <h2 class="text-sm font-semibold">转化漏斗</h2>
        <div class="mt-4 space-y-3">
            <?php
            $fLabels = ['search' => '搜索', 'detail' => '详情页', 'success' => '生成拉新链接', 'share' => '点击分享链接'];
            $fmax = max(1, ...array_values($funnel));
            foreach ($fLabels as $k => $label): $v = (int) ($funnel[$k] ?? 0); ?>
                <div>
                    <div class="flex justify-between text-xs text-slate-500"><span><?= e($label) ?></span><span><?= $v ?></span></div>
                    <div class="mt-1 h-3 rounded-full bg-slate-100"><div class="h-3 rounded-full bg-blue-500" style="width:<?= (int) round($v / $fmax * 100) ?>%"></div></div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<?php if ($tab === 'search'): ?>
    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <section class="rounded-lg border border-slate-200 bg-white p-5">
            <h2 class="text-sm font-semibold">近 <?= $days ?> 天搜索排行 Top 20</h2>
            <?php if ($keywords === []): ?><p class="mt-3 text-sm text-slate-400">暂无数据</p><?php else: ?>
            <ol class="mt-3 divide-y divide-slate-100 text-sm">
                <?php foreach ($keywords as $i => $r): ?>
                    <li class="flex justify-between py-2"><span><span class="mr-2 text-slate-400"><?= $i + 1 ?></span><?= e($r['k']) ?></span><span class="text-slate-500"><?= (int) $r['c'] ?></span></li>
                <?php endforeach; ?>
            </ol><?php endif; ?>
        </section>
        <section class="rounded-lg border border-slate-200 bg-white p-5">
            <h2 class="text-sm font-semibold">零结果词</h2>
            <?php if ($zeroKeywords === []): ?><p class="mt-3 text-sm text-slate-400">暂无数据</p><?php else: ?>
            <ol class="mt-3 divide-y divide-slate-100 text-sm">
                <?php foreach ($zeroKeywords as $r): ?><li class="flex justify-between py-2"><span><?= e($r['k']) ?></span><span class="text-slate-500"><?= (int) $r['c'] ?> 次</span></li><?php endforeach; ?>
            </ol><?php endif; ?>
            <p class="mt-3 text-xs text-slate-400">零结果词反映内容缺口，可用于指导采集方向。</p>
        </section>
    </div>
<?php endif; ?>

<?php if ($tab === 'content'): ?>
    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <section class="rounded-lg border border-slate-200 bg-white p-5">
            <h2 class="text-sm font-semibold">详情页访问 Top 20</h2>
            <?php if ($details === []): ?><p class="mt-3 text-sm text-slate-400">暂无数据</p><?php else: ?>
            <ol class="mt-3 divide-y divide-slate-100 text-sm">
                <?php foreach ($details as $i => $r): ?>
                    <li class="flex items-center justify-between gap-2 py-2">
                        <span class="truncate"><span class="mr-2 text-slate-400"><?= $i + 1 ?></span><a href="/s/<?= e($r['id']) ?>" target="_blank" class="hover:text-blue-600"><?= e($r['title'] ?: $r['id']) ?></a></span>
                        <span class="shrink-0 text-slate-500"><?= (int) $r['c'] ?></span>
                    </li>
                <?php endforeach; ?>
            </ol><?php endif; ?>
        </section>
        <section class="rounded-lg border border-slate-200 bg-white p-5">
            <h2 class="text-sm font-semibold">来源频道</h2>
            <?php if ($referrers === []): ?><p class="mt-3 text-sm text-slate-400">暂无数据</p><?php else: ?>
            <ol class="mt-3 divide-y divide-slate-100 text-sm">
                <?php foreach ($referrers as $r): ?><li class="flex justify-between py-2"><span><?= e($r['k']) ?></span><span class="text-slate-500"><?= (int) $r['c'] ?></span></li><?php endforeach; ?>
            </ol><?php endif; ?>
        </section>
    </div>
<?php endif; ?>

<?php if ($tab === 'health'): ?>
    <section class="mt-6 rounded-lg border border-slate-200 bg-white p-5">
        <h2 class="text-sm font-semibold">网盘账号健康度</h2>
        <?php if ($accounts === []): ?><p class="mt-3 text-sm text-slate-400">暂无账号，P4 接入 OAuth 后显示</p><?php else: ?>
        <div class="mt-3 overflow-x-auto"><table class="w-full text-left text-sm">
            <thead class="bg-slate-50 text-xs text-slate-500"><tr><th class="px-3 py-2">账号</th><th class="px-3 py-2">权重</th><th class="px-3 py-2">今日/上限</th><th class="px-3 py-2">状态</th><th class="px-3 py-2">成功/失败</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($accounts as $a): ?>
                    <tr><td class="px-3 py-2"><?= e($a['label']) ?></td><td class="px-3 py-2"><?= (int) $a['weight'] ?></td><td class="px-3 py-2"><?= (int) $a['used_today'] ?> / <?= (int) $a['daily_limit'] ?></td><td class="px-3 py-2"><?= e($a['status']) ?></td><td class="px-3 py-2"><?= (int) $a['ok'] ?> / <?= (int) $a['bad'] ?></td></tr>
                <?php endforeach; ?>
            </tbody>
        </table></div><?php endif; ?>
    </section>
    <div class="mt-6 grid gap-6 md:grid-cols-2">
        <section class="rounded-lg border border-slate-200 bg-white p-5">
            <h2 class="text-sm font-semibold">投稿处理</h2>
            <div class="mt-3 space-y-1 text-sm">
                <?php foreach (($submitStats ?? []) as $r): ?><div class="flex justify-between"><span><?= e($r['status']) ?></span><span><?= (int) $r['c'] ?></span></div><?php endforeach; ?>
                <?php if (($submitStats ?? []) === []): ?><p class="text-slate-400">暂无数据</p><?php endif; ?>
            </div>
        </section>
        <section class="rounded-lg border border-slate-200 bg-white p-5">
            <h2 class="text-sm font-semibold">反馈处理</h2>
            <div class="mt-3 space-y-1 text-sm">
                <?php foreach (($feedbackStats ?? []) as $r): ?><div class="flex justify-between"><span><?= e($r['status']) ?></span><span><?= (int) $r['c'] ?></span></div><?php endforeach; ?>
                <?php if (($feedbackStats ?? []) === []): ?><p class="text-slate-400">暂无数据</p><?php endif; ?>
            </div>
        </section>
    </div>
<?php endif; ?>

<?php if ($tab === 'limit'): ?>
    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <section class="rounded-lg border border-slate-200 bg-white p-5">
            <h2 class="text-sm font-semibold">当前阈值</h2>
            <div class="mt-3 divide-y divide-slate-100 text-sm">
                <?php foreach (($limits ?? []) as $r): ?><div class="flex justify-between py-2"><span><?= e($r['grp'] . '.' . $r['key']) ?></span><span class="font-medium"><?= e($r['value']) ?></span></div><?php endforeach; ?>
            </div>
            <a href="/admin/limit" class="mt-3 inline-block text-sm text-blue-600">修改频次配置 →</a>
        </section>
        <section class="rounded-lg border border-slate-200 bg-white p-5">
            <h2 class="text-sm font-semibold">近 7 天计数</h2>
            <?php if (($counters ?? []) === []): ?><p class="mt-3 text-sm text-slate-400">暂无数据</p><?php else: ?>
            <div class="mt-3 divide-y divide-slate-100 text-sm">
                <?php foreach ($counters as $r): ?><div class="flex justify-between py-2"><span><?= e($r['scope'] . '/' . $r['action']) ?></span><span><?= (int) $r['c'] ?></span></div><?php endforeach; ?>
            </div><?php endif; ?>
        </section>
    </div>
<?php endif; ?>

<script>
document.getElementById('daysSel').addEventListener('change', function (e) {
  location.href = '/admin/analytics?tab=<?= e($tab) ?>&days=' + e.target.value;
});
</script>
