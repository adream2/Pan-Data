<?php
/** @var string $group @var array $meta @var array $values @var string $csrf */
?>
<form id="settingForm" class="rounded-lg border border-slate-200 bg-white p-5">
    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
    <input type="hidden" name="group" value="<?= e($group) ?>">
    <div class="space-y-5">
        <?php foreach ($meta['fields'] as $key => $def): ?>
            <?php
            $label = $def[0];
            $type = $def[1];
            $hint = $def[2] ?? '';
            $v = (string) ($values[$key] ?? '');
            ?>
            <div class="grid gap-2 md:grid-cols-[200px_1fr] md:items-start">
                <label class="pt-1.5 text-sm font-medium text-slate-700" for="f_<?= e($key) ?>"><?= e($label) ?></label>
                <div>
                    <?php if ($type === 'switch'): ?>
                        <label class="inline-flex cursor-pointer items-center gap-2">
                            <input type="hidden" name="<?= e($key) ?>" value="0">
                            <input id="f_<?= e($key) ?>" type="checkbox" name="<?= e($key) ?>" value="1" <?= $v === '1' ? 'checked' : '' ?> class="h-4 w-4 rounded border-slate-300">
                            <span class="switch-label text-sm text-slate-500"><?= $v === '1' ? '已开启' : '已关闭' ?></span>
                        </label>
                    <?php elseif ($type === 'textarea'): ?>
                        <textarea id="f_<?= e($key) ?>" name="<?= e($key) ?>" rows="3" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-blue-500"><?= e($v) ?></textarea>
                    <?php elseif ($type === 'code'): ?>
                        <textarea id="f_<?= e($key) ?>" name="<?= e($key) ?>" rows="6" spellcheck="false" class="w-full rounded border border-slate-300 bg-slate-50 px-3 py-2 font-mono text-xs outline-none focus:border-blue-500"><?= e($v) ?></textarea>
                    <?php elseif ($type === 'select'): ?>
                        <select id="f_<?= e($key) ?>" name="<?= e($key) ?>" class="rounded border border-slate-300 px-3 py-2 text-sm">
                            <?php foreach (['all' => '全人工', 'low_auto' => '低风险免审', 'none' => '全免审'] as $op => $name): ?>
                                <option value="<?= e($op) ?>" <?= $v === $op ? 'selected' : '' ?>><?= e($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php elseif ($type === 'password'): ?>
                        <input id="f_<?= e($key) ?>" type="password" name="<?= e($key) ?>" value="<?= e($v) ?>" autocomplete="new-password" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-blue-500">
                    <?php elseif ($type === 'number'): ?>
                        <input id="f_<?= e($key) ?>" type="number" min="0" name="<?= e($key) ?>" value="<?= e($v) ?>" class="w-40 rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-blue-500">
                    <?php else: ?>
                        <input id="f_<?= e($key) ?>" type="text" name="<?= e($key) ?>" value="<?= e($v) ?>" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-blue-500">
                    <?php endif; ?>
                    <?php if ($hint !== ''): ?><p class="mt-1 text-xs text-slate-400"><?= e($hint) ?></p><?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="mt-6 flex items-center gap-3 border-t border-slate-100 pt-4">
        <button type="submit" class="rounded bg-blue-600 px-5 py-2 text-sm font-medium text-white hover:bg-blue-700">保存</button>
        <span id="saveMsg" class="text-sm text-slate-500"></span>
    </div>
</form>
<?php if ($group === 'inject'): ?>
    <p class="mt-3 text-xs text-slate-400">提示：代码区域原样输出到前台固定槽位，仅管理员可修改；保存记录只记槽位名，不记代码正文。</p>
<?php endif; ?>
<script>
// 勾选框状态变化时同步文字，避免「勾上了却还显示已关闭」的错觉
document.querySelectorAll('input[type=checkbox][name]').forEach(function (cb) {
  cb.addEventListener('change', function () {
    var label = cb.parentElement.querySelector('.switch-label');
    if (label) label.textContent = cb.checked ? '已开启' : '已关闭';
  });
});

document.getElementById('settingForm').addEventListener('submit', function (e) {
  e.preventDefault();
  var form = new FormData(e.target);
  var msg = document.getElementById('saveMsg');
  msg.textContent = '保存中…';
  // 必须带 group：后端 save() 按 group 取字段白名单，缺省是 site，
  // 不带就会把拉新/SEO 等字段全过滤掉，表现是「已保存 0 项」且开关永远不生效。
  post('/admin/setting/save?group=<?= e($group) ?>', Object.fromEntries(form.entries()), function (j) {
    msg.textContent = '已保存 ' + j.updated + ' 项';
  }, function (j) { msg.textContent = j.msg || '保存失败'; });
});
</script>
