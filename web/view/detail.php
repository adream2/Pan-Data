<?php
/** @var array $r @var array $mirrors @var array $versions @var array $fact @var array|null $promoLink */
$status = (string) ($r['status'] ?? 'unchecked');
$hasPromo = is_array($promoLink) && !empty($promoLink['url']);
$mainUrl = $hasPromo ? (string) $promoLink['url'] : (string) ($r['share_url'] ?? '');
$mainPwd = $hasPromo ? (string) ($promoLink['passcode'] ?? '') : (string) ($r['pwd'] ?? '');
// 有拉新链接时，原始链接退到备用区；备用数 = mirrors + 1
$backupCount = count($mirrors) + ($hasPromo ? 1 : 0);
?>
<?= \app\service\InjectService::ad('detail_top') ?>

<article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
    <div class="mb-3 flex flex-wrap items-center gap-2 text-xs">
        <span class="rounded bg-blue-50 px-2 py-0.5 text-blue-700"><?= e(type_label((string) $r['type'])) ?></span>
        <span class="rounded bg-slate-100 px-2 py-0.5 text-slate-600"><?= e(provider_label((string) $r['provider'])) ?></span>
        <?php if (!empty($r['year'])): ?><span class="text-slate-500"><?= (int) $r['year'] ?> 年</span><?php endif; ?>
        <span class="rounded px-2 py-0.5 <?= $status === 'invalid' ? 'bg-red-50 text-red-600' : 'bg-green-50 text-green-700' ?>"><?= e(status_label($status)) ?></span>
        <?php if (!empty($r['channel'])): ?>
            <a class="ml-auto text-blue-600 hover:underline" href="/channel/<?= e($r['channel']) ?>">来源：<?= e($r['channel']) ?></a>
        <?php endif; ?>
    </div>

    <h1 class="text-2xl font-bold leading-snug text-slate-900 sm:text-3xl"><?= e($r['title']) ?></h1>
    <?php if (!empty($r['desc'])): ?>
        <p class="mt-3 whitespace-pre-line text-sm leading-relaxed text-slate-600"><?= e($r['desc']) ?></p>
    <?php endif; ?>

    <dl class="mt-6 grid gap-3 rounded-xl bg-slate-50 p-4 text-sm sm:grid-cols-2">
        <div><dt class="text-slate-500">网盘类型</dt><dd class="mt-0.5 font-medium"><?= e(provider_label((string) $r['provider'])) ?></dd></div>
        <div><dt class="text-slate-500">提取码</dt><dd class="mt-0.5 font-medium"><code id="pwd" class="rounded bg-white px-2 py-1"><?= e($mainPwd ?: '无') ?></code><?php if ($mainPwd): ?><button type="button" class="ml-2 text-blue-600 hover:underline" data-copy="pwd">复制</button><?php endif; ?></dd></div>
        <div class="sm:col-span-2"><dt class="text-slate-500">分享链接</dt>
            <dd class="mt-0.5 break-all"><a id="shareUrl" class="text-blue-600 hover:underline" href="<?= e($mainUrl) ?>" target="_blank" rel="nofollow noopener"><?= e($mainUrl) ?></a>
                <button type="button" class="ml-2 text-blue-600 hover:underline" data-copy="shareUrl">复制</button></dd>
        </div>
        <div><dt class="text-slate-500">更新时间</dt><dd class="mt-0.5"><?= e(substr((string) ($r['updated_at'] ?? ''), 0, 10)) ?></dd></div>
        <div><dt class="text-slate-500">备用链接</dt><dd class="mt-0.5"><?= $backupCount ?> 个</dd></div>
    </dl>

    <div class="mt-6 flex flex-wrap gap-3">
        <a class="rounded-lg border border-slate-300 px-5 py-2.5 text-sm text-slate-700 hover:border-blue-500" href="/s/<?= e($r['id']) ?>/feedback">反馈失效 / 举报</a>
        <a class="rounded-lg border border-slate-300 px-5 py-2.5 text-sm text-slate-700 hover:border-blue-500" href="/submit">投稿资源</a>
    </div>

    <?php if ($backupCount > 0): ?>
    <section class="mt-8">
        <h2 class="mb-3 text-lg font-semibold">备用链接</h2>
        <div class="divide-y divide-slate-100 rounded-xl border border-slate-200">
            <?php if ($hasPromo): ?>
            <div class="flex flex-wrap items-center gap-3 px-4 py-3 text-sm">
                <span class="rounded bg-slate-100 px-2 py-0.5 text-xs"><?= e(provider_label((string) ($r['provider'] ?? 'unknown'))) ?></span>
                <span class="min-w-0 flex-1 truncate"><a class="text-blue-600 hover:underline" href="<?= e((string) ($r['share_url'] ?? '')) ?>" target="_blank" rel="nofollow noopener"><?= e((string) ($r['share_url'] ?? '')) ?></a></span>
                <?php if (!empty($r['pwd'])): ?><code class="rounded bg-slate-50 px-2 py-1 text-xs"><?= e($r['pwd']) ?></code><?php endif; ?>
                <span class="rounded bg-blue-50 px-2 py-0.5 text-xs text-blue-600">原始链接</span>
            </div>
            <?php endif; ?>
            <?php foreach ($mirrors as $m): ?>
            <?php if (!is_array($m)) continue; ?>
            <div class="flex flex-wrap items-center gap-3 px-4 py-3 text-sm">
                <span class="rounded bg-slate-100 px-2 py-0.5 text-xs"><?= e(provider_label((string) ($m['provider'] ?? 'unknown'))) ?></span>
                <span class="min-w-0 flex-1 truncate"><a class="text-blue-600 hover:underline" href="<?= e((string) ($m['share_url'] ?? '')) ?>" target="_blank" rel="nofollow noopener"><?= e((string) ($m['share_url'] ?? '')) ?></a></span>
                <?php if (!empty($m['pwd'])): ?><code class="rounded bg-slate-50 px-2 py-1 text-xs"><?= e($m['pwd']) ?></code><?php endif; ?>
                <?php if (($m['status'] ?? '') === 'invalid'): ?><span class="text-xs text-red-500">失效</span><?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($versions): ?>
    <section class="mt-8">
        <h2 class="mb-3 text-lg font-semibold">同系列资源</h2>
        <div class="grid gap-2 sm:grid-cols-2">
            <?php foreach ($versions as $v): ?>
            <a class="truncate rounded-lg border border-slate-200 px-3 py-2 text-sm hover:border-blue-400" href="/s/<?= e($v['id']) ?>">
                <?= e($v['title']) ?><?php if (!empty($v['episode'])): ?> <span class="text-slate-400">第<?= (int) $v['episode'] ?>集</span><?php endif; ?>
            </a>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <section class="mt-8 rounded-xl bg-slate-50 p-4">
        <h2 class="mb-2 text-sm font-semibold text-slate-700">资源信息</h2>
        <p class="text-sm leading-relaxed text-slate-600"><?= e($fact['text']) ?></p>
    </section>
</article>

<?= \app\service\InjectService::ad('detail_bottom') ?>

<script>
document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-copy]');
    if (!btn) return;
    var el = document.getElementById(btn.dataset.copy);
    if (!el) return;
    var text = el.textContent.trim();
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(function () {
            var old = btn.textContent; btn.textContent = '已复制';
            setTimeout(function () { btn.textContent = old; }, 1500);
        });
    }
});
// 分享链接点击埋点（无感拉新：用户点主链接即计入）
var shareLink = document.getElementById('shareUrl');
if (shareLink) shareLink.addEventListener('click', function () {
    fetch('/api/track', {method: 'POST', headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({kind: 'share_click', resource_id: <?= json_encode((string) $r['id']) ?>})});
});
</script>
