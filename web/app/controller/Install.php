<?php
declare(strict_types=1);

namespace app\controller;

use app\BaseController;
use think\Response;

/**
 * 浏览器安装向导（复刻原版 install.php，三步：环境自检 → 站点信息+管理员 → 分批 AJAX 导数）。
 * 未安装时前台/后台由 CheckInstalled 中间件引导到这里。
 */
class Install extends BaseController
{
    public function index(): Response
    {
        if (($_GET['ajax'] ?? '') === 'import') {
            return $this->ajaxImport();
        }

        $installed = installer_installed();
        $step = (string) input('get.step', 'checks');
        $errors = [];
        $doneUser = '';

        if (!$installed && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'finish') {
            csrf_check();
            $errors = installer_finish(
                (string) input('post.site_name', ''),
                (string) input('post.site_url', ''),
                (string) input('post.username', ''),
                (string) input('post.password', ''),
                (string) input('post.repo_proxy', ''),
                (string) input('post.repo_token', '')
            );
            if ($errors === []) {
                return redirect('/install?step=import');
            }
            $step = 'setup';
        }

        /* ---------------- 已安装 ---------------- */
        if ($installed && $step !== 'import') {
            return $this->page('已安装', $this->steps(3)
                . '<div class="rounded-xl bg-white p-6 shadow-sm">'
                . '<h1 class="text-base font-semibold text-slate-800">站点已经安装过了</h1>'
                . '<p class="mt-2 text-sm leading-6 text-slate-500">'
                . '重复运行安装向导不会重建数据。要重装请先删除 <code class="rounded bg-slate-100 px-1">storage/app.sqlite</code>，'
                . '或者用 <code class="rounded bg-slate-100 px-1">php think reset:password</code> 重置管理员密码。</p>'
                . '<div class="mt-5 flex flex-wrap gap-2">'
                . '<a class="btn" href="/admin">进入后台</a>'
                . '<a class="btn-ghost inline-flex items-center" href="/">打开前台</a>'
                . '</div></div>');
        }

        /* ---------------- 第 3 步：导入数据 ---------------- */
        if ($step === 'import') {
            if (!$installed) {
                return redirect('/install');
            }
            if (current_admin() === null) {
                return redirect('/admin/login');
            }
            $csrf = csrf_token();
            $body = $this->steps(3)
                . '<div class="rounded-xl bg-white p-6 shadow-sm">'
                . '<h1 class="text-base font-semibold text-slate-800">导入数据</h1>'
                . '<p class="mt-2 text-sm leading-6 text-slate-500">正在从数据仓库分批拉取：先热数据（最近 90 天），再逐个历史分片。'
                . '全程约 5~15 分钟。<b class="text-slate-700">过程中请不要关闭页面</b>，'
                . '关闭了也不要紧——重新打开本页可以继续，已导入的部分不会重复。</p>'
                . '<div class="mt-5"><div class="h-2 w-full overflow-hidden rounded-full bg-slate-100">'
                . '<div id="bar" class="h-full w-0 rounded-full bg-blue-600 transition-all duration-300"></div></div>'
                . '<p id="status" class="mt-2 text-xs text-slate-500">准备中…</p>'
                . '<p id="detail" class="mt-1 text-[11px] text-slate-400"></p></div>'
                . '<div id="log" class="mt-4 max-h-48 overflow-auto rounded-lg bg-slate-50 p-3 font-mono text-[11px] leading-relaxed text-slate-500"></div>'
                . '<div class="mt-5 flex flex-wrap items-center gap-2">'
                . '<button id="start" class="btn" type="button">开始导入</button>'
                . '<a id="next" class="btn-soft hidden items-center" href="/admin">进入后台</a>'
                . '<button id="retry" class="btn-soft hidden" type="button">重试这一步</button>'
                . '<a class="hidden text-xs text-blue-600 hover:underline" id="fixlink" href="/admin/settings">去设置里配置代理 / Token</a>'
                . '<a class="text-xs text-slate-400 hover:text-slate-600" href="/" target="_blank">先去前台看看</a>'
                . '</div></div>'
                . '<script>
var CSRF = ' . json_encode($csrf) . ';
var step = 0, running = false;
var bar = document.getElementById("bar"), status = document.getElementById("status"),
    detail = document.getElementById("detail"), log = document.getElementById("log"),
    startBtn = document.getElementById("start"), nextBtn = document.getElementById("next"),
    retryBtn = document.getElementById("retry");

function addLog(text, cls) {
  var p = document.createElement("div");
  p.textContent = text;
  if (cls) p.className = cls;
  log.appendChild(p);
  log.scrollTop = log.scrollHeight;
}

async function runStep() {
  if (step === 0) {
    status.textContent = "正在下载最近 90 天的热数据（约 6MB）…";
    detail.textContent = "这一步取决于服务器到 GitHub 的带宽，慢的时候要 1~3 分钟";
    bar.classList.add("animate-pulse");
  } else {
    status.textContent = "正在拉取第 " + (step + 1) + " 步…";
    detail.textContent = "";
    bar.classList.remove("animate-pulse");
  }
  var res, data;
  try {
    res = await fetch("/install?ajax=import", {
      method: "POST",
      headers: {"content-type": "application/x-www-form-urlencoded"},
      body: new URLSearchParams({step: String(step), _csrf: CSRF})
    });
    data = await res.json();
  } catch (e) {
    status.textContent = "网络中断";
    addLog("请求失败：" + e.message, "text-rose-600");
    retryBtn.classList.remove("hidden");
    running = false;
    return;
  }
  if (!data.ok) {
    status.textContent = "这一步失败了";
    addLog("✗ " + (data.label || ("第 " + (step + 1) + " 步")) + "：" + (data.error || "未知错误"), "text-rose-600");
    retryBtn.classList.remove("hidden");
    document.getElementById("fixlink").classList.remove("hidden");
    running = false;
    return;
  }
  bar.classList.remove("animate-pulse");
  var pct = Math.round(((step + 1) / data.total) * 100);
  bar.style.width = pct + "%";
  detail.textContent = (step + 1) + " / " + data.total + " · " + pct + "%";
  addLog("✓ " + data.label + "：新增 " + data.insert + "，更新 " + data.update + "（未变 " + data.same + "）");
  step++;
  if (data.done) {
    if (data.fts) addLog("已建立搜索索引：" + data.fts + " 条");
    status.textContent = "全部导入完成，共 " + data.total + " 批";
    bar.style.width = "100%";
    nextBtn.classList.remove("hidden");
    startBtn.classList.add("hidden");
    running = false;
    return;
  }
  runStep();
}

startBtn.addEventListener("click", function () {
  if (running) return;
  running = true;
  startBtn.classList.add("hidden");
  retryBtn.classList.add("hidden");
  runStep();
});
retryBtn.addEventListener("click", function () {
  if (running) return;
  running = true;
  retryBtn.classList.add("hidden");
  runStep();
});
</script>';
            return $this->page('导入数据', $body);
        }

        /* ---------------- 第 2 步：站点信息 ---------------- */
        if ($step === 'setup') {
            $checks = installer_env_checks();
            if (!installer_env_ok($checks)) {
                return redirect('/install?step=checks');
            }
            $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? 'https' : 'http';
            $guessUrl = preg_match('/^[A-Za-z0-9\.\-]+(:\d+)?$/', $host) ? $scheme . '://' . $host : '';

            $errHtml = '';
            foreach ($errors as $err) {
                $errHtml .= '<li>' . e($err) . '</li>';
            }
            $body = $this->steps(2)
                . ($errHtml !== '' ? '<div class="mb-4 rounded-lg bg-rose-50 px-4 py-3 text-sm text-rose-700 ring-1 ring-rose-200"><ul class="list-inside list-disc space-y-1">' . $errHtml . '</ul></div>' : '')
                . '<form method="post" class="rounded-xl bg-white p-6 shadow-sm"><input type="hidden" name="_csrf" value="' . csrf_token() . '">'
                . '<input type="hidden" name="action" value="finish">'
                . '<h1 class="text-base font-semibold text-slate-800">站点信息</h1>'
                . '<div class="mt-4 space-y-4">'
                . '<div><label class="mb-1 block text-[11px] font-medium text-slate-500">站点名称</label>'
                . '<input class="input" name="site_name" value="' . e((string) ($_POST['site_name'] ?? '盘搜')) . '" required maxlength="40"></div>'
                . '<div><label class="mb-1 block text-[11px] font-medium text-slate-500">站点完整地址</label>'
                . '<input class="input" name="site_url" value="' . e((string) ($_POST['site_url'] ?? $guessUrl)) . '" placeholder="https://pansou.example.com">'
                . '<p class="mt-1 text-[11px] text-slate-400">用于 sitemap 与 canonical。带协议、不带结尾斜杠；有 CDN 时请填真实域名</p></div>'
                . '<hr class="border-slate-100">'
                . '<div><label class="mb-1 block text-[11px] font-medium text-slate-500">管理员账号</label>'
                . '<input class="input" name="username" value="' . e((string) ($_POST['username'] ?? 'admin')) . '" required minlength="2" autocomplete="username"></div>'
                . '<div><label class="mb-1 block text-[11px] font-medium text-slate-500">密码</label>'
                . '<input class="input" type="password" name="password" required minlength="8" autocomplete="new-password">'
                . '<p class="mt-1 text-[11px] text-slate-400">至少 8 位。忘密码时用 <code class="rounded bg-slate-100 px-1">php think reset:password</code> 改</p></div>'
                . '</div>'
                . '<details class="mt-5 rounded-lg bg-slate-50 p-3">'
                . '<summary class="cursor-pointer select-none text-xs font-medium text-slate-600">数据拉取设置（服务器连不上 GitHub 时填）</summary>'
                . '<div class="mt-3 space-y-3">'
                . '<div><label class="mb-1 block text-[11px] font-medium text-slate-500">拉取代理</label>'
                . '<input class="input" name="repo_proxy" value="' . e((string) ($_POST['repo_proxy'] ?? '')) . '" placeholder="http://127.0.0.1:7890">'
                . '<p class="mt-1 text-[11px] text-slate-400">境内服务器基本连不上 api.github.com，需要代理才能导入数据</p></div>'
                . '<div><label class="mb-1 block text-[11px] font-medium text-slate-500">GitHub Token（可选）</label>'
                . '<input class="input font-mono text-[11px]" type="password" name="repo_token" autocomplete="off" placeholder="ghp_… 只需要 public_repo 读权限">'
                . '<p class="mt-1 text-[11px] text-slate-400">匿名每小时 60 次请求，带 Token 是 5000 次</p></div>'
                . '</div></details>'
                . '<div class="mt-6 flex items-center gap-2"><button class="btn" type="submit">完成安装</button>'
                . '<a class="text-xs text-slate-400 hover:text-slate-600" href="/install?step=checks">返回上一步</a></div>'
                . '</form>';
            return $this->page('站点信息', $body);
        }

        /* ---------------- 第 1 步：环境检查 ---------------- */
        $checks = installer_env_checks();
        $allOk = installer_env_ok($checks);
        $rows = '';
        foreach ($checks as $c) {
            $isError = $c['level'] === 'error' && !$c['ok'];
            $isWarn = $c['level'] === 'warn' && !$c['ok'];
            $icon = $c['ok']
                ? '<span class="text-emerald-600">✓</span>'
                : ($isError ? '<span class="text-rose-600">✗</span>' : '<span class="text-amber-500">!</span>');
            $rows .= '<tr class="border-b border-slate-100 last:border-0">'
                . '<td class="py-2.5 pr-3 text-sm text-slate-700">' . $icon . ' ' . e($c['name']) . '</td>'
                . '<td class="py-2.5 pr-3 text-xs ' . ($isError ? 'text-rose-600' : ($isWarn ? 'text-amber-600' : 'text-slate-500')) . '">' . e($c['value']) . '</td>'
                . '<td class="py-2.5 text-[11px] text-slate-400">' . e($c['note'] !== '' ? $c['note'] : $c['need']) . '</td></tr>';
        }

        $body = $this->steps(1)
            . '<div class="rounded-xl bg-white p-6 shadow-sm">'
            . '<h1 class="text-base font-semibold text-slate-800">环境检查</h1>'
            . '<p class="mt-1 text-xs text-slate-400">下面标红的项必须解决，标黄的可以继续</p>'
            . '<table class="mt-4 w-full text-left">' . $rows . '</table>'
            . '<div class="mt-6 flex items-center gap-3">'
            . ($allOk
                ? '<a class="btn" href="/install?step=setup">下一步：填写站点信息</a>'
                : '<a class="btn pointer-events-none opacity-50" href="#">请先修复上面的问题</a>')
            . '<a class="text-xs text-slate-400 hover:text-slate-600" href="/install?step=checks">重新检测</a>'
            . '</div></div>';

        return $this->page('环境检查', $body);
    }

