<?php /** @var array $items */ ?>
<h1 class="mb-2 text-2xl font-bold">追更列表</h1>
<p class="mb-6 text-sm text-slate-500">近 14 天新增资源，按收录时间倒序。订阅 <a class="text-blue-600 hover:underline" href="/updates.xml">RSS</a> 第一时间获取更新。</p>
<div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
    <table class="w-full text-left text-sm">
        <thead class="bg-slate-50 text-slate-500"><tr><th class="px-4 py-3">资源</th><th class="px-4 py-3">类型</th><th class="px-4 py-3">网盘</th><th class="px-4 py-3">收录</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
        <?php foreach ($items as $r): ?>
            <tr class="hover:bg-slate-50">
                <td class="px-4 py-3"><a class="text-blue-600 hover:underline" href="/s/<?= e($r['id']) ?>"><?= e(mb_substr((string) $r['title'], 0, 60)) ?></a></td>
                <td class="px-4 py-3 text-slate-600"><?= e(type_label((string) $r['type'])) ?></td>
                <td class="px-4 py-3 text-slate-600"><?= e(provider_label((string) $r['provider'])) ?></td>
                <td class="px-4 py-3 text-slate-400"><?= e(substr((string) ($r['posted_at'] ?? ''), 0, 10)) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
