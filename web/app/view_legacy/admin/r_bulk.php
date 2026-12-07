<?php
/** 批量录入。无特殊变量 */
?>
<div class="max-w-3xl rounded-lg bg-white p-5 shadow-sm">
  <p class="text-xs leading-relaxed text-neutral-500">每行一条：标题 + 空格 + 分享链接（链接必填，标题缺省用链接）。以 <code class="rounded bg-neutral-100 px-1">#</code> 开头的行忽略。自动识别平台与提取码（<code class="rounded bg-neutral-100 px-1">?pwd=</code>），同链接已在库的跳过。</p>
  <form method="post" action="/admin/bulk" class="mt-4">
    <textarea class="input h-auto py-2 font-mono text-xs" name="lines" rows="12" placeholder="资源标题 https://pan.quark.cn/s/xxxx&#10;另一条资源 https://pan.baidu.com/s/xxxx?pwd=ab12"></textarea>
    <button class="btn mt-3" type="submit">导入</button>
  </form>
</div>
