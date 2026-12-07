<?php
/** 网盘账号（原版结构）。变量：$rows */
?>
<div class="grid items-start gap-5 lg:grid-cols-[380px_1fr]">
  <section class="rounded-lg bg-white p-5 shadow-sm">
    <h2 class="text-sm font-semibold">添加 / 更新账号</h2>
    <form method="post" action="/admin/accounts" class="mt-4 space-y-3"><input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="account_save">
      <input type="hidden" name="id" value="0">
      <div><label class="mb-1 block text-[11px] text-neutral-500">平台</label>
        <select class="input" name="provider">
          <option value="quark">夸克</option><option value="baidu">百度</option><option value="aliyun">阿里</option>
          <option value="uc">UC</option><option value="xunlei">迅雷</option>
        </select></div>
      <div><label class="mb-1 block text-[11px] text-neutral-500">备注名</label>
        <input class="input" name="label" placeholder="例如 夸克主号"></div>
      <div><label class="mb-1 block text-[11px] text-neutral-500">Cookie</label>
        <textarea class="input h-auto py-2 font-mono text-[11px]" name="cookie" rows="4" required placeholder="浏览器登录后复制整条 Cookie"></textarea>
        <p class="mt-1 text-[11px] text-neutral-400">等同账号凭证，不要在公共环境粘贴。当前存 SQLite 明文，务必收紧库文件权限。</p></div>
      <div><label class="mb-1 block text-[11px] text-neutral-500">状态</label>
        <select class="input" name="enabled"><option value="1">启用</option><option value="0">停用</option></select></div>
      <button class="btn w-full" type="submit">保存账号</button></form>
  </section>
  <section class="overflow-hidden rounded-lg bg-white shadow-sm"><table class="w-full text-left">
    <thead class="bg-slate-800 text-[11px] uppercase tracking-wide text-white">
      <tr><th class="px-4 py-2.5 font-medium">备注</th><th class="px-4 py-2.5 font-medium">平台</th>
      <th class="px-4 py-2.5 font-medium">Cookie</th><th class="px-4 py-2.5 font-medium">状态</th><th class="px-4 py-2.5 font-medium"></th></tr></thead><tbody>
    <?php foreach (($rows ?? []) as $a): ?>
    <tr class="border-b border-neutral-100 last:border-0">
      <td class="px-4 py-3 text-[13px] font-medium text-neutral-900"><?= e((string) $a['label'] ?: '未命名') ?></td>
      <td class="px-4 py-3"><span class="tag-gray"><?= e(ui_provider_name((string) $a['provider'])) ?></span></td>
      <td class="px-4 py-3 font-mono text-[11px] text-neutral-400"><?= e(promo_mask_cookie((string) $a['cookie'])) ?></td>
      <td class="px-4 py-3 text-xs"><?= (int) $a['enabled'] === 1
          ? '<span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] text-emerald-700">启用</span>'
          : '<span class="rounded-full bg-neutral-100 px-2 py-0.5 text-[11px] text-neutral-500">停用</span>' ?></td>
      <td class="whitespace-nowrap px-4 py-3">
        <form method="post" action="/admin/accounts" class="inline"><input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
          <input type="hidden" name="action" value="account_toggle"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
          <button class="btn-ghost"><?= (int) $a['enabled'] === 1 ? '停用' : '启用' ?></button></form>
        <form method="post" action="/admin/accounts" class="inline" onsubmit="return confirm('确认删除该账号？')"><input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
          <input type="hidden" name="action" value="account_delete"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
          <button class="rounded-md bg-rose-50 px-2.5 py-1 text-xs text-rose-700 ring-1 ring-rose-200 hover:bg-rose-100">删除</button></form>
      </td>
    </tr>
    <?php endforeach; ?>
    <?php if (empty($rows)): ?><tr><td colspan="5" class="px-4 py-12 text-center text-sm text-neutral-400">还没有账号。拉新转存必须先有夸克 Cookie。</td></tr><?php endif; ?>
    </tbody></table></section>
</div>
