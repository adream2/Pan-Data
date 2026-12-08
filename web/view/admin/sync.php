<?php
/** @var array $state @var array|null $indexInfo @var array $counts @var bool $lock @var string $sourceError @var array $shardProgress */
?>
<div class="grid gap-4 md:grid-cols-3">
    <?php foreach ($counts as $k => $v): ?>
        <div class="rounded-lg border border-slate-200 bg-white p-4">
            <div class="text-xs text-slate-500"><?= e(['resources' => '资源总数', 'quark' => '夸克资源', 'fts' => '索引条数'][$k]) ?></div>
            <div class="mt-1 text-2xl font-semibold"><?= number_format((int) $v) ?></div>
        </div>
    <?php endforeach; ?>
</div>

<section class="mt-6 rounded-lg border <?= $sourceError !== '' ? 'border-rose-200 bg-rose-50/50' : 'border-emerald-200 bg-emerald-50/40' ?> p-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 class="text-sm font-semibold">数据源连通性</h2>
            <p class="mt-1 text-xs <?= $sourceError !== '' ? 'text-rose-700' : 'text-emerald-700' ?>">
                <?php if ($sourceError !== ''): ?>
                    <?= e($sourceError) ?>
                <?php else: ?>
                    仓库连接正常<?= $indexInfo ? '，导出于 ' . e((string) ($indexInfo['generated_at'] ?? '')) : '' ?>
                <?php endif; ?>
            </p>
            <p class="mt-1 text-xs text-slate-500">
                分片追平：<?= (int) ($shardProgress['local'] ?? 0) ?> / <?= (int) ($shardProgress['remote'] ?? 0) ?>
                <?php if (($shardProgress['remote'] ?? 0) > ($shardProgress['local'] ?? 0)): ?>
                    （下次同步会一次补齐）
                <?php endif; ?>
            </p>
            <?php if ($sourceError !== ''): ?>
                <p class="mt-2 text-xs text-slate-500">连不上时到「站点设置 → 数据源」填代理或 Token；匿名接口每小时限 60 次请求。</p>
            <?php endif; ?>
        </div>
    </div>
</section>

<section class="mt-6 rounded-lg border border-blue-200 bg-blue-50/50 p-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 class="text-sm font-semibold">定时在线同步（推荐）</h2>
            <p class="mt-1 text-xs text-slate-600">强制从 GitHub 仓库拉取最新数据，忽略本地种子。系统按生成时间自动判断哪些分片有变化，只拉变化的部分，按 id 幂等更新。</p>
            <p class="mt-2 text-xs text-slate-500">已在「运维中心 → 自动任务」生成 <code class="rounded bg-white px-1">数据同步</code> 链接与循环脚本，在 1Panel 计划任务里粘贴即可全自动。<strong>同步频率完全由你在 cron 里决定</strong>（数据源更新不频繁，建议每 2 小时或更长一次即可）。为避免单次请求超时，每轮只拉一批分片（默认 8 个），多轮自动追平；右侧按钮会循环调用直到全部完成并显示进度。</p>
        </div>
        <button id="onlineSyncBtn" class="rounded bg-blue-600 px-4 py-2 text-sm text-white hover:bg-blue-700">立即在线同步</button>
    </div>
    <div id="onlineSyncMsg" class="mt-3 hidden rounded px-3 py-2 text-sm"></div>
    <div class="mt-3 h-1.5 w-full rounded-full bg-slate-100"><div id="onlineSyncBar" class="h-1.5 rounded-full bg-blue-500 transition-all" style="width:0%"></div></div>
</section>

