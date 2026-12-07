<?php
/** @var array $r */
$mirrors = json_decode((string) ($r['mirrors_json'] ?? '[]'), true);
$mirrorCnt = is_array($mirrors) ? count($mirrors) : 0;
$posted = !empty($r['posted_at']) ? substr((string) $r['posted_at'], 0, 10) : '';
$status = (string) ($r['status'] ?? 'unchecked');
?>
<article class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition hover:border-blue-300 hover:shadow">
    <div class="mb-2 flex flex-wrap items-center gap-2 text-xs">
        <span class="rounded bg-blue-50 px-2 py-0.5 text-blue-700"><?= e(type_label((string) $r['type'])) ?></span>
        <span class="rounded bg-slate-100 px-2 py-0.5 text-slate-600"><?= e(provider_label((string) $r['provider'])) ?></span>
        <?php if (!empty($r['year'])): ?><span class="text-slate-500"><?= (int) $r['year'] ?></span><?php endif; ?>
        <?php if ($status === 'invalid'): ?><span class="rounded bg-red-50 px-2 py-0.5 text-red-600">已失效</span><?php endif; ?>
        <?php if ($posted !== ''): ?><span class="ml-auto text-slate-400"><?= e($posted) ?></span><?php endif; ?>
    </div>
    <h3 class="mb-1 text-base font-medium leading-snug">
        <a class="text-slate-900 hover:text-blue-600" href="/s/<?= e($r['id']) ?>"><?= e($r['title']) ?></a>
    </h3>
    <?php if (!empty($r['desc'])): ?>
    <p class="line-clamp-2 text-sm text-slate-500"><?= e(mb_substr((string) $r['desc'], 0, 120)) ?></p>
    <?php endif; ?>
    <div class="mt-2 flex flex-wrap items-center gap-3 text-xs text-slate-400">
        <?php if (!empty($r['pwd'])): ?><span>提取码：<code class="text-slate-600"><?= e($r['pwd']) ?></code></span><?php endif; ?>
        <?php if ($mirrorCnt > 0): ?><span><?= $mirrorCnt ?> 个备用链接</span><?php endif; ?>
        <?php if (!empty($r['channel'])): ?><a class="hover:text-blue-600" href="/channel/<?= e($r['channel']) ?>"><?= e($r['channel']) ?></a><?php endif; ?>
    </div>
</article>
