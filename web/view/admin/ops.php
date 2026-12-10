<?php
/**
 * 可视化运维中心
 * @var array $diag @var array $urls @var array $backups @var array $keyStatus
 * @var string $driver @var bool $promoOpen @var array $logs
 * @var array $pantry @var string $webmasterIp @var string $myIp @var string $errorLog
 */
$cards = [
    ['transfer', '处理拉新队列', '消费待转存任务，生成 1 天分享链接。有人访问时已自动执行，这里是手动补跑', '立即处理', 'blue'],
    ['promo', '自动选品补货', '按近 7 天热度选资源入队。日常无需手动，详情页被访问时会按需补货', '立即选品', 'blue'],
    ['sync', '数据同步（GitHub）', '强制在线拉取最新数据，只导入变化的分片', '立即同步', 'blue'],
    ['daily', '每日重置', '重置网盘账号每日额度，清理过期频次记录。每天首个访问已自动执行', '立即重置', 'slate'],
    ['aggregate', '统计聚合', '统计在搜索/访问时已实时写入，这里只做明细清理，日常无需手动', '立即聚合', 'slate'],
    ['fts', '重建搜索索引', '按当前资源表重建 FTS5 全文索引', '重建索引', 'slate'],
    ['backup', '数据库备份', '在线备份到 storage/backup，保留最近 14 份', '立即备份', 'slate'],
    ['all', '全部自动任务', '一次执行队列消费 + 额度重置 + 统计聚合', '全部执行', 'emerald'],
];
?>
<section class="rounded-lg border border-slate-200 bg-white p-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 class="text-sm font-semibold">系统健康自检</h2>
            <p class="mt-1 text-xs text-slate-500">部署后先看这里，全绿即可使用；不用登录服务器敲命令。</p>
        </div>
        <button id="diagBtn" class="rounded border border-slate-300 px-3 py-1.5 text-sm hover:bg-slate-50">重新检测</button>
    </div>
    <div id="diagBanner" class="mt-4 rounded px-3 py-2 text-sm <?= $diag['ok'] ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' ?>">
        <?= $diag['ok'] ? '全部通过' : '有 ' . ($diag['total'] - $diag['pass']) . ' 项未通过' ?>（<?= (int) $diag['pass'] ?>/<?= (int) $diag['total'] ?>）· 拉新模式：<?= e($driver) ?>
    </div>
    <div id="diagList" class="mt-4 grid gap-2 md:grid-cols-2">
        <?php foreach ($diag['items'] as $item): ?>
            <div class="flex items-start gap-2 text-sm">
                <span class="mt-0.5 font-semibold <?= $item['ok'] ? 'text-emerald-600' : 'text-rose-600' ?>"><?= $item['ok'] ? '✓' : '!' ?></span>
                <div class="min-w-0">
                    <div><?= e($item['label']) ?></div>
                    <?php if ($item['detail'] !== ''): ?><div class="break-all text-xs text-slate-400"><?= e($item['detail']) ?></div><?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<?php if ($errorLog !== ''): ?>
<section class="mt-6 rounded-lg border border-rose-200 bg-rose-50/50 p-5">
    <h2 class="text-sm font-semibold text-rose-700">最近一次维护异常</h2>
    <p class="mt-1 text-xs text-rose-600">这里是从 storage/logs/ops_error.log 读出的完整异常；同步失败时先看这段。</p>
    <pre class="mt-3 max-h-64 overflow-auto whitespace-pre-wrap break-all rounded bg-white p-3 text-xs text-slate-700"><?= e($errorLog) ?></pre>
</section>
<?php endif; ?>