    /* ---------------- AJAX：分批导入 ---------------- */

    protected function ajaxImport(): Response
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return json(['ok' => false, 'error' => '只接受 POST'], 405);
        }
        if (!hash_equals((string) ($_SESSION['_csrf'] ?? ''), (string) ($_POST['_csrf'] ?? ''))) {
            return json(['ok' => false, 'error' => '会话已过期，刷新页面重试'], 419);
        }
        if (!installer_installed() || current_admin() === null) {
            return json(['ok' => false, 'error' => '请先完成安装并登录后台'], 403);
        }
        $step = max(0, (int) input('post.step', 0));
        return json(installer_import_step($step));
    }

    /* ---------------- 页面外壳与步骤条（原版复刻） ---------------- */

    protected function page(string $title, string $body): Response
    {
        $t = e($title);
        $html = <<<HTML
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>{$t}</title>
<link rel="stylesheet" href="/assets/app.css?v=1">
</head>
<body class="min-h-screen bg-slate-100 text-slate-800">
<div class="mx-auto max-w-2xl px-4 py-10">
  <div class="mb-6 flex items-center gap-2">
    <svg class="size-8" viewBox="0 0 32 32" fill="none" aria-hidden="true">
      <rect x="2" y="2" width="28" height="28" rx="8" fill="#2563eb"/>
      <path d="M10 20.5V11.5h6.2a4.5 4.5 0 1 1 0 9H10Z" stroke="#fff" stroke-width="2.2" stroke-linejoin="round"/>
      <circle cx="16.4" cy="16" r="1.6" fill="#fff"/>
    </svg>
    <div><div class="text-base font-semibold">盘搜 · 安装向导</div>
    <div class="text-[11px] text-slate-400">三步完成，不需要命令行</div></div>
  </div>
{$body}
  <p class="mt-8 text-center text-[11px] text-slate-400">安装完成后本向导自动锁定（重复访问会提示已安装）</p>
</div>
</body>
</html>
HTML;
        return Response::create($html, 'html');
    }

    protected function steps(int $current): string
    {
        $labels = [1 => '环境检查', 2 => '站点信息', 3 => '导入数据'];
        $out = '<ol class="mb-5 flex items-center gap-2 text-[11px]">';
        foreach ($labels as $i => $label) {
            $active = $i === $current;
            $passed = $i < $current;
            $cls = $active ? 'bg-blue-600 text-white' : ($passed ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200' : 'bg-white text-slate-400 ring-1 ring-slate-200');
            $out .= '<li class="flex items-center gap-1.5 rounded-full px-2.5 py-1 ' . $cls . '">'
                . '<span class="font-mono">' . ($passed ? '✓' : $i) . '</span>' . e($label) . '</li>';
            if ($i < 3) {
                $out .= '<li class="h-px w-4 bg-slate-200"></li>';
            }
        }
        return $out . '</ol>';
    }
}
