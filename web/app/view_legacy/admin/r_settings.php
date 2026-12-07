<?php
/** 设置（原版结构：cfg_render_form 是现成的 Tailwind 表单）。变量：$spec $groups $values */
$spec = $spec ?? cfg_spec();
?>
<div class="grid items-start gap-5 xl:grid-cols-[1fr_320px]">
  <div><?= cfg_render_form() ?></div>
  <aside class="space-y-5">
    <section class="rounded-lg bg-white p-5 shadow-sm">
      <h2 class="text-sm font-semibold">改管理员密码</h2>
      <form method="post" action="/admin/settings" class="mt-4 space-y-4"><input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="password">
        <div><label class="mb-1 block text-[11px] text-neutral-500">新密码（≥8 位）</label>
          <input class="input" name="new_password" type="password" minlength="8" required></div>
        <button class="btn" type="submit">更新密码</button></form>
    </section>
    <section class="rounded-lg bg-white p-5 shadow-sm">
      <h2 class="text-sm font-semibold">当前生效</h2>
      <dl class="mt-3 space-y-1.5 text-[11px] text-neutral-500">
        <div class="flex justify-between gap-2"><dt>审核模式</dt><dd class="font-medium text-neutral-700"><?= e($spec['review_mode']['options'][cfg_get('review_mode')] ?? '-') ?></dd></div>
        <div class="flex justify-between gap-2"><dt>开放投稿</dt><dd class="font-medium text-neutral-700"><?= e($spec['submit_open']['options'][cfg_get('submit_open')] ?? '-') ?></dd></div>
        <div class="flex justify-between gap-2"><dt>拉新</dt><dd class="font-medium text-neutral-700"><?= e($spec['promo_open']['options'][cfg_get('promo_open')] ?? '-') ?></dd></div>
        <div class="flex justify-between gap-2"><dt>每页条数</dt><dd class="font-medium text-neutral-700"><?= e(cfg_get('search_page_size')) ?></dd></div>
      </dl>
      <p class="mt-5 text-[11px] leading-relaxed text-neutral-500">注入代码原样渲染，等同信任对应服务商；变更会记录到日志（setting_inject）。</p>
    </section>
  </aside>
</div>
