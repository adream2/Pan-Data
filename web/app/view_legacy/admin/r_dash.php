<?php
/** 概览：口径 KPI + v3 流量 + 类型/平台分布。变量：$todayNew $weekNew $todaySearch $todayClick $todayPv $openReports $stats $byType $byProvider */
$s = $stats ?? [];
?>
<div class="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
  <div class="kpi"><div class="text-2xl font-semibold tabular-nums"><?= number_format((int) ($s['total'] ?? 0)) ?></div><div class="mt-0.5 text-xs text-neutral-400">资源总数</div></div>
  <div class="kpi"><div class="text-2xl font-semibold tabular-nums"><?= number_format((int) $todayNew) ?></div><div class="mt-0.5 text-xs text-neutral-400">今日入库 · 近 7 日 <?= number_format((int) $weekNew) ?></div></div>
  <div class="kpi"><div class="text-2xl font-semibold tabular-nums"><?= number_format((int) $todaySearch) ?></div><div class="mt-0.5 text-xs text-neutral-400">今日搜索</div></div>
  <div class="kpi"><div class="text-2xl font-semibold tabular-nums"><?= number_format((int) $todayClick) ?></div><div class="mt-0.5 text-xs text-neutral-400">今日详情点击</div></div>
  <div class="kpi"><div class="text-2xl font-semibold tabular-nums"><?= number_format((int) $todayPv) ?></div><div class="mt-0.5 text-xs text-neutral-400">今日真人 PV</div></div>
  <div class="kpi"><div class="text-2xl font-semibold tabular-nums"><?= number_format($openReports) ?></div><div class="mt-0.5 text-xs text-neutral-400">待处理举报</div></div>
  <div class="kpi"><div class="text-2xl font-semibold tabular-nums"><?= number_format((int) ($s['pending'] ?? 0)) ?></div><div class="mt-0.5 text-xs text-neutral-400">待审投稿</div></div>
  <div class="kpi"><div class="text-2xl font-semibold tabular-nums"><?= number_format((int) ($s['valid'] ?? 0)) ?></div><div class="mt-0.5 text-xs text-neutral-400">链接有效</div></div>
</div>
<div class="grid items-start gap-5 lg:grid-cols-2">
  <section class="rounded-lg bg-white p-5 shadow-sm"><h2 class="mb-2 text-sm font-semibold">按类型</h2>
    <table class="w-full">
      <?php foreach (($byType ?? []) as $t): ?>
      <tr class="border-b border-gray-100 last:border-0"><td class="py-2 text-xs text-gray-600"><?= e(ui_type_name((string) $t['type'])) ?></td>
      <td class="py-2 text-right text-xs tabular-nums text-gray-500"><?= number_format((int) $t['c']) ?></td></tr>
      <?php endforeach; ?>
    </table>
  </section>
  <section class="rounded-lg bg-white p-5 shadow-sm"><h2 class="mb-2 text-sm font-semibold">按平台</h2>
    <table class="w-full">
      <?php foreach (($byProvider ?? []) as $p): ?>
      <tr class="border-b border-gray-100 last:border-0"><td class="py-2 text-xs text-gray-600"><span class="inline-flex items-center gap-1.5"><i class="dot" style="background:<?= e(ui_provider_color((string) $p['provider'])) ?>"></i><?= e(ui_provider_name((string) $p['provider'])) ?></span></td>
      <td class="py-2 text-right text-xs tabular-nums text-gray-500"><?= number_format((int) $p['c']) ?></td></tr>
      <?php endforeach; ?>
    </table>
  </section>
</div>
