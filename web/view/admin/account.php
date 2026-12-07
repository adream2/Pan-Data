<?php /** @var array $rows @var string $driverMode */ ?>
<div class="mb-4 rounded-lg border border-slate-200 bg-white p-4">
    <form id="addForm" class="flex flex-wrap items-end gap-3 text-sm">
        <label>备注<input name="label" required placeholder="如：主号-1" class="mt-1 rounded border border-slate-300 px-2 py-1.5"></label>
        <label>权重<input name="weight" type="number" value="10" min="1" max="100" class="mt-1 w-20 rounded border border-slate-300 px-2 py-1.5"></label>
        <label>每日额度<input name="daily_limit" type="number" value="200" min="1" class="mt-1 w-28 rounded border border-slate-300 px-2 py-1.5"></label>
        <button class="rounded bg-slate-800 px-4 py-1.5 text-white">添加账号</button>
    </form>
    <p class="mt-2 text-xs text-slate-400">
        驱动模式：<strong><?= ['mock' => '模拟（验证用，不产生真实分享）', 'cli' => '夸克官方 CLI（需 node）'][$driverMode] ?? 'PHP 原生直连官方接口' ?></strong>。
        <?php if ($driverMode === 'mock'): ?>
            点击账号行的「授权」，在弹窗里点「一键完成模拟授权」即可，无需访问外部链接。
        <?php elseif ($driverMode === 'cli'): ?>
            点击「获取授权链接」，在浏览器完成授权后把授权码粘贴回弹窗即可。
        <?php else: ?>
            点击「授权」→「获取授权链接」→ 打开授权页完成夸克登录，本站会自动检测并保存凭证，**不用手动复制授权码**。
        <?php endif; ?>
        凭证 AES-256-GCM 加密存储，密钥不入库。
    </p>
</div>

<div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
    <table class="w-full text-left text-sm">
        <thead class="bg-slate-50 text-xs uppercase text-slate-500">
            <tr><th class="px-3 py-2">ID</th><th class="px-3 py-2">备注</th><th class="px-3 py-2">凭证</th><th class="px-3 py-2">权重</th><th class="px-3 py-2">今日额度</th><th class="px-3 py-2">状态</th><th class="px-3 py-2">最后成功</th><th class="px-3 py-2">操作</th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td class="px-3 py-2 text-slate-400">#<?= (int) $r['id'] ?></td>
                    <td class="px-3 py-2"><?= e($r['label']) ?></td>
                    <td class="px-3 py-2"><?= $r['token_status'] === '正常' ? '<span class="text-emerald-600">正常</span>' : '<span class="text-amber-600">' . e($r['token_status']) . '</span>' ?></td>
                    <td class="px-3 py-2"><?= (int) $r['weight'] ?></td>
                    <td class="px-3 py-2"><?= (int) $r['used_today'] ?> / <?= (int) $r['daily_limit'] ?></td>
                    <td class="px-3 py-2"><?= $r['status'] === 'active' ? '<span class="text-emerald-600">启用</span>' : '<span class="text-slate-400">' . e($r['status']) . '</span>' ?></td>
                    <td class="px-3 py-2 text-xs text-slate-500"><?= e($r['last_success_at'] ?: '—') ?></td>
                    <td class="px-3 py-2 whitespace-nowrap">
                        <button onclick="authorize(<?= (int) $r['id'] ?>)" class="text-blue-600 hover:underline">授权</button>
                        <button onclick="toggle(<?= (int) $r['id'] ?>)" class="ml-2 text-slate-600 hover:underline">切换</button>
                        <button onclick="del(<?= (int) $r['id'] ?>)" class="ml-2 text-rose-600 hover:underline">删除</button>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($rows === []): ?><tr><td colspan="8" class="px-3 py-8 text-center text-slate-400">暂无账号，添加一个开始</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>

<!-- 授权向导弹窗 -->
<div id="authModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40">
    <div class="w-full max-w-lg rounded-xl bg-white p-5 shadow-xl">
        <div class="flex items-center justify-between">
            <h3 class="text-lg font-semibold">网盘账号授权</h3>
            <span id="authAccountLabel" class="text-xs text-slate-400"></span>
        </div>

        <?php if ($driverMode === 'mock'): ?>
            <div class="mt-3 rounded bg-amber-50 p-3 text-xs text-amber-700">
                当前为<strong>模拟模式</strong>，没有真实 OAuth 页面。点击下面按钮即可完成模拟授权，不产生真实网盘凭证。
            </div>
            <button id="mockAuthBtn" class="mt-4 rounded bg-blue-600 px-4 py-2 text-sm text-white hover:bg-blue-700">一键完成模拟授权</button>
        <?php else: ?>
            <p class="mt-2 text-xs text-slate-500">
                1. 点「获取授权链接」；2. 在新窗口完成夸克登录授权；3. 本站每 2 秒自动检测，成功后自动保存凭证，<strong>无需复制授权码</strong>。
            </p>
            <button id="getUrlBtn" class="mt-3 rounded bg-blue-600 px-4 py-2 text-sm text-white hover:bg-blue-700">获取授权链接</button>
            <div id="authLinkBox" class="mt-3 hidden rounded border border-slate-200 bg-slate-50 p-3">
                <a id="authUrl" href="#" target="_blank" rel="noopener" class="break-all text-sm text-blue-600 hover:underline"></a>
                <p id="pollStatus" class="mt-2 text-xs text-slate-500">等待授权…</p>
            </div>
            <details class="mt-4 border-t border-slate-100 pt-3">
                <summary class="cursor-pointer text-xs text-slate-500">自动检测失败？手动粘贴授权码</summary>
                <label class="mt-3 block text-sm">授权码
                    <input id="authCode" class="mt-1 w-full rounded border border-slate-300 px-2 py-1.5" placeholder="从授权页复制的 agent_auth_code">
                </label>
                <button id="submitAuth" class="mt-2 rounded border border-slate-300 px-3 py-1.5 text-sm">提交授权码</button>
            </details>
        <?php endif; ?>

        <div class="mt-4 flex justify-end">
            <button onclick="closeModal()" class="rounded border border-slate-300 px-4 py-1.5 text-sm">关闭</button>
        </div>
    </div>
