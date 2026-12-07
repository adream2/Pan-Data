<?php /** @var string $q */ ?>
<h1 class="mb-2 text-2xl font-bold">投稿资源</h1>
<p class="mb-6 text-sm text-slate-500">提交公开分享链接，审核通过后展示。请如实填写，重复资源会自动识别。</p>
<form id="submitForm" class="max-w-2xl space-y-4 rounded-2xl border border-slate-200 bg-white p-6">
    <div>
        <label class="mb-1 block text-sm font-medium" for="title">资源标题 <span class="text-red-500">*</span></label>
        <input id="title" name="title" required maxlength="200" placeholder="例如：某某课程 全集"
               class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none focus:border-blue-500">
    </div>
    <div>
        <label class="mb-1 block text-sm font-medium" for="share_url">分享链接 <span class="text-red-500">*</span></label>
        <input id="share_url" name="share_url" required type="url" maxlength="500" placeholder="https://pan.quark.cn/s/..."
               class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none focus:border-blue-500">
    </div>
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="mb-1 block text-sm font-medium" for="pwd">提取码</label>
            <input id="pwd" name="pwd" maxlength="40" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none focus:border-blue-500">
        </div>
        <div>
            <label class="mb-1 block text-sm font-medium" for="type">资源类型</label>
            <select id="type" name="type" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                <?php foreach (['other' => '其他', 'movie' => '影视', 'duanju' => '短剧', 'course' => '课程', 'ebook' => '电子书', 'software' => '软件', 'music' => '音乐', 'game' => '游戏'] as $k => $v): ?>
                <option value="<?= e($k) ?>"><?= e($v) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
    <div>
        <label class="mb-1 block text-sm font-medium" for="note">备注</label>
        <textarea id="note" name="note" rows="3" maxlength="500" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none focus:border-blue-500"></textarea>
    </div>
    <div class="hidden" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></div>
    <button type="submit" class="rounded-lg bg-blue-600 px-6 py-2.5 text-sm font-medium text-white hover:bg-blue-700">提交投稿</button>
    <p id="submitMsg" class="hidden text-sm"></p>
</form>
<script>
document.getElementById('submitForm').addEventListener('submit', function (e) {
    e.preventDefault();
    var msg = document.getElementById('submitMsg');
    var data = new FormData(this);
    fetch('/submit', {method: 'POST', body: data}).then(function (r) { return r.json(); }).then(function (r) {
        msg.classList.remove('hidden');
        msg.textContent = r.msg;
        msg.className = 'text-sm ' + (r.ok ? 'text-green-600' : 'text-red-600');
        if (r.ok) document.getElementById('submitForm').reset();
    }).catch(function () {
        msg.classList.remove('hidden'); msg.textContent = '提交失败，请稍后重试'; msg.className = 'text-sm text-red-600';
    });
});
</script>
