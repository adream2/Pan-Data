<?php
/** @var array $cards @var array $trend @var array $detailTrend @var array $funnel @var array $topKeywords */
$max = 1;
foreach ($trend as $r) $max = max($max, (int) $r['c']);
foreach ($detailTrend as $r) $max = max($max, (int) $r['c']);
$days = [];
for ($i = 6; $i >= 0; $i--) $days[] = gmdate('m-d', time() - $i * 86400);
$map = [];
foreach ($trend as $r) $map[$r['day']][] = (int) $r['c'];
foreach ($detailTrend as $r) $map[$r['day']][] = (int) $r['c'];
?>
<div class="grid grid-cols-2 gap-4 md:grid-cols-4">
    <?php foreach ($cards as $label => $value): ?>
        <div class="rounded-lg border border-slate-200 bg-white p-4">
            <div class="text-xs text-slate-500"><?= e($label) ?></div>
            <div class="mt-1 text-2xl font-semibold text-slate-900"><?= number_format((int) $value) ?></div>
        </div>
    <?php endforeach; ?>
</div>

<div class="mt-6 grid gap-6 lg:grid-cols-2">
    <section class="rounded-lg border border-slate-200 bg-white p-5">
        <h2 class="text-sm font-semibold">近 7 天趋势</h2>
        <div class="mt-5 flex h-40 items-end gap-3">
            <?php for ($i = 6; $i >= 0; $i--): $d = gmdate('Y-m-d', time() - $i * 86400); $v = $map[$d][0] ?? 0; $v2 = $map[$d][1] ?? 0; ?>
                <div class="flex flex-1 flex-col items-center gap-1">
                    <div class="flex h-32 w-full items-end gap-0.5">
                        <div class="flex-1 rounded-t bg-blue-500" style="height:<?= max(2, (int) round($v / $max * 100)) ?>%" title="搜索 <?= $v ?>"></div>
                        <div class="flex-1 rounded-t bg-emerald-400" style="height:<?= max(2, (int) round($v2 / $max * 100)) ?>%" title="详情 <?= $v2 ?>"></div>
                    </div>
                    <span class="text-[10px] text-slate-400"><?= e(substr($d, 5)) ?></span>
                </div>
            <?php endfor; ?>
        </div>
        <div class="mt-3 flex gap-4 text-xs text-slate-500">
            <span><i class="mr-1 inline-block h-2 w-2 rounded bg-blue-500"></i>搜索</span>
            <span><i class="mr-1 inline-block h-2 w-2 rounded bg-emerald-400"></i>详情访问</span>
        </div>
    </section>

    <section class="rounded-lg border border-slate-200 bg-white p-5">
        <h2 class="text-sm font-semibold">转化漏斗（近 7 天）</h2>
        <div class="mt-4 space-y-3">
            <?php
            $labels = ['search' => '搜索', 'detail' => '详情页', 'success' => '生成拉新链接', 'share' => '点击分享链接'];
            $fmax = max(1, ...array_values($funnel));
            foreach ($labels as $k => $label): $v = (int) ($funnel[$k] ?? 0); ?>
                <div>
                    <div class="flex justify-between text-xs text-slate-500"><span><?= e($label) ?></span><span><?= $v ?></span></div>
                    <div class="mt-1 h-2 rounded-full bg-slate-100"><div class="h-2 rounded-full bg-blue-500" style="width:<?= (int) round($v / $fmax * 100) ?>%"></div></div>
                </div>
            <?php endforeach; ?>
        </div>
        <p class="mt-4 text-xs text-slate-400">无感拉新：用户无需操作，worker 自动生成链接并替换详情页主链接；「点击分享链接」即计入拉新。</p>
    </section>
</div>

<section class="mt-6 rounded-lg border border-slate-200 bg-white p-5">
    <h2 class="text-sm font-semibold">热门搜索（近 7 天）</h2>
    <?php if ($topKeywords === []): ?>
        <p class="mt-3 text-sm text-slate-400">暂无数据</p>
    <?php else: ?>
        <div class="mt-4 flex flex-wrap gap-2">
            <?php foreach ($topKeywords as $r): ?>
                <span class="rounded-full bg-slate-100 px-3 py-1 text-sm text-slate-700"><?= e($r['k']) ?> <span class="text-slate-400"><?= (int) $r['c'] ?></span></span>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
