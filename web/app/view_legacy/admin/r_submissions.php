<?php
/** 投稿审核（原版 Tailwind 结构）。变量：$rows $modeLabel */
$modeHint = $modeLabel ?? '';
?>
<form method="post" action="/admin/submissions">
  <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
  <input type="hidden" name="action" value="review_bulk">
  <div class="mt-3 flex flex-wrap items-center gap-2 rounded-lg bg-white p-3 shadow-sm">
    <span class="text-xs text-neutral-500">勾选后批量处理：</span>
    <button class="rounded-md bg-emerald-50 px-3 py-1.5 text-xs font-medium text-emerald-700 ring-1 ring-emerald-200 hover:bg-emerald-100"
      type="submit" name="decision" value="approve">通过所选</button>
    <button class="rounded-md bg-rose-50 px-3 py-1.5 text-xs font-medium text-rose-700 ring-1 ring-rose-200 hover:bg-rose-100"
      type="submit" name="decision" value="reject">拒绝所选</button>
    <span class="ml-auto text-[11px] text-neutral-400"><?= e($modeHint) ?></span>
  </div>
  <div class="mt-3 overflow-hidden rounded-lg bg-white shadow-sm"><table class="w-full text-left">
    <thead class="bg-slate-800 text-[11px] uppercase tracking-wide text-white">
      <tr><th class="w-10 px-3 py-2.5"></th><th class="px-4 py-2.5 font-medium">内容</th>
      <th class="px-4 py-2.5 font-medium">风控</th><th class="px-4 py-2.5 font-medium">时间</th><th class="px-4 py-2.5 font-medium">操作</th></tr>
    </thead><tbody>
    <?php foreach (($rows ?? []) as $s):
        $riskCls = match ($s['risk']) {
            'low' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
            'medium' => 'bg-amber-50 text-amber-700 ring-amber-200',
            default => 'bg-rose-50 text-rose-700 ring-rose-200',
        }; ?>
    <tr class="border-b border-neutral-100 last:border-0">
      <td class="px-3 py-3 align-top"><input type="checkbox" name="ids[]" value="<?= (int) $s['id'] ?>" class="size-3.5 accent-blue-600"></td>
      <td class="px-4 py-3 align-top">
        <div class="text-[13px] font-medium text-neutral-900"><?= e((string) $s['title']) ?></div>
        <div class="mt-1 break-all font-mono text-[11px] text-neutral-400"><?= e((string) $s['share_url']) ?><?= !empty($s['pwd']) ? ' · 码 ' . e((string) $s['pwd']) : '' ?></div>
        <div class="mt-1 text-[11px] text-neutral-400"><?= e((string) ($s['note'] ?? '')) ?></div>
      </td>
      <td class="px-4 py-3 align-top"><span class="rounded-full px-2 py-0.5 text-[11px] ring-1 <?= $riskCls ?>"><?= e((string) $s['risk']) ?></span>
        <?php if (!empty($s['reasons'])): ?><div class="mt-1 text-[11px] text-neutral-400"><?= e((string) $s['reasons']) ?></div><?php endif; ?>
      </td>
      <td class="px-4 py-3 align-top font-mono text-[11px] text-neutral-400"><?= e(substr((string) $s['created_at'], 0, 16)) ?></td>
      <td class="px-4 py-3 align-top whitespace-nowrap">
        <button formaction="javascript:void(0)" type="button" class="single-review rounded-md bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700 ring-1 ring-emerald-200 hover:bg-emerald-100" data-id="<?= (int) $s['id'] ?>" data-decision="approve">通过</button>
        <button formaction="javascript:void(0)" type="button" class="single-review rounded-md bg-rose-50 px-2.5 py-1 text-xs font-medium text-rose-700 ring-1 ring-rose-200 hover:bg-rose-100" data-id="<?= (int) $s['id'] ?>" data-decision="reject">拒绝</button>
      </td>
    </tr>
    <?php endforeach; ?>
    <?php if (empty($rows)): ?><tr><td colspan="5" class="px-4 py-10 text-center text-sm text-neutral-400">暂无投稿</td></tr><?php endif; ?>
    </tbody></table></div>
</form>
<script>
$(function(){
  $('.single-review').on('click', function(){
    var f = $('<form method="post" action="/admin/submissions">')
      .append('<input type="hidden" name="_csrf" value="<?= csrf_token() ?>">')
      .append('<input type="hidden" name="action" value="review">')
      .append('<input type="hidden" name="id" value="'+$(this).data('id')+'">')
      .append('<input type="hidden" name="decision" value="'+$(this).data('decision')+'">');
    $('body').append(f); f.submit();
  });
});
</script>
