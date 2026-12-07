<?php
/** @var array $rows @var int $total @var int $page @var int $pages @var array $filters */
$f = $filters;
$base = '/admin/resource?';
$params = array_filter($f, fn ($v) => $v !== '');
$mk = function (int $p) use ($params) {
    $q = array_merge($params, ['page' => $p]);
    return '/admin/resource?' . http_build_query($q);
};
$mirrors = static function (string $json): int {
    $a = json_decode($json, true);
    return is_array($a) ? count($a) : 0;
};
?>
<form method="get" class="mb-4 flex flex-wrap items-end gap-3 rounded-lg border border-slate-200 bg-white p-4 text-sm">
    <label class="flex-1 min-w-40">关键词<input name="q" value="<?= e($f['q']) ?>" class="mt-1 w-full rounded border border-slate-300 px-2 py-1.5"></label>
    <label>类型
        <select name="type" class="mt-1 rounded border border-slate-300 px-2 py-1.5">
            <option value="">全部</option>
            <?php foreach (['movie' => '影视', 'duanju' => '短剧', 'course' => '课程', 'ebook' => '电子书', 'software' => '软件', 'music' => '音乐', 'game' => '游戏'] as $k => $v): ?>
                <option value="<?= e($k) ?>" <?= $f['type'] === $k ? 'selected' : '' ?>><?= e($v) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>平台
        <select name="provider" class="mt-1 rounded border border-slate-300 px-2 py-1.5">
            <option value="">全部</option>
            <?php foreach (['quark' => '夸克', 'baidu' => '百度', 'aliyun' => '阿里', 'xunlei' => '迅雷', 'uc' => 'UC', '123pan' => '123'] as $k => $v): ?>
                <option value="<?= e($k) ?>" <?= $f['provider'] === $k ? 'selected' : '' ?>><?= e($v) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>状态
        <select name="status" class="mt-1 rounded border border-slate-300 px-2 py-1.5">
            <option value="">全部</option>
            <?php foreach (['valid' => '有效', 'invalid' => '失效', 'unchecked' => '未巡检'] as $k => $v): ?>
                <option value="<?= e($k) ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= e($v) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>隐藏
        <select name="hidden" class="mt-1 rounded border border-slate-300 px-2 py-1.5">
            <option value="">全部</option>
            <option value="0" <?= $f['hidden'] === '0' ? 'selected' : '' ?>>显示</option>
            <option value="1" <?= $f['hidden'] === '1' ? 'selected' : '' ?>>隐藏</option>
        </select>
    </label>
    <button class="rounded bg-slate-800 px-4 py-1.5 text-white">筛选</button>
    <span class="ml-auto text-slate-500">共 <?= $total ?> 条</span>
</form>

<div class="mb-3 flex gap-2 text-sm">
    <button onclick="bulk('addPromo')" class="rounded border border-emerald-300 bg-white px-3 py-1.5 text-emerald-700">加入拉新</button>
    <button onclick="bulk('toggleHidden')" class="rounded border border-slate-300 bg-white px-3 py-1.5">批量隐藏/显示</button>
    <button onclick="bulk('batchDelete')" class="rounded border border-rose-200 bg-white px-3 py-1.5 text-rose-600">批量删除</button>
</div>

<div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
    <table class="w-full text-left text-sm">
        <thead class="bg-slate-50 text-xs uppercase text-slate-500">
            <tr>
                <th class="w-10 px-3 py-2"><input type="checkbox" id="checkAll"></th>
                <th class="px-3 py-2">标题</th><th class="px-3 py-2">类型</th><th class="px-3 py-2">平台</th>
                <th class="px-3 py-2">状态</th><th class="px-3 py-2">镜像</th><th class="px-3 py-2">来源</th><th class="px-3 py-2">操作</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td class="px-3 py-2"><input type="checkbox" class="row-check" value="<?= e($r['id']) ?>"></td>
                    <td class="px-3 py-2">
                        <a href="/s/<?= e($r['id']) ?>" target="_blank" class="font-medium text-slate-800 hover:text-blue-600"><?= e(mb_substr((string) $r['title'], 0, 60)) ?></a>
                        <?php if ((int) $r['hidden'] === 1): ?><span class="ml-1 rounded bg-slate-100 px-1 text-xs">隐藏</span><?php endif; ?>
                        <div class="text-xs text-slate-400"><?= e($r['id']) ?> · <?= e($r['posted_at'] ?? '') ?></div>
                    </td>
                    <td class="px-3 py-2"><?= e(type_label((string) $r['type'])) ?></td>
                    <td class="px-3 py-2"><?= e(provider_label((string) $r['provider'])) ?></td>
                    <td class="px-3 py-2"><?= e(status_label((string) $r['status'])) ?></td>
                    <td class="px-3 py-2"><?= $mirrors((string) $r['mirrors_json']) ?></td>
                    <td class="px-3 py-2 text-xs text-slate-500"><?= e($r['origin'] ?? '') ?></td>
                    <td class="px-3 py-2 whitespace-nowrap">
                        <button onclick="editRes('<?= e($r['id']) ?>')" class="text-blue-600 hover:underline">编辑</button>
                        <button onclick="action('toggleHidden', {id:'<?= e($r['id']) ?>'})" class="ml-2 text-slate-500">隐藏</button>
                        <button onclick="action('switchSource', {id:'<?= e($r['id']) ?>'})" class="ml-2 text-emerald-600">换源</button>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($rows === []): ?><tr><td colspan="8" class="px-3 py-8 text-center text-slate-400">没有匹配的资源</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>

