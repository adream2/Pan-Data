<?php
/** 后台登录页（原版风格）。变量：$flash */
$f = $flash ?? null;
?>
<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>后台登录 · 盘搜</title><meta name="robots" content="noindex,nofollow">
<link rel="stylesheet" href="/assets/app.css?v=2">
</head>
<body class="grid min-h-screen place-items-center bg-gray-50 px-4 text-gray-800">
<div class="w-full max-w-xs">
  <div class="mb-5 flex items-center justify-center gap-2">
    <span class="grid size-8 place-items-center rounded-lg bg-blue-600 text-sm font-semibold text-white">盘</span>
    <span class="text-lg font-semibold">盘搜后台</span>
  </div>
  <?php if ($f): ?>
  <div class="mb-4 rounded-lg bg-rose-50 px-3.5 py-2.5 text-sm text-rose-700 ring-1 ring-rose-200"><?= e((string) $f['msg']) ?></div>
  <?php endif; ?>
  <form method="post" action="/admin/login" class="rounded-lg bg-white p-5 shadow-md">
    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
    <input class="input mb-3" name="username" placeholder="用户名" required autofocus>
    <input class="input mb-4" name="password" type="password" placeholder="密码" required>
    <button class="btn w-full" type="submit">登录</button>
  </form>
</div>
</body></html>
