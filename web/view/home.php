<?php
/** @var array $items @var array $hotWords @var array $facets @var array $overview */
$siteName = (string) setting('site.site_name', '盘搜');
$overview = $overview ?? ['today_new' => 0, 'today_updated' => 0, 'verified' => 0, 'total' => 0];
?>
<section class="mb-8 rounded-2xl bg-gradient-to-br from-blue-600 to-indigo-700 px-6 py-12 text-center text-white">
    <h1 class="text-3xl font-bold"><?= e($siteName) ?> · 网盘资源搜索</h1>
    <p class="mt-2 text-blue-100">影视、短剧、课程、电子书、软件、音乐，一站检索</p>
    <form action="/search" method="get" class="mx-auto mt-7 flex max-w-2xl gap-2 rounded-2xl bg-white p-2 shadow-2xl shadow-indigo-950/30">
        <input type="search" name="q" placeholder="输入资源名称，回车搜索…"
               class="min-w-0 flex-1 rounded-xl border-0 bg-transparent px-4 py-3 text-base text-slate-900 outline-none placeholder:text-slate-400 focus:ring-0"
               autocomplete="off">
        <button type="submit" class="rounded-xl bg-blue-700 px-7 py-3 text-base font-semibold text-white shadow-lg hover:bg-blue-800">搜索</button>
    </form>
    <?php if ($hotWords): ?>
    <div class="mt-4 flex flex-wrap items-center justify-center gap-2 text-sm text-blue-100">
        <span>热门：</span>
        <?php foreach ($hotWords as $h): ?>
            <a class="rounded-full bg-white/15 px-3 py-1 hover:bg-white/25" href="/search?q=<?= e($h['word']) ?>"><?= e($h['word']) ?></a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <div class="mx-auto mt-7 grid max-w-xl grid-cols-2 gap-4 border-t border-white/20 pt-5 sm:grid-cols-4">
        <div>
            <div class="text-2xl font-bold tabular-nums"><?= number_format((int) $overview['today_new']) ?></div>
            <div class="mt-0.5 text-xs text-blue-100">今日新增</div>
        </div>
        <div>
            <div class="text-2xl font-bold tabular-nums"><?= number_format((int) $overview['today_updated']) ?></div>
            <div class="mt-0.5 text-xs text-blue-100">今日更新</div>
        </div>
        <div>
            <div class="text-2xl font-bold tabular-nums"><?= number_format((int) $overview['verified']) ?></div>
            <div class="mt-0.5 text-xs text-blue-100">已核验</div>
        </div>
        <div>
            <div class="text-2xl font-bold tabular-nums"><?= number_format((int) $overview['total']) ?></div>
            <div class="mt-0.5 text-xs text-blue-100">资源总量</div>
        </div>
    </div>
</section>

<section class="mb-8">
    <h2 class="mb-3 text-lg font-semibold">按分类浏览</h2>
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-6">
        <?php foreach (['movie', 'duanju', 'course', 'ebook', 'software', 'music'] as $t): ?>
        <a href="/<?= $t ?>" class="rounded-xl border border-slate-200 bg-white px-4 py-5 text-center font-medium hover:border-blue-400 hover:text-blue-600">
            <?= e(type_label($t)) ?>
        </a>
        <?php endforeach; ?>
    </div>
</section>

<section>
    <div class="mb-3 flex items-center justify-between">
        <h2 class="text-lg font-semibold">最新收录</h2>
        <a class="text-sm text-blue-600 hover:underline" href="/updates">查看追更 →</a>
    </div>
    <div class="grid gap-3 md:grid-cols-2">
        <?php foreach ($items as $i => $r): ?>
            <?= \app\service\InjectService::listAd($i + 1) ?>
            <?php include __DIR__ . '/partial/resource_card.php'; ?>
        <?php endforeach; ?>
    </div>
</section>