<div class="mt-6 grid gap-6 lg:grid-cols-2">
    <section class="rounded-lg border border-slate-200 bg-white p-5">
        <h2 class="text-sm font-semibold">增量同步（本地种子）</h2>
        <p class="mt-2 text-xs text-slate-500">分批导入本地 <code class="rounded bg-slate-100 px-1">data/</code> 种子数据（安装向导用）。生产环境日常更新请用上方「立即在线同步」。同步状态保存在 storage/sync_state.json。</p>
        <dl class="mt-4 space-y-1 text-sm">
            <?php if ($state !== []): foreach ($state as $k => $v): ?>
                <div class="flex justify-between"><dt class="text-slate-500"><?= e($k) ?></dt><dd><?= e(is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE)) ?></dd></div>
            <?php endforeach; else: ?><p class="text-slate-400">尚无同步记录</p><?php endif; ?>
        </dl>
        <?php if ($indexInfo): ?>
            <p class="mt-3 text-xs text-slate-400">数据源生成时间：<?= e($indexInfo['generated_at'] ?? '') ?></p>
        <?php endif; ?>
        <div class="mt-5 flex items-center gap-3">
            <button id="syncBtn" class="rounded bg-blue-600 px-4 py-2 text-sm text-white">开始同步</button>
            <button id="ftsBtn" class="rounded border border-slate-300 px-4 py-2 text-sm">重建索引</button>
            <span id="syncMsg" class="text-sm text-slate-500"><?= $lock ? '同步锁存在，可能有任务运行' : '' ?></span>
        </div>
        <div class="mt-3 h-1.5 w-full rounded-full bg-slate-100"><div id="syncBar" class="h-1.5 rounded-full bg-blue-500 transition-all" style="width:0%"></div></div>
    </section>

    <section class="rounded-lg border border-slate-200 bg-white p-5">
        <h2 class="text-sm font-semibold">云端采集</h2>
        <p class="mt-2 text-xs text-slate-500">触发采集仓库的 GitHub Actions 工作流。需在数据源设置里配置带 actions:write 权限的 Token。</p>
        <div class="mt-4 rounded bg-slate-50 p-3 text-xs text-slate-500">
            采集仓库：<?= e((string) setting('source.github_repo', '未配置')) ?><br>
            Token：<?= (string) setting('source.github_token', '') !== '' ? '已配置' : '未配置' ?>
        </div>
        <button id="triggerBtn" class="mt-4 rounded bg-slate-800 px-4 py-2 text-sm text-white">触发采集</button>
        <span id="triggerMsg" class="ml-2 text-sm text-slate-500"></span>
        <p class="mt-4 text-xs text-slate-400">采集完成后需再执行一次增量同步，数据才会进入本站。</p>
    </section>
</div>

<script>
(function () {
  var obtn = document.getElementById('onlineSyncBtn');
  var omsg = document.getElementById('onlineSyncMsg');
  if (!obtn) return;
  var bar = document.getElementById('onlineSyncBar');
  obtn.addEventListener('click', function () {
    if (!confirm('从 GitHub 在线同步？系统会自动分批拉取，直到全部追平（变化多时可能需要几分钟）。')) return;
    obtn.disabled = true;
    omsg.className = 'mt-3 rounded bg-slate-50 px-3 py-2 text-sm text-slate-500';
    omsg.classList.remove('hidden');
    bar.style.width = '0%';
    var round = 0, total = 0, done = 0;
    function next() {
      round++;
      omsg.textContent = '正在拉取第 ' + round + ' 批' + (total ? '（共 ' + total + ' 个变化分片）' : '') + '…';
      bar.style.width = Math.min(95, (round * 7)) + '%';
      post('/admin/ops/run', {task: 'sync'}, function (j) {
        var res = j.result || {};
        total = total || (parseInt(res.todo_total, 10) || 0);
        var left = parseInt(res.remaining, 10) || 0;
        done = total ? (total - left) : round;
        if (left > 0) {
          omsg.textContent = '已同步 ' + done + ' / ' + total + ' 个分片，还剩 ' + left + ' 个，继续…';
          bar.style.width = Math.min(95, (total ? (done / total * 100) : (round * 7))) + '%';
          return next();
        }
        bar.style.width = '100%';
        omsg.textContent = j.msg || '同步完成';
        omsg.className = 'mt-3 rounded bg-emerald-50 px-3 py-2 text-sm text-emerald-700';
        obtn.disabled = false;
      }, function (j) {
        bar.style.width = '0%';
        omsg.textContent = (j && j.msg) || '同步失败';
        omsg.className = 'mt-3 rounded bg-rose-50 px-3 py-2 text-sm text-rose-700';
        obtn.disabled = false;
      });
    }
    next();
  });
})();
function loop(n) {
  post('/admin/sync/run', {n: n}, function (j) {
    document.getElementById('syncMsg').textContent = j.msg || ('已处理分片 ' + n);
    document.getElementById('syncBar').style.width = Math.min(100, (n + 1) * 4) + '%';
    if (!j.done && n < 40) return loop(n + 1);
    document.getElementById('syncMsg').textContent = '同步完成';
  }, function (j) { document.getElementById('syncMsg').textContent = j.msg || '同步失败'; });
}
document.getElementById('syncBtn').addEventListener('click', function () {
  if (!confirm('开始增量同步？')) return;
  this.disabled = true;
  loop(0);
});
document.getElementById('ftsBtn').addEventListener('click', function () {
  post('/admin/sync/ftsRebuild', {}, function (j) { document.getElementById('syncMsg').textContent = '索引已重建：' + j.rows + ' 条'; });
});
document.getElementById('triggerBtn').addEventListener('click', function () {
  post('/admin/sync/trigger', {}, function () { document.getElementById('triggerMsg').textContent = '已触发'; }, function (j) { document.getElementById('triggerMsg').textContent = j.msg; });
});
</script>
