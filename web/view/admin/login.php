<?php
/** @var string $csrf @var string $error */
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>管理后台登录</title>
    <meta name="robots" content="noindex,nofollow">
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="stylesheet" href="/assets/app.css">
</head>
<body class="flex min-h-screen items-center justify-center bg-slate-100 px-4">
    <form method="post" action="/admin/login/do" class="w-full max-w-sm rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <h1 class="text-xl font-semibold text-slate-900">管理后台</h1>
        <p class="mt-1 text-sm text-slate-500">请输入管理员账号密码</p>
        <?php if ($error !== ''): ?>
            <div class="mt-4 rounded bg-rose-50 px-3 py-2 text-sm text-rose-700"><?= e($error) ?></div>
        <?php endif; ?>
        <label class="mt-5 block text-sm font-medium text-slate-700">账号
            <input type="text" name="username" autocomplete="username" required class="mt-1 w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-blue-500">
        </label>
        <label class="mt-4 block text-sm font-medium text-slate-700">密码
            <input type="password" name="password" autocomplete="current-password" required class="mt-1 w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-blue-500">
        </label>
        <button type="submit" class="mt-6 w-full rounded bg-slate-900 py-2 text-sm font-medium text-white hover:bg-slate-800">登录</button>
        <div class="mt-4 text-center"><a href="/" class="text-xs text-slate-400 hover:text-blue-600">返回首页</a></div>
    </form>
</body>
</html>
