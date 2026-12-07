<?php
/** @var int $page @var int $pages @var string $baseUrl */
if (($pages ?? 0) <= 1) return;
$mk = function (int $p) use ($baseUrl): string {
    $sep = str_contains($baseUrl, '?') ? '&' : '?';
    return $baseUrl . ($p > 1 ? $sep . 'page=' . $p : '');
};
?>
<nav class="mt-6 flex flex-wrap items-center justify-center gap-2 text-sm" aria-label="分页">
    <?php if ($page > 1): ?><a class="rounded border border-slate-300 bg-white px-3 py-1.5 hover:border-blue-500" href="<?= e($mk($page - 1)) ?>">上一页</a><?php endif; ?>
    <?php
    $start = max(1, $page - 3); $end = min($pages, $page + 3);
    for ($i = $start; $i <= $end; $i++):
    ?>
        <a class="rounded border px-3 py-1.5 <?= $i === $page ? 'border-blue-600 bg-blue-600 text-white' : 'border-slate-300 bg-white hover:border-blue-500' ?>" href="<?= e($mk($i)) ?>"><?= $i ?></a>
    <?php endfor; ?>
    <?php if ($page < $pages): ?><a class="rounded border border-slate-300 bg-white px-3 py-1.5 hover:border-blue-500" href="<?= e($mk($page + 1)) ?>">下一页</a><?php endif; ?>
</nav>
