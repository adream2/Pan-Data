<?php
/** 举报处理。变量：$queue */
if (empty($queue)): ?>
<p class="text-sm text-neutral-400">没有待复核的举报。前台「N 人报坏自动标失效」链路照常自动处理。</p>
<?php else: foreach ($queue as $q):
    $mirrors = count(health_mirror_candidates((array) (json_decode((string) ($q['mirrors_json'] ?? '[]'), true) ?: []))); ?>
<div class="mb-3 rounded-lg bg-white p-4 shadow-sm">
  <div class="flex flex-wrap items-center gap-2">
    <a class="text-[13px] font-medium text-neutral-900 hover:text-blue-600" href="/s/<?= e((string) $q['id']) ?>" target="_blank"><?= e(ui_clean_title((string) $q['title'])) ?></a>
    <span class="rounded-full bg-rose-50 px-2 py-0.5 text-[11px] font-medium text-rose-700 ring-1 ring-rose-200"><?= (int) $q['bad'] ?> 人报坏（共 <?= (int) $q['reports'] ?> 次）</span>
    <span class="tag-gray"><?= $mirrors ?> 个可用备用源</span>
    <?= ui_status((string) $q['status']) ?>
  </div>
  <div class="mt-1 break-all font-mono text-[11px] text-neutral-400"><?= e((string) $q['share_url']) ?></div>
  <div class="mt-2 flex flex-wrap gap-2">
    <form method="post" action="/admin/reports" class="inline"><input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="report_invalidate"><input type="hidden" name="resource_id" value="<?= e((string) $q['id']) ?>">
      <button class="rounded-md bg-rose-50 px-2.5 py-1 text-xs font-medium text-rose-700 ring-1 ring-rose-200 hover:bg-rose-100">标失效并换源</button></form>
    <form method="post" action="/admin/reports" class="inline"><input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="report_requeue"><input type="hidden" name="resource_id" value="<?= e((string) $q['id']) ?>">
      <button class="btn-ghost">重排复核</button></form>
    <form method="post" action="/admin/reports" class="inline"><input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="report_ignore_all"><input type="hidden" name="resource_id" value="<?= e((string) $q['id']) ?>">
      <button class="btn-ghost">忽略全部</button></form>
  </div>
</div>
<?php endforeach; endif; ?>
