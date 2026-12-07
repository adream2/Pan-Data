<?php /** @var array $resource */ ?>
<h1 class="mb-2 text-2xl font-bold">反馈资源问题</h1>
<p class="mb-6 text-sm text-slate-500">资源：<?= e(mb_substr((string) $resource['title'], 0, 80)) ?></p>
<form id="fbForm" class="max-w-2xl space-y-4 rounded-2xl border border-slate-200 bg-white p-6">
    <input type="hidden" name="resource_id" value="<?= e($resource['id']) ?>">
    <div>
        <label class="mb-2 block text-sm font-medium">反馈类型 <span class="text-red-500">*</span></label>
        <div class="flex flex-wrap gap-2">
            <?php foreach (['invalid' => '链接失效', 'illegal' => '违规内容', 'wrong_info' => '信息错误', 'other' => '其他'] as $k => $v): ?>
            <label class="cursor-pointer rounded-lg border border-slate-300 px-4 py-2 text-sm has-[:checked]:border-blue-500 has-[:checked]:bg-blue-50">
                <input type="radio" name="kind" value="<?= e($k) ?>" <?= $k === 'invalid' ? 'checked' : '' ?> class="mr-1"> <?= e($v) ?>
            </label>
            <?php endforeach; ?>
        </div>
    </div>
    <div>
        <label class="mb-1 block text-sm font-medium" for="detail">补充说明</label>
        <textarea id="detail" name="detail" rows="4" maxlength="500" placeholder="请描述具体问题…"
                  class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none focus:border-blue-500"></textarea>
    </div>
    <div>
        <label class="mb-1 block text-sm font-medium" for="contact">联系方式（选填，仅管理员可见）</label>
        <input id="contact" name="contact" maxlength="200" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none focus:border-blue-500">
    </div>
    <button type="submit" class="rounded-lg bg-blue-600 px-6 py-2.5 text-sm font-medium text-white hover:bg-blue-700">提交反馈</button>
    <p id="fbMsg" class="hidden text-sm"></p>
</form>
<script>
document.getElementById('fbForm').addEventListener('submit', function (e) {
    e.preventDefault();
    var msg = document.getElementById('fbMsg');
    fetch('/api/feedback', {method: 'POST', body: new FormData(this)}).then(function (r) { return r.json(); }).then(function (r) {
        msg.classList.remove('hidden');
        msg.textContent = r.msg;
        msg.className = 'text-sm ' + (r.ok ? 'text-green-600' : 'text-red-600');
        if (r.ok) document.getElementById('fbForm').reset();
    }).catch(function () {
        msg.classList.remove('hidden'); msg.textContent = '提交失败，请稍后重试'; msg.className = 'text-sm text-red-600';
    });
});
</script>
