<?php
/**
 * 后台外壳（复刻原版 admin.php 深色侧栏布局）。
 * 可用变量：$content $pageLabel $adminName $flash $pendingCount $openReports
 */
$adminName = $adminName ?? 'admin';
$pendingCount = (int) ($pendingCount ?? 0);
$openReports = (int) ($openReports ?? 0);
$navItems = [
    '概览'      => '/admin',
    '数据分析'  => '/admin/analytics',
    '投稿审核'  => '/admin/submissions',
    '资源管理'  => '/admin/resources',
    '举报处理'  => '/admin/reports',
    '批量录入'  => '/admin/bulk',
    '同步与采集' => '/admin/sync',
    '拉新任务'  => '/admin/promo',
    '网盘账号'  => '/admin/accounts',
    '设置'      => '/admin/settings',
];
$nav = '';
foreach ($navItems as $label => $href) {
    $on = $label === $pageLabel ? ' admin-nav-active' : '';
    $dot = '';
    if ($label === '投稿审核' && $pendingCount > 0) {
        $dot = ' <span class="ml-auto rounded-full bg-rose-500 px-1.5 py-0.5 text-[10px] font-medium text-white">' . $pendingCount . '</span>';
    }
    if ($label === '举报处理' && $openReports > 0) {
        $dot = ' <span class="ml-auto rounded-full bg-rose-500 px-1.5 py-0.5 text-[10px] font-medium text-white">' . $openReports . '</span>';
    }
    $nav .= '<a class="admin-nav-link' . $on . '" href="' . $href . '">' . e($label) . $dot . '</a>';
}
$flashHtml = !empty($flash)
    ? '<div class="mb-5 rounded-lg px-4 py-3 text-sm ' . ($flash['type'] === 'err'
        ? 'bg-rose-50 text-rose-700 ring-1 ring-rose-200'
        : 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200') . '">' . e((string) $flash['msg']) . '</div>'
    : '';
?>
<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($pageLabel) ?> · 盘搜后台</title><meta name="robots" content="noindex,nofollow">
<link rel="stylesheet" href="/assets/app.css?v=2">
</head>
<body class="min-h-screen bg-gray-50 text-gray-800">
<div class="flex min-h-screen">
  <aside class="hidden w-56 shrink-0 flex-col bg-slate-800 px-3 py-5 sm:flex">
    <a href="/" class="mb-6 flex items-center gap-2 px-2" title="返回前台">
      <span class="grid size-8 place-items-center rounded-lg bg-blue-600 text-sm font-semibold text-white">盘</span>
      <span><span class="block text-[13px] font-semibold leading-4 text-white">盘搜</span>
      <span class="block text-[10px] text-slate-400">管理后台</span></span>
    </a>
    <nav class="flex flex-col gap-0.5"><?= $nav ?></nav>
    <div class="mt-auto flex items-center justify-between border-t border-white/10 px-2 pt-3 text-xs text-slate-400">
      <span><?= e($adminName) ?></span>
      <a class="transition hover:text-white" href="/admin/logout">退出</a>
    </div>
  </aside>
  <main class="min-w-0 flex-1 px-4 py-6 sm:px-8">
    <div class="mb-4 flex gap-1 overflow-x-auto rounded-lg bg-slate-800 p-1.5 sm:hidden"><?= $nav ?></div>
    <div class="mb-5 flex items-center justify-between">
      <h1 class="text-lg font-semibold tracking-tight text-gray-900"><?= e($pageLabel) ?></h1>
      <a href="/" class="text-xs text-gray-400 transition hover:text-blue-600">查看前台 →</a>
    </div>
    <?= $flashHtml . $content ?>
  </main>
</div>
<script src="https://cdn.bootcdn.net/ajax/libs/jquery/3.7.1/jquery.min.js" integrity="sha384-1H217gwSVyLSIfaLxHbE7dRb3v4mYCKbpQvzx0cegeju1MVsGrX5xXxAvs/HgeFs" crossorigin="anonymous"></script>
<script>typeof jQuery === 'undefined' && document.write('<script src="\/assets\/fallback\/jquery.min.js"><\/script>');</script>
</body></html>
