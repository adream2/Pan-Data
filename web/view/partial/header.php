<?php
/** @var string $q */
$siteName = (string) setting('site.site_name', '盘搜');
$q = $q ?? '';
$hideHeaderSearch = (bool) ($hideHeaderSearch ?? false);
?>
<header class="border-b border-slate-200 bg-white">
    <?php $notice = trim((string) setting('site.notice', '')); if ($notice !== ''): ?>
    <div class="bg-amber-50 px-4 py-2 text-center text-xs text-amber-700"><?= e($notice) ?></div>
    <?php endif; ?>
    <div class="mx-auto flex max-w-6xl flex-wrap items-center gap-3 px-4 py-3">
        <a href="/" class="text-xl font-bold tracking-tight text-slate-900"><?= e($siteName) ?></a>
        <?php if (!$hideHeaderSearch): ?>
        <form action="/search" method="get" class="flex min-w-[220px] flex-1 items-center gap-2">
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="搜索资源名称…"
                   class="min-w-0 flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none focus:border-blue-500"
                   autocomplete="off">
            <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">搜索</button>
        </form>
        <?php endif; ?>
        <a href="/submit" class="text-sm text-slate-600 hover:text-blue-600<?= $hideHeaderSearch ? ' ml-auto' : '' ?>">投稿</a>
        <a href="/faq" class="text-sm text-slate-600 hover:text-blue-600">帮助</a>
    </div>
</header>