<section class="mt-6 rounded-lg border border-slate-200 bg-white p-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 class="text-sm font-semibold">拉新环境</h2>
            <p class="mt-1 text-xs text-slate-500">当前：<span class="font-semibold <?= $driver === 'http' ? 'text-emerald-700' : 'text-amber-700' ?>"><?= $driver === 'http' ? '生产（真实夸克 HTTP 直连）' : ($driver === 'cli' ? '旧 CLI' : '模拟（Mock）') ?></span>。切换立即生效，不用改配置、不用重启。</p>
        </div>
    </div>
    <div class="mt-3 flex flex-wrap gap-2">
        <button data-mode="http" class="rounded px-3 py-1.5 text-sm text-white <?= $driver === 'http' ? 'bg-emerald-600 ring-2 ring-emerald-200' : 'bg-slate-800 hover:bg-slate-700' ?>">切换到生产（真实网盘）</button>
        <button data-mode="mock" class="rounded px-3 py-1.5 text-sm <?= $driver === 'mock' ? 'border border-amber-400 bg-amber-50 text-amber-800 ring-2 ring-amber-100' : 'border border-slate-300 hover:bg-slate-50' ?>">切换到模拟（演示）</button>
    </div>
    <p class="mt-3 text-xs text-slate-500">切到生产前请确认：① 下方「账号凭证加密密钥」已就绪；② 在「网盘账号」里用真实夸克账号完成授权。模拟授权产生的凭证在生产模式不可用，需要重新授权。</p>
    <div id="modeMsg" class="mt-3 hidden rounded px-3 py-2 text-sm"></div>
</section>

<section class="mt-6">
    <h2 class="text-sm font-semibold">一键维护</h2>
    <p class="mt-1 text-xs text-slate-500">点按钮即执行，结果即时显示在下方，并记入运维日志。</p>
    <div class="mt-3 grid gap-4 md:grid-cols-2 lg:grid-cols-3">
        <?php foreach ($cards as [$key, $cardTitle, $desc, $btn, $color]): ?>
            <div class="rounded-lg border border-slate-200 bg-white p-4">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-semibold"><?= e($cardTitle) ?></h3>
                    <?php if ($key === 'transfer' && !$promoOpen): ?><span class="rounded bg-amber-50 px-1.5 py-0.5 text-xs text-amber-700">拉新未开启</span><?php endif; ?>
                </div>
                <p class="mt-2 min-h-10 text-xs text-slate-500"><?= e($desc) ?></p>
                <button data-task="<?= e($key) ?>" class="mt-3 rounded px-3 py-1.5 text-sm text-white <?= $color === 'blue' ? 'bg-blue-600 hover:bg-blue-700' : ($color === 'emerald' ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-slate-800 hover:bg-slate-700') ?>"><?= e($btn) ?></button>
            </div>
        <?php endforeach; ?>
        <div class="rounded-lg border border-dashed border-rose-200 bg-white p-4">
            <h3 class="text-sm font-semibold text-rose-700">清空统计明细</h3>
            <p class="mt-2 min-h-10 text-xs text-slate-500">仅当旧口径数据混入时执行，不可恢复；不影响资源与账号。</p>
            <button data-task="reset_stats" class="mt-3 rounded border border-rose-300 px-3 py-1.5 text-sm text-rose-700 hover:bg-rose-50">清空统计</button>
        </div>
    </div>
    <div id="runMsg" class="mt-3 hidden rounded px-3 py-2 text-sm"></div>
</section>

