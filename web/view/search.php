<?php
/** @var array $result @var array $filters @var string $baseUrl @var array $facets @var string $q */
$sorts = ['relevant' => '相关度', 'newest' => '最新', 'oldest' => '最早', 'title' => '标题'];
$curSort = $result['sort'] ?? 'newest';
$mk = function (array $over) use ($filters, $q): string {
    $p = array_merge([
        'q' => $q, 'type' => $filters['type'] ?? '', 'provider' => $filters['provider'] ?? '',
        'year' => $filters['year'] ?? 0, 'sort' => $filters['sort'] ?? '',
        'duanju' => $filters['duanju'] ?? 0, 'only_valid' => $filters['only_valid'] ?? 0,
    ], $over);
    return '/search?' . http_build_query(array_filter($p, static fn($v) => $v !== '' && $v !== 0 && $v !== null));
};
?>
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-xl font-semibold">
        <?= $q !== '' ? '搜索：' . e($q) : '全部资源' ?>
        <span class="ml-2 text-sm font-normal text-slate-500">共 <?= (int) $result['total'] ?> 条</span>
    </h1>
    <div class="flex flex-wrap gap-2 text-sm">
        <?php foreach ($sorts as $k => $label): ?>
            <a class="rounded px-2 py-1 <?= $curSort === $k ? 'bg-blue-600 text-white' : 'bg-white text-slate-600 hover:text-blue-600' ?>"
               href="<?= e($mk(['sort' => $k === 'relevant' ? '' : $k])) ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
    </div>
</div>

<div class="mb-5 flex flex-wrap gap-4 rounded-xl border border-slate-200 bg-white p-3 text-sm">
    <div class="flex flex-wrap items-center gap-2">
        <span class="text-slate-500">类型：</span>
        <a class="<?= $filters['type'] === '' ? 'font-semibold text-blue-600' : 'text-slate-600' ?>" href="<?= e($mk(['type' => ''])) ?>">全部</a>
        <?php foreach ($facets['type'] as $f): ?>
            <a class="<?= $filters['type'] === $f['k'] ? 'font-semibold text-blue-600' : 'text-slate-600 hover:text-blue-600' ?>"
               href="<?= e($mk(['type' => $f['k']])) ?>"><?= e(type_label((string) $f['k'])) ?>(<?= (int) $f['c'] ?>)</a>
        <?php endforeach; ?>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <span class="text-slate-500">网盘：</span>
        <a class="<?= $filters['provider'] === '' ? 'font-semibold text-blue-600' : 'text-slate-600' ?>" href="<?= e($mk(['provider' => ''])) ?>">全部</a>
        <?php foreach (array_slice($facets['provider'], 0, 8) as $f): ?>
            <a class="<?= $filters['provider'] === $f['k'] ? 'font-semibold text-blue-600' : 'text-slate-600 hover:text-blue-600' ?>"
               href="<?= e($mk(['provider' => $f['k']])) ?>"><?= e(provider_label((string) $f['k'])) ?></a>
        <?php endforeach; ?>
    </div>
</div>

<?= \app\service\InjectService::ad('search') ?>

<?php if (!empty($result['alias_expanded'])): ?>
<div class="mb-4 rounded-lg bg-blue-50 px-4 py-2 text-sm text-blue-700">
    已扩展同义词：<?= e(implode('、', $result['alias_expanded'])) ?>
</div>
<?php endif; ?>

<?php if ($result['total'] === 0): ?>
    <div class="rounded-xl border border-dashed border-slate-300 bg-white px-6 py-16 text-center">
        <p class="text-lg font-medium">没有找到相关资源</p>
        <p class="mt-2 text-sm text-slate-500">换个关键词试试，或者 <a class="text-blue-600 hover:underline" href="/submit">投稿补充资源</a></p>
    </div>
<?php else: ?>
    <div class="grid gap-3 md:grid-cols-2">
        <?php foreach ($result['items'] as $r): ?>
            <?php include __DIR__ . '/partial/resource_card.php'; ?>
        <?php endforeach; ?>
    </div>
    <?php $page = $result['page']; $pages = $result['pages']; include __DIR__ . '/partial/pagination.php'; ?>
<?php endif; ?>
