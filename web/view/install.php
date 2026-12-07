<?php
/** @var array $checks @var bool $envOk @var array $repo */
?>
<main class="mx-auto max-w-2xl px-6 py-12">
    <h1 class="text-2xl font-semibold">PANSOU 安装向导</h1>
    <p class="mt-2 text-sm text-slate-500">上传解压 → 打开浏览器 → 点几下 → 站点可用，全程无需 SSH 或敲命令。</p>

    <section class="mt-6 rounded-lg border border-slate-200 bg-white p-6">
        <h2 class="text-sm font-semibold">1. 环境自检</h2>
        <div class="mt-3 space-y-1.5">
            <?php foreach ($checks as $c): ?>
                <div class="flex items-start gap-2 text-sm">
                    <span class="mt-0.5 font-semibold <?= $c['ok'] ? 'text-emerald-600' : ($c['level'] === 'error' ? 'text-rose-600' : 'text-amber-500') ?>">
                        <?= $c['ok'] ? '✓' : '!' ?>
                    </span>
                    <div class="min-w-0">
                        <span><?= e($c['name']) ?></span>
                        <span class="text-xs text-slate-400">— <?= e($c['value']) ?></span>
                        <?php if (!$c['ok']): ?>
                            <div class="text-xs <?= $c['level'] === 'error' ? 'text-rose-600' : 'text-amber-600' ?>"><?= e($c['note']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="mt-6 rounded-lg border border-slate-200 bg-white p-6">
        <h2 class="text-sm font-semibold">2. 站点与数据源</h2>
        <p class="mt-1 text-xs text-slate-500">数据来自项目的采集仓库 <code class="rounded bg-slate-100 px-1"><?= e($repo['github']) ?></code>（<?= e($repo['branch']) ?> 分支）。境内服务器直连 GitHub 通常不通，建议填代理。</p>
        <form id="install-form" class="mt-4 space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="block text-sm font-medium" for="admin">管理员用户名</label>
                    <input id="admin" value="admin" class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block text-sm font-medium" for="password">管理员密码</label>
                    <input id="password" type="password" class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
                    <p class="mt-1 text-xs text-slate-400">至少 6 位</p>
                </div>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="block text-sm font-medium" for="proxy">数据仓库代理<span class="font-normal text-slate-400">（选填）</span></label>
                    <input id="proxy" value="<?= e($repo['proxy']) ?>" placeholder="http://127.0.0.1:7890" class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
                    <p class="mt-1 text-xs text-slate-400">连不上 GitHub 时填；支持 http/socks5</p>
                </div>
                <div>
                    <label class="block text-sm font-medium" for="gh_token">GitHub Token<span class="font-normal text-slate-400">（选填）</span></label>
                    <input id="gh_token" type="password" value="<?= e($repo['token']) ?>" placeholder="gho_..." class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
                    <p class="mt-1 text-xs text-slate-400">匿名每小时 60 次请求，填 Token 可提到 5000 次</p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <button type="button" id="probeBtn" class="rounded border border-slate-300 px-4 py-2 text-sm">测试数据源连接</button>
                <button type="button" id="start" class="rounded bg-slate-800 px-4 py-2 text-sm text-white <?= $envOk ? '' : 'opacity-50' ?>" <?= $envOk ? '' : 'disabled title="环境自检未通过"' ?>>开始安装</button>
                <span id="probeMsg" class="text-sm text-slate-500"></span>
            </div>
        </form>

        <div id="progress" class="mt-6 hidden">
            <div class="h-2 w-full overflow-hidden rounded bg-slate-100">
                <div id="bar" class="h-full w-0 bg-slate-700 transition-all"></div>
            </div>
            <p id="status" class="mt-2 text-sm text-slate-500">准备中…</p>
        </div>
        <div id="result" class="mt-4 hidden rounded p-3 text-sm"></div>
    </section>
</main>

<script>
(function () {
    var btn = document.getElementById('start');
    var probeBtn = document.getElementById('probeBtn');
    var probeMsg = document.getElementById('probeMsg');
    var progress = document.getElementById('progress');
    var bar = document.getElementById('bar');
    var status = document.getElementById('status');
    var result = document.getElementById('result');

    function post(step, extra) {
        var body = 'step=' + encodeURIComponent(step);
        if (extra) {
            for (var k in extra) body += '&' + encodeURIComponent(k) + '=' + encodeURIComponent(extra[k]);
        }
        return fetch('/install/ajax', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest'},
            body: body
        }).then(function (r) {
            return r.text().then(function (text) {
                var j;
                try { j = JSON.parse(text); } catch (e) {
                    // 通常是 FPM/nginx 超时或 PHP 致命错误返回了 HTML 错误页。
                    // 不要抛 "Unexpected token '<'"，给站长看得懂的提示。
                    var plain = text.replace(/<script[\s\S]*?<\/script>/gi, ' ')
                        .replace(/<style[\s\S]*?<\/style>/gi, ' ')
                        .replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 300);
                    throw new Error('服务器返回了错误页（HTTP ' + r.status + '）：' + (plain || '内容为空') +
                        '。多为 PHP 执行超时或内存不足；稍后重试，或在后台「运维中心」手动继续。');
                }
                return j;
            });
        });
    }

    function fail(msg) {
        result.className = 'mt-4 rounded bg-red-50 p-3 text-sm text-red-700';
        result.textContent = msg;
        result.classList.remove('hidden');
    }

    function field(id) { return document.getElementById(id).value.trim(); }

    if (probeBtn) probeBtn.addEventListener('click', function () {
        probeBtn.disabled = true;
        probeMsg.textContent = '正在连接 GitHub 数据仓库…';
        // 先保存代理/Token 再探测：需要在 schema 之后才有 settings 表，
        // 未安装时用临时内存配置探测，故 probe 直接读表单参数
        fetch('/install/ajax', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest'},
            body: 'step=probe&proxy=' + encodeURIComponent(field('proxy')) + '&gh_token=' + encodeURIComponent(field('gh_token'))
        }).then(function (r) { return r.json(); }).then(function (r) {
            probeMsg.textContent = r.msg || '';
            probeMsg.className = 'text-sm ' + (r.ok ? 'text-emerald-600' : 'text-rose-600');
            probeBtn.disabled = false;
        }).catch(function (e) {
            probeMsg.textContent = '探测失败：' + e.message;
            probeBtn.disabled = false;
        });
    });

    if (!btn) return;

    function done() {
        bar.style.width = '95%';
        status.textContent = '完成安装…';
        return post('done').then(function (r) {
            if (!r.ok) throw new Error(r.msg);
            bar.style.width = '100%';
            status.textContent = '安装完成';
            result.className = 'mt-4 rounded bg-green-50 p-3 text-sm text-green-700';
            result.textContent = '安装完成，请访问首页。';
            result.classList.remove('hidden');
        });
    }

    // 数据可能已导入完但卡在最后一步；给一个「直接完成」入口，不强迫重来
    function offerRetry(msg) {
        fail(msg + ' 数据若已导入，可直接完成安装。');
        var link = document.createElement('button');
        link.type = 'button';
        link.textContent = '直接完成安装';
        link.className = 'mt-2 rounded bg-slate-800 px-3 py-1.5 text-sm text-white';
        link.addEventListener('click', function () {
            link.disabled = true;
            done().catch(function (e) { fail(e.message || '完成失败'); link.disabled = false; });
        });
        result.appendChild(link);
    }

    btn.addEventListener('click', function () {
        var admin = field('admin');
        var password = document.getElementById('password').value;
        if (!admin || password.length < 6) { fail('用户名必填，密码至少 6 位'); return; }
        btn.disabled = true;
        progress.classList.remove('hidden');
        bar.style.width = '5%';
        status.textContent = '初始化数据库…';

        post('schema', {
            admin: admin, password: password,
            proxy: field('proxy'), gh_token: field('gh_token')
        }).then(function (r) {
            if (!r.ok) throw new Error(r.msg);
            bar.style.width = '10%';
            status.textContent = '从 GitHub 拉取资源数据（分批进行）…';
            return importNext(0, 0);
        }).then(function () {
            return done();
        }).catch(function (e) {
            offerRetry(e.message || '安装失败');
            btn.disabled = false;
        });

        // 每批失败重试 2 次；分片拉取失败（如个别文件 404）跳过继续，不中断安装
        function importNext(n, attempts) {
            return post('import', {n: n, online: '1'}).then(function (r) {
                if (!r.ok && attempts < 2 && /超时|失败|网络|拉取|error/i.test(r.msg || '')) {
                    status.textContent = '第 ' + (n + 1) + ' 批失败，重试 ' + (attempts + 1) + '/2…';
                    return importNext(n, attempts + 1);
                }
                var steps = Math.max(2, r.steps || 40);
                var pct = 10 + Math.round((n / steps) * 80);
                bar.style.width = Math.min(90, pct) + '%';
                status.textContent = '第 ' + (n + 1) + '/' + steps + ' 批：' + r.msg + '（已导入 ' + r.total + ' 条）';
                if (r.done) return true;
                return importNext(r.n, 0);
            }).catch(function (e) {
                if (attempts < 2) {
                    status.textContent = '第 ' + (n + 1) + ' 批出错，重试 ' + (attempts + 1) + '/2…';
                    return importNext(n, attempts + 1);
                }
                throw e;
            });
        }
    });
})();
</script>