<div class="mt-6 grid gap-6 lg:grid-cols-2">
    <section class="rounded-lg border border-slate-200 bg-white p-5">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h2 class="text-sm font-semibold">自动任务（无需命令行）</h2>
                <p class="mt-1 text-xs text-slate-500">只需在 1Panel 配数据同步；队列可选兜底，其余已改为访问时自动执行。</p>
            </div>
        </div>
        <div class="mt-3 rounded border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-800">
            以下三件事已改为「有人访问网站时自动做」，不用配 cron：每日重置（当天首个请求）、统计聚合（实时写入，无需定时任务）、选品补货（详情页被访问时按需入队）。转存队列在有人访问后也会顺带消费；只有站点长期没人访问时才需要下面的队列兜底链接。
        </div>
        <ol class="mt-3 list-decimal space-y-1 pl-5 text-xs text-slate-500">
            <li>进入 1Panel → 计划任务 → 新建任务</li>
            <li>数据同步：任务类型选「执行脚本」，粘贴下方循环脚本（一次追平全部分片）；或选「URL 请求」每 2 小时触发一次，每次拉一批、多轮自动追平</li>
            <li>队列兜底：任务类型选「URL 请求」，粘贴对应链接，保存并启用</li>
        </ol>
        <div class="mt-4 space-y-3">
            <?php foreach ($urls as $u): ?>
                <div class="rounded border border-slate-200 p-3">
                    <div class="flex items-center justify-between text-sm">
                        <span class="font-medium"><?= e($u['label']) ?> <span class="ml-1 rounded px-1.5 py-0.5 text-[10px] <?= $u['tag'] === '必配' ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500' ?>"><?= e($u['tag']) ?></span></span>
                        <span class="rounded bg-slate-100 px-2 py-0.5 text-xs text-slate-500"><?= e($u['freq']) ?></span>
                    </div>
                    <div class="mt-2 flex gap-2">
                        <input readonly value="<?= e($u['url']) ?>" class="min-w-0 flex-1 rounded border border-slate-200 bg-slate-50 px-2 py-1.5 text-xs text-slate-600">
                        <button data-copy="<?= e($u['url']) ?>" class="shrink-0 rounded bg-blue-600 px-3 py-1.5 text-xs text-white hover:bg-blue-700">复制</button>
                    </div>
                    <?php if (!empty($u['script'])): ?>
                        <p class="mt-2 text-xs text-slate-500">分批同步：每次只拉一批（默认 8 个分片），一次请求不会超时。下面的循环脚本已带浏览器 UA（Cloudflare 会拦 curl 默认 UA）：</p>
                        <div class="mt-1 flex gap-2">
                            <input readonly value="<?= e($u['script']) ?>" class="min-w-0 flex-1 rounded border border-slate-200 bg-slate-50 px-2 py-1.5 text-xs text-slate-600">
                            <button data-copy="<?= e($u['script']) ?>" class="shrink-0 rounded border border-slate-300 px-3 py-1.5 text-xs hover:bg-slate-50">复制</button>
                        </div>
                        <p class="mt-2 text-xs text-slate-500">
                            <span class="font-medium text-rose-700">站点套了 Cloudflare 请用这条 CLI 直连脚本</span>——容器内 php think 不经过 nginx/CF，一条命令内部循环追平全部变化分片。按实际改容器名（PHP84）与站点目录。
                        </p>
                        <div class="mt-1 flex gap-2">
                            <input readonly value="<?= e($u['cli_script'] ?? '') ?>" class="min-w-0 flex-1 rounded border border-rose-200 bg-rose-50 px-2 py-1.5 text-xs text-rose-700">
                            <button data-copy="<?= e($u['cli_script'] ?? '') ?>" class="shrink-0 rounded border border-rose-300 px-3 py-1.5 text-xs text-rose-700 hover:bg-rose-50">复制</button>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="mt-4 flex items-center gap-3 border-t border-slate-100 pt-3">
            <button id="rotateBtn" class="rounded border border-slate-300 px-3 py-1.5 text-xs hover:bg-slate-50">重置链接密钥</button>
            <span class="text-xs text-slate-400">重置后旧链接立即失效，需重新复制</span>
        </div>
    </section>

    <div class="space-y-6">
        <section class="rounded-lg border border-slate-200 bg-white p-5">
            <h2 class="text-sm font-semibold">账号凭证加密密钥</h2>
            <p class="mt-1 text-xs text-slate-500">用于加密网盘授权 token。密钥丢失会导致所有已授权账号需重新授权。</p>
            <div class="mt-3 rounded bg-slate-50 px-3 py-2 text-sm">
                当前来源：<span class="font-medium <?= $keyStatus['ok'] ? 'text-emerald-700' : 'text-rose-700' ?>"><?= e($keyStatus['source']) ?></span>
            </div>
            <?php if ($keyStatus['needGenerate']): ?>
                <button id="keyBtn" class="mt-3 rounded bg-slate-800 px-3 py-1.5 text-xs text-white">一键生成密钥</button>
                <span class="ml-2 text-xs text-slate-400">写入 storage/oauth.key，不随打包分发</span>
            <?php else: ?>
                <p class="mt-3 text-xs text-slate-400">已就绪，无需操作。</p>
            <?php endif; ?>
        </section>

        <section class="rounded-lg border border-slate-200 bg-white p-5">
            <h2 class="text-sm font-semibold">数据库备份与恢复</h2>
            <p class="mt-1 text-xs text-slate-500">点「立即备份」生成新备份；恢复前会自动备份当前库，可随时回退。</p>
            <div class="mt-3 divide-y divide-slate-100 text-sm">
                <?php foreach ($backups as $b): ?>
                    <div class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span class="text-xs text-slate-600"><?= e($b['time']) ?> · <?= e((string) $b['size']) ?> MB</span>
                        <span class="flex gap-3">
                            <a href="/admin/ops/download?name=<?= e($b['name']) ?>" class="text-blue-600 hover:underline">下载</a>
                            <button data-restore="<?= e($b['name']) ?>" class="text-rose-600 hover:underline">恢复到此</button>
                        </span>
                    </div>
                <?php endforeach; ?>
                <?php if ($backups === []): ?><p class="py-3 text-xs text-slate-400">暂无备份</p><?php endif; ?>
            </div>
            <details class="mt-3 border-t border-slate-100 pt-3">
                <summary class="cursor-pointer text-xs text-slate-500">上传备份文件恢复（&lt;200MB）</summary>
                <form id="uploadRestore" class="mt-3 space-y-2" enctype="multipart/form-data">
                    <input type="file" name="backup" accept=".sqlite,.db" class="block w-full text-xs text-slate-600">
                    <button type="submit" class="rounded bg-rose-600 px-3 py-1.5 text-xs text-white hover:bg-rose-700">上传并恢复</button>
                </form>
            </details>
            <div id="restoreMsg" class="mt-3 hidden rounded px-3 py-2 text-xs"></div>
        </section>

        <section class="rounded-lg border <?= $pantry['needClean'] ? 'border-amber-400 bg-amber-50' : 'border-slate-200 bg-white' ?> p-5">
            <h2 class="text-sm font-semibold">网盘中转目录</h2>
            <p class="mt-1 text-xs text-slate-500">转存副本永久留在管理员夸克账号的 <code class="rounded bg-slate-100 px-1">/拉新中转</code> 目录，官方无删除接口，需你在夸克 App 里定期手动清空。</p>
            <div class="mt-3 rounded bg-slate-50 px-3 py-2 text-sm">
                累计转存 <span class="font-semibold"><?= (int) $pantry['total'] ?></span> 份 · 上次记录清理：<?= $pantry['cleanedAt'] !== '' ? e($pantry['cleanedAt']) : '尚未记录' ?>
            </div>
            <?php if ($pantry['needClean']): ?>
                <p class="mt-2 text-xs text-amber-700">已积累 <?= (int) $pantry['since'] ?> 份未清理，建议尽快在夸克 App 清空该目录。</p>
            <?php endif; ?>
            <button id="markPantryBtn" class="mt-3 rounded border border-slate-300 px-3 py-1.5 text-xs hover:bg-slate-50">我已在夸克 App 清空，记录一下</button>
        </section>

        <section class="rounded-lg border border-slate-200 bg-white p-5">
            <h2 class="text-sm font-semibold">站长 IP（统计排除）</h2>
            <p class="mt-1 text-xs text-slate-500">排除你自己的访问，避免污染搜索热度和选品数据。当前访问 IP：<code class="rounded bg-slate-100 px-1"><?= e($myIp) ?></code></p>
            <div class="mt-3 rounded bg-slate-50 px-3 py-2 text-sm">
                已设置：<span class="font-medium <?= $webmasterIp !== '' ? 'text-emerald-700' : 'text-amber-700' ?>"><?= $webmasterIp !== '' ? e($webmasterIp) : '未设置' ?></span>
            </div>
            <?php if ($webmasterIp === ''): ?>
                <button id="fillIpBtn" class="mt-3 rounded bg-slate-800 px-3 py-1.5 text-xs text-white">一键填入当前 IP</button>
            <?php else: ?>
                <p class="mt-3 text-xs text-slate-400">需修改可到「站点设置」手动编辑。</p>
            <?php endif; ?>
        </section>
    </div>
