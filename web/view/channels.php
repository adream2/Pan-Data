<?php /** @var array $channels */ ?>
<h1 class="mb-2 text-2xl font-bold">频道导航</h1>
<p class="mb-6 text-sm text-slate-500">按来源频道聚合，共 <?= count($channels) ?> 个频道</p>
<div class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-5">
    <?php foreach ($channels as $c): ?>
    <a href="/channel/<?= e($c['k']) ?>" class="rounded-xl border border-slate-200 bg-white px-4 py-4 text-center hover:border-blue-400">
        <div class="truncate text-sm font-medium text-slate-800"><?= e($c['k']) ?></div>
        <div class="mt-1 text-xs text-slate-400"><?= (int) $c['c'] ?> 条</div>
    </a>
    <?php endforeach; ?>
</div>
