<?php
/** 资源管理（原版结构）。变量：$q $res $promoOpen */
$promoOn = !empty($promoOpen);
?>
<form class="mb-4 flex max-w-md items-center gap-2" method="get" action="/admin/resources">
  <input class="input" name="q" value="<?= e($q) ?>" placeholder="按关键词搜索资源">
  <button class="btn shrink-0" type="submit">搜索</button>
</form>
<div class="overflow-hidden rounded-lg bg-white shadow-sm"><table class="w-full text-left">
  <thead class="bg-slate-800 text-[11px] uppercase tracking-wide text-white">
    <tr><th class="px-4 py-2.5 font-medium">资源</th><th class="px-4 py-2.5 font-medium">平台/类型</th>
    <th class="px-4 py-2.5 font-medium">状态</th><th class="px-4 py-2.5 font-medium">发布</th><th class="px-4 py-2.5 font-medium"></th></tr>
  </thead><tbody>
  <?php foreach (($res['items'] ?? []) as $r): ?>
  <tr class="border-b border-neutral-100 last:border-0">
    <td class="px-4 py-3">
      <a class="text-[13px] font-medium text-neutral-900 hover:text-blue-600" href="/s/<?= e((string) $r['id']) ?>" target="_blank"><?= e((string) $r['title']) ?></a>
      <?= (int) $r['hidden'] === 1 ? '<span class="tag-gray ml-1">已下架</span>' : '' ?>
      <div class="mt-1 break-all font-mono text-[11px] text-neutral-400"><?= e((string) $r['share_url']) ?></div>
    </td>
    <td class="whitespace-nowrap px-4 py-3 text-xs text-neutral-500">
      <span class="inline-flex items-center gap-1"><i class="dot" style="background:<?= e(ui_provider_color((string) $r['provider'])) ?>"></i><?= e(ui_provider_name((string) $r['provider'])) ?></span>
      <div class="mt-0.5 text-[11px] text-neutral-400"><?= e(ui_type_name((string) $r['type'])) ?></div>
    </td>
    <td class="px-4 py-3 text-xs"><?= ui_status((string) $r['status']) ?></td>
    <td class="px-4 py-3 font-mono text-[11px] text-neutral-400"><?= e(substr((string) ($r['posted_at'] ?? ''), 0, 10)) ?></td>
    <td class="whitespace-nowrap px-4 py-3">
      <?php if ($promoOn && $r['provider'] === 'quark'): ?>
      <form method="post" class="inline" action="/admin/resources"><input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="promo_create"><input type="hidden" name="resource_id" value="<?= e((string) $r['id']) ?>">
        <button class="rounded-md bg-blue-50 px-2.5 py-1 text-xs font-medium text-blue-700 ring-1 ring-blue-200 hover:bg-blue-100">拉新</button></form>
      <?php endif; ?>
      <form method="post" class="inline" action="/admin/resources"><input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="toggle"><input type="hidden" name="field" value="hidden">
        <input type="hidden" name="id" value="<?= e((string) $r['id']) ?>"><input type="hidden" name="q" value="<?= e($q) ?>">
        <button class="rounded-md bg-white px-2.5 py-1 text-xs text-neutral-600 ring-1 ring-neutral-200 hover:bg-neutral-50"><?= (int) $r['hidden'] === 1 ? '恢复' : '下架' ?></button></form>
    </td>
  </tr>
  <?php endforeach; ?>
  <?php if (empty($res['items'])): ?><tr><td colspan="5" class="px-4 py-10 text-center text-sm text-neutral-400">没有数据，先去「同步与采集」导入</td></tr><?php endif; ?>
  </tbody></table></div>
<p class="mt-3 text-xs text-neutral-400">共 <?= number_format((int) ($res['total'] ?? 0)) ?> 条 · 第 <?= (int) ($res['page'] ?? 1) ?>/<?= (int) ($res['pages'] ?? 1) ?> 页
  <?php if (($res['page'] ?? 1) < ($res['pages'] ?? 1)): ?><a class="text-blue-600 hover:underline" href="/admin/resources?q=<?= urlencode($q) ?>&page=<?= (int) $res['page'] + 1 ?>">下一页</a><?php endif; ?></p>
