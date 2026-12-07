<?php
/** @var string $pageTitle @var string $body @var string $title */
$faq = json_decode((string) setting('geo.faq_json', '[]'), true);
?>
<article class="rounded-2xl border border-slate-200 bg-white p-6 sm:p-8">
    <h1 class="mb-6 text-2xl font-bold"><?= e($pageTitle) ?></h1>
    <p class="whitespace-pre-line leading-relaxed text-slate-700"><?= e($body) ?></p>
    <?php if ($title === '常见问题' && is_array($faq) && $faq): ?>
    <div class="mt-8 divide-y divide-slate-100 border-t border-slate-100">
        <?php foreach ($faq as $f): ?>
        <details class="group py-4">
            <summary class="cursor-pointer font-medium text-slate-800"><?= e($f['q'] ?? '') ?></summary>
            <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-slate-600"><?= e($f['a'] ?? '') ?></p>
        </details>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</article>