</div>

<script>
(function () {
  var currentAccount = 0;
  var pollTimer = null;
  var pollCount = 0;
  var MAX_POLL = 90; // 2 秒一次，最多 3 分钟

  function $(id) { return document.getElementById(id); }
  function stopPoll() { if (pollTimer) { clearTimeout(pollTimer); pollTimer = null; } }

  document.getElementById('addForm').addEventListener('submit', function (e) {
    e.preventDefault();
    post('/admin/account/add', Object.fromEntries(new FormData(e.target).entries()), function () { location.reload(); });
  });

  window.authorize = function (id) {
    currentAccount = id;
    stopPoll();
    pollCount = 0;
    var code = $('authCode'); if (code) code.value = '';
    var box = $('authLinkBox'); if (box) box.classList.add('hidden');
    var st = $('pollStatus'); if (st) st.textContent = '';
    var a = $('authUrl'); if (a) { a.href = '#'; a.textContent = ''; }
    var label = $('authAccountLabel'); if (label) label.textContent = '账号 #' + id;
    $('authModal').classList.remove('hidden');
    $('authModal').classList.add('flex');
  };

  window.closeModal = function () {
    stopPoll();
    $('authModal').classList.add('hidden');
    $('authModal').classList.remove('flex');
  };

  window.toggle = function (id) { post('/admin/account/toggle', {id: id}, function () { location.reload(); }); };
  window.del = function (id) {
    if (confirm('确认删除账号？')) post('/admin/account/delete', {id: id}, function () { location.reload(); });
  };

  var mockBtn = $('mockAuthBtn');
  if (mockBtn) mockBtn.addEventListener('click', function () {
    mockBtn.disabled = true;
    post('/admin/account/callback', {id: currentAccount, code: 'mock123'}, function () {
      alert('模拟授权完成');
      location.reload();
    }, function (j) { mockBtn.disabled = false; alert(j.msg || '授权失败'); });
  });

  var getUrlBtn = $('getUrlBtn');
  if (getUrlBtn) getUrlBtn.addEventListener('click', function () {
    getUrlBtn.disabled = true;
    post('/admin/account/authorize', {id: currentAccount}, function (d) {
      getUrlBtn.disabled = false;
      if (!d.url) { alert('未获取到授权链接'); return; }
      var a = $('authUrl');
      a.href = d.url; a.textContent = '打开夸克授权页 ↗';
      $('authLinkBox').classList.remove('hidden');
      $('pollStatus').textContent = '请在打开的页面完成登录授权，本站会自动检测…';
      pollCount = 0;
      pollNext();
    }, function (j) { getUrlBtn.disabled = false; alert(j.msg || '获取授权链接失败'); });
  });

  function pollNext() {
    if (pollCount >= MAX_POLL) {
      $('pollStatus').textContent = '检测超时。请确认已在授权页完成操作，或点下方手动粘贴授权码。';
      return;
    }
    pollCount++;
    pollTimer = setTimeout(function () {
      post('/admin/account/poll', {id: currentAccount}, function (d) {
        if (d.pending) {
          $('pollStatus').textContent = '等待授权…（' + pollCount + '/' + MAX_POLL + '）';
          pollNext();
        } else {
          stopPoll();
          alert('授权成功');
          location.reload();
        }
      }, function (j) {
        stopPoll();
        $('pollStatus').textContent = (j.msg || '检测失败') + '，可手动粘贴授权码重试。';
      });
    }, 2000);
  }

  var submitAuth = $('submitAuth');
  if (submitAuth) submitAuth.addEventListener('click', function () {
    var code = $('authCode').value.trim();
    if (!code) { alert('请填写授权码'); return; }
    stopPoll();
    submitAuth.disabled = true;
    post('/admin/account/callback', {id: currentAccount, code: code}, function () {
      alert('授权成功');
      location.reload();
    }, function (j) { submitAuth.disabled = false; alert(j.msg || '授权失败'); });
  });
})();
</script>
