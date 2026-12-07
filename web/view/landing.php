<?php
/** @var array $result @var string $label @var string $baseUrl */
?>
<div class="mb-5 flex items-end justify-between">
    <div>
        <h1 class="text-2xl font-bold"><?= e($label) ?>资源</h1>
        <p class="mt-1 text-sm text-slate-500">共 <?= (int) $result['total'] ?> 条，按收录时间排序</p>
    </div>
    <a class="text-sm text-blue-600 hover:underline" href="/submit">投稿补充 →</a>
</div>

<?php if (!$result['items']): ?>
<div class="rounded-xl border border-dashed border-slate-300 bg-white py-16 text-center text-slate-500">暂无资源</div>
<?php else: ?>
<div class="grid gap-3 md:grid-cols-2">
    <?php foreach ($result['items'] as $i => $r): ?>
        <?= \app\service\InjectService::listAd($i + 1) ?>
        <?php include __DIR__ . '/partial/resource_card.php'; ?>
    <?php endforeach; ?>
</div>
<?php $page = $result['page']; $pages = $result['pages']; include __DIR__ . '/partial/pagination.php'; ?>
<?php endif; ?>