<div class="mt-4 flex items-center justify-between text-sm text-slate-500">
    <span>第 <?= $page ?> / <?= $pages ?> 页</span>
    <div class="flex gap-2">
        <?php if ($page > 1): ?><a href="<?= e($mk($page - 1)) ?>" class="rounded border border-slate-300 bg-white px-3 py-1">上一页</a><?php endif; ?>
        <?php if ($page < $pages): ?><a href="<?= e($mk($page + 1)) ?>" class="rounded border border-slate-300 bg-white px-3 py-1">下一页</a><?php endif; ?>
    </div>
</div>

<dialog id="editDlg" class="rounded-lg border border-slate-200 p-5 shadow-lg">
    <form id="editForm" class="w-[520px] max-w-[90vw] space-y-3 text-sm">
        <input type="hidden" name="id">
        <h2 class="text-base font-semibold">编辑资源</h2>
        <label class="block">标题<input name="title" class="mt-1 w-full rounded border border-slate-300 px-2 py-1.5"></label>
        <div class="grid grid-cols-2 gap-3">
            <label class="block">类型<select name="type" class="mt-1 w-full rounded border border-slate-300 px-2 py-1.5">
                <?php foreach (['movie' => '影视', 'duanju' => '短剧', 'course' => '课程', 'ebook' => '电子书', 'software' => '软件', 'music' => '音乐', 'game' => '游戏', 'other' => '其他'] as $k => $v): ?>
                    <option value="<?= e($k) ?>"><?= e($v) ?></option>
                <?php endforeach; ?>
            </select></label>
            <label class="block">状态<select name="status" class="mt-1 w-full rounded border border-slate-300 px-2 py-1.5">
                <option value="valid">有效</option><option value="invalid">失效</option><option value="unchecked">未巡检</option>
            </select></label>
        </div>
        <label class="block">分享链接<input name="share_url" class="mt-1 w-full rounded border border-slate-300 px-2 py-1.5"></label>
        <div class="grid grid-cols-2 gap-3">
            <label class="block">提取码<input name="pwd" class="mt-1 w-full rounded border border-slate-300 px-2 py-1.5"></label>
            <label class="block">频道<input name="channel" class="mt-1 w-full rounded border border-slate-300 px-2 py-1.5"></label>
        </div>
        <label class="block">简介<textarea name="desc" rows="3" class="mt-1 w-full rounded border border-slate-300 px-2 py-1.5"></textarea></label>
        <div class="flex justify-end gap-2">
            <button type="button" onclick="document.getElementById('editDlg').close()" class="rounded border border-slate-300 px-4 py-1.5">取消</button>
            <button type="submit" class="rounded bg-blue-600 px-4 py-1.5 text-white">保存</button>
        </div>
    </form>
</dialog>

<script>
function action(act, data, cb) {
  post('/admin/resource/' + act, data, function (j) { if (cb) cb(j); else location.reload(); });
}
function bulk(act) {
  var ids = Array.from(document.querySelectorAll('.row-check:checked')).map(function (el) { return el.value; });
  if (!ids.length) return alert('请先选择资源');
  if (act === 'batchDelete' && !confirm('确认删除选中的 ' + ids.length + ' 条资源？')) return;
  action(act, {ids: ids.join(',')}, function (j) {
    if (j.msg) alert(j.msg);
    location.reload();
  });
}
document.getElementById('checkAll').addEventListener('change', function (e) {
  document.querySelectorAll('.row-check').forEach(function (el) { el.checked = e.target.checked; });
});
var rows = <?= json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
function editRes(id) {
  var r = rows.find(function (x) { return x.id === id; });
  if (!r) return;
  var form = document.getElementById('editForm');
  ['id','title','type','status','share_url','pwd','channel','desc'].forEach(function (k) {
    if (form.elements[k]) form.elements[k].value = r[k] || '';
  });
  document.getElementById('editDlg').showModal();
}
document.getElementById('editForm').addEventListener('submit', function (e) {
  e.preventDefault();
  var d = Object.fromEntries(new FormData(e.target).entries());
  post('/admin/resource/edit', d, function () { location.reload(); });
});
</script>
