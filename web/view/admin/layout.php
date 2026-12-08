<?php
/**
 * 后台 layout。独立侧边栏，不套用前台 SEO/注入槽位。
 * @var string $title
 * @var string $content
 * @var string $navKey
 * @var array  $admin
 * @var string $csrf
 * @var int    $pendingSubmit
 * @var int    $pendingFeedback
 */
$nav = [
    ['总览', [
        ['dash', '/admin', '控制台'],
        ['analytics', '/admin/analytics', '运营统计'],
    ]],
    ['内容', [
        ['resource', '/admin/resource', '资源管理'],
        ['submit', '/admin/submit', '投稿审核'],
        ['feedback', '/admin/feedback', '反馈处理'],
        ['sync', '/admin/sync', '数据同步'],
    ]],
    ['拉新', [
        ['account', '/admin/account', '网盘账号'],
        ['promo', '/admin/promo', '拉新任务'],
        ['transfer', '/admin/transfer', '转存记录'],
    ]],
    ['设置', [
        ['site', '/admin/site', '站点信息'],
        ['seo', '/admin/seo', 'SEO'],
        ['geo', '/admin/geo', 'GEO'],
        ['inject', '/admin/inject', '代码注入'],
        ['search', '/admin/search', '搜索设置'],
        ['review', '/admin/review', '审核规则'],
        ['promo_set', '/admin/promo-setting', '拉新策略'],
        ['source', '/admin/source', '数据源'],
        ['stats_set', '/admin/stats-setting', '统计口径'],
        ['limit', '/admin/limit', '频次控制'],
    ]],
    ['系统', [
        ['ops', '/admin/ops', '运维中心'],
        ['log', '/admin/log', '日志与管理'],
    ]],
];
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> - 管理后台</title>
    <meta name="robots" content="noindex,nofollow">
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="stylesheet" href="/assets/app.css">
</head>
<body class="min-h-screen bg-slate-100 text-slate-800">
<div class="flex min-h-screen">
    <aside class="hidden w-60 shrink-0 flex-col border-r border-slate-200 bg-white md:flex">
        <div class="border-b border-slate-100 px-5 py-4">
            <a href="/" class="text-lg font-semibold text-slate-900"><?= e(setting('site.site_name', '盘搜')) ?></a>
            <div class="mt-0.5 text-xs text-slate-400">管理后台</div>
        </div>
        <nav class="flex-1 overflow-y-auto px-3 py-4 text-sm">
            <?php foreach ($nav as $group): ?>
                <div class="mb-4">
                    <div class="mb-1 px-2 text-xs font-medium uppercase tracking-wide text-slate-400"><?= e($group[0]) ?></div>
                    <?php foreach ($group[1] as [$key, $url, $label]): ?>
                        <a href="<?= e($url) ?>" class="flex items-center justify-between rounded px-2 py-1.5 <?= $navKey === $key ? 'bg-blue-50 font-medium text-blue-700' : 'text-slate-600 hover:bg-slate-50' ?>">
                            <span><?= e($label) ?></span>
                            <?php if ($key === 'submit' && $pendingSubmit > 0): ?><span class="rounded-full bg-amber-100 px-1.5 text-xs text-amber-700"><?= $pendingSubmit ?></span><?php endif; ?>
                            <?php if ($key === 'feedback' && $pendingFeedback > 0): ?><span class="rounded-full bg-rose-100 px-1.5 text-xs text-rose-700"><?= $pendingFeedback ?></span><?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </nav>
        <div class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">
            <?= e($admin['username'] ?? '') ?>
            <a href="/admin/login/out" class="ml-2 text-slate-400 hover:text-rose-600">退出</a>
        </div>
    </aside>

    <div class="min-w-0 flex-1">
        <header class="flex items-center justify-between border-b border-slate-200 bg-white px-5 py-3">
            <h1 class="text-base font-semibold"><?= e($title) ?></h1>
            <div class="flex items-center gap-3">
                <?php if ($pendingSubmit + $pendingFeedback > 0): ?>
                    <span class="rounded bg-amber-50 px-2 py-1 text-xs text-amber-700">待处理 <?= $pendingSubmit + $pendingFeedback ?></span>
                <?php endif; ?>
                <a href="/" target="_blank" class="text-sm text-slate-500 hover:text-blue-600">查看前台</a>
            </div>
        </header>
        <main class="mx-auto max-w-6xl px-5 py-6">
            <?= $content ?>
        </main>
    </div>
</div>
<input type="hidden" id="csrf" value="<?= e($csrf) ?>">
<script>
window.CSRF = document.getElementById('csrf').value;
function post(url, data, cb, err) {
  fetch(url, {
    method: 'POST',
    headers: {'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest'},
    body: new URLSearchParams(Object.assign({csrf_token: window.CSRF}, data || {}))
  }).then(function (r) {
    return r.text().then(function (t) {
      var j;
      try { j = JSON.parse(t); }
      catch (e) {
        // 服务器返回 HTML 错误页（ThinkPHP 异常/超时/网关），先去掉 style/script 再剥标签。
        // 不去掉 style 的话前 200 字全是 CSS，真正的错误信息根本看不到。
        var plain = t.replace(/<(script|style)[\s\S]*?<\/\1>/gi, ' ')
          .replace(/<br\s*\/?>/gi, '\n').replace(/<\/p>/gi, '\n')
          .replace(/<[^>]+>/g, ' ')
          .replace(/&nbsp;/g, ' ').replace(/&lt;/g, '<').replace(/&gt;/g, '>')
          .replace(/&quot;/g, '"').replace(/&#039;/g, "'").replace(/&amp;/g, '&')
          .replace(/[ \t]+/g, ' ').replace(/\n\s*\n+/g, '\n').trim();
        throw new Error('服务器返回错误页（HTTP ' + r.status + '）：' + plain.slice(0, 500));
      }
      if (!r.ok && !j) throw new Error('HTTP ' + r.status);
      return j;
    });
  }).then(function (j) {
    if (j && j.ok) { if (cb) cb(j); } else if (err) err(j); else alert(j && j.msg ? j.msg : '操作失败');
  }).catch(function (e) { if (err) err({msg: String(e && e.message ? e.message : e)}); else alert('网络错误：' + (e && e.message ? e.message : e)); });
}
</script>
</body>
</html>