</div>

<section class="mt-6 rounded-lg border border-slate-200 bg-white p-5">
    <h2 class="text-sm font-semibold">最近运维记录</h2>
    <div class="mt-3 overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-3 py-2">时间</th><th class="px-3 py-2">来源</th><th class="px-3 py-2">结果</th><th class="px-3 py-2">内容</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($logs as $l): ?>
                    <tr>
                        <td class="px-3 py-2 text-xs text-slate-500"><?= e($l['created_at']) ?></td>
                        <td class="px-3 py-2"><?= e($l['kind']) ?></td>
                        <td class="px-3 py-2"><?= (int) $l['ok'] === 1 ? '<span class="text-emerald-600">成功</span>' : '<span class="text-rose-600">失败</span>' ?></td>
                        <td class="px-3 py-2 text-xs text-slate-600"><?= e($l['message']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($logs === []): ?><tr><td colspan="4" class="px-3 py-6 text-center text-xs text-slate-400">暂无运维记录</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<script>
(function () {
  var msg = document.getElementById('runMsg');
  function esc(s) { var d = document.createElement('div'); d.textContent = String(s == null ? '' : s); return d.innerHTML; }
  function show(text, ok) {
    msg.className = 'mt-3 rounded px-3 py-2 text-sm ' + (ok ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700');
    msg.textContent = text;
    msg.classList.remove('hidden');
  }
  document.querySelectorAll('[data-task]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var task = btn.getAttribute('data-task');
      if (task === 'reset_stats' && !confirm('确认清空全部统计明细？此操作不可恢复。')) return;
      btn.disabled = true;
      msg.textContent = '正在执行…';
      msg.className = 'mt-3 rounded bg-slate-50 px-3 py-2 text-sm text-slate-500';
      msg.classList.remove('hidden');
      post('/admin/ops/run', {task: task}, function (j) { show(j.msg || '执行完成', true); btn.disabled = false; }, function (j) { show(j.msg || '执行失败', false); btn.disabled = false; });
    });
  });
  document.getElementById('diagBtn').addEventListener('click', function () {
    var btn = this;
    btn.disabled = true;
    post('/admin/ops/diagnose', {}, function (j) {
      var d = j.diag;
      document.getElementById('diagBanner').className = 'mt-4 rounded px-3 py-2 text-sm ' + (d.ok ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700');
      document.getElementById('diagBanner').textContent = (d.ok ? '全部通过' : '有 ' + (d.total - d.pass) + ' 项未通过') + '（' + d.pass + '/' + d.total + '）· 拉新模式：' + <?= json_encode($driver, JSON_UNESCAPED_UNICODE) ?>;
      document.getElementById('diagList').innerHTML = d.items.map(function (i) {
        return '<div class="flex items-start gap-2 text-sm"><span class="mt-0.5 font-semibold ' + (i.ok ? 'text-emerald-600' : 'text-rose-600') + '">' + (i.ok ? '✓' : '!') + '</span><div class="min-w-0"><div>' + esc(i.label) + '</div>' + (i.detail ? '<div class="break-all text-xs text-slate-400">' + esc(i.detail) + '</div>' : '') + '</div></div>';
      }).join('');
      btn.disabled = false;
    }, function (j) { show(j.msg || '检测失败', false); btn.disabled = false; });
  });
  document.querySelectorAll('[data-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var text = btn.getAttribute('data-copy');
      var done = function () { var old = btn.textContent; btn.textContent = '已复制'; setTimeout(function () { btn.textContent = old; }, 1500); };
      if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(text).then(done, function () { fallback(text, done); });
      else fallback(text, done);
    });
  });
  function fallback(text, done) {
    var ta = document.createElement('textarea');
    ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
    document.body.appendChild(ta); ta.select();
    try { document.execCommand('copy'); done(); } catch (e) { alert('复制失败，请手动选中链接'); }
    document.body.removeChild(ta);
  }
  var modeMsg = document.getElementById('modeMsg');
  document.querySelectorAll('[data-mode]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var m = btn.getAttribute('data-mode');
      var tip = m === 'http'
        ? '切换到生产后将调用真实夸克接口，模拟授权的账号需要重新授权。确认继续？'
        : '切换到模拟模式，不会产生真实分享链接。确认继续？';
      if (!confirm(tip)) return;
      btn.disabled = true;
      modeMsg.textContent = '正在切换…';
      modeMsg.className = 'mt-3 rounded bg-slate-50 px-3 py-2 text-sm text-slate-500';
      modeMsg.classList.remove('hidden');
      post('/admin/ops/switchMode', {mode: m}, function (j) {
        modeMsg.textContent = j.msg || '切换成功';
        modeMsg.className = 'mt-3 rounded bg-emerald-50 px-3 py-2 text-sm text-emerald-700';
        btn.disabled = false;
        setTimeout(function () { location.reload(); }, 700);
      }, function (j) {
        modeMsg.textContent = j.msg || '切换失败';
        modeMsg.className = 'mt-3 rounded bg-rose-50 px-3 py-2 text-sm text-rose-700';
        btn.disabled = false;
      });
    });
  });
  var rotate = document.getElementById('rotateBtn');
  if (rotate) rotate.addEventListener('click', function () {
    if (!confirm('重置后旧的定时任务链接会全部失效，确认继续？')) return;
    post('/admin/ops/rotateToken', {}, function () { location.reload(); });
  });
  var key = document.getElementById('keyBtn');
  if (key) key.addEventListener('click', function () {
    post('/admin/ops/ensureKey', {}, function (j) { alert(j.msg || '已生成'); location.reload(); }, function (j) { alert(j.msg || '生成失败'); });
  });
  var restoreMsg = document.getElementById('restoreMsg');
  function showRestore(text, ok) {
    restoreMsg.textContent = text;
    restoreMsg.className = 'mt-3 rounded px-3 py-2 text-xs ' + (ok ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700');
    restoreMsg.classList.remove('hidden');
  }
  document.querySelectorAll('[data-restore]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (!confirm('确认恢复到此备份？当前数据库会先自动备份，然后被覆盖。')) return;
      post('/admin/ops/restore', {name: btn.getAttribute('data-restore')}, function (j) {
        showRestore('恢复成功：' + (j.msg || ''), true);
        setTimeout(function () { location.reload(); }, 1200);
      }, function (j) { showRestore(j.msg || '恢复失败', false); });
    });
  });
  var uploadForm = document.getElementById('uploadRestore');
  if (uploadForm) uploadForm.addEventListener('submit', function (e) {
    e.preventDefault();
    if (!confirm('确认用上传的备份覆盖当前数据库？会先自动备份。')) return;
    var fd = new FormData(uploadForm);
    fd.append('csrf_token', window.CSRF);
    fetch('/admin/ops/restore', {method: 'POST', body: fd, headers: {'X-Requested-With': 'XMLHttpRequest'}})
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j.ok) { showRestore('恢复成功：' + (j.msg || ''), true); setTimeout(function () { location.reload(); }, 1200); }
        else showRestore(j.msg || '恢复失败', false);
      })
      .catch(function (err) { showRestore('网络错误：' + err, false); });
  });
  var markPantry = document.getElementById('markPantryBtn');
  if (markPantry) markPantry.addEventListener('click', function () {
    post('/admin/ops/markPantry', {}, function (j) { alert(j.msg || '已记录'); location.reload(); });
  });
  var fillIp = document.getElementById('fillIpBtn');
  if (fillIp) fillIp.addEventListener('click', function () {
    post('/admin/ops/fillIp', {}, function (j) { alert(j.msg || '已填入'); location.reload(); });
  });
})();
</script>
