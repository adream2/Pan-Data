# PANSOU Web3 详细设计

> 版本：v1.0 / 2026-12-07
> 状态：已定稿，可直接开工
> 原则：完全放弃旧 `web/` 代码，零参考、从零实现。2026-12-07 已用新代码完整替换 `web/` 目录，旧站归档于项目外。

---

## 1. 已确认决策

| 项 | 决策 |
|---|---|
| 框架 | ThinkPHP 8.1（PHP 8.4 容器现成） |
| 数据库 | SQLite，WAL 模式，FTS5 trigram 全文索引 |
| 前端 | TailwindCSS 4，服务端渲染，原生 JS 交互，不上 Vue |
| 代码位置 | `web/`（已替换旧站；旧版归档在项目外） |
| 数据源 | GitHub `adream2/Pan-Data` 分支 `data`，自己写导入器，数据协议照旧 |
| 拉新平台 | 夸克网盘 |
| 网盘接口 | 官方 Skill（OAuth），转存 + 建 1 天有效公开分享 |
| Cookie | **不用**。不做撤销分享、不做删除副本、不做半小时清理 |
| 归因 | 用户访问管理员账号生成的分享链接即计入，不埋邀请码 |
| GEO | 生成式引擎优化（llms.txt / 事实摘要 / FAQ / AI 爬虫放行） |

**已知代价**：分享链接 24 小时自然失效；转存副本永久留在管理员账号里占空间，官方 API 无删除能力，只能管理员定期在夸克 App 里手动清空“拉新中转”目录。

---

## 2. 架构

```
访客浏览器 ─┐
            ├→ 前台（SSR + Tailwind）→ 应用服务层 → SQLite
AI/搜索爬虫 ─┘                            │
                                          └→ PHP 原生 HTTP 驱动（OAuth，零 node）
                                                 │
                                          open-api-drive.quark.cn
```

- 前台全部服务端渲染，爬虫拿到完整 HTML（SEO/GEO 前提）
- Tailwind 只产出静态 CSS，交互用原生 JS
- 网盘操作抽象成 `DriverInterface`，http 实现用 PHP curl 直连官方接口，cli/mock 为兼容与验证
- 转存是异步长任务（官方 task 轮询可达 15 分钟），Web 请求**不得同步等待**

### 2.1 目录结构

```
web/
├── app/
│   ├── controller/
│   │   ├── Home.php              # 首页/搜索/详情/分类/频道/更新/落地页/301兜底
│   │   ├── Submit.php            # 前台投稿
│   │   ├── Feedback.php          # 前台反馈（失效/违规等）
│   │   ├── Feed.php              # RSS/Atom
│   │   ├── Install.php           # 安装向导
│   │   ├── Sitemap.php           # sitemap 分片
│   │   ├── Robots.php            # robots.txt
│   │   ├── Geo.php               # llms.txt
│   │   ├── Diagnose.php          # 部署诊断
│   │   ├── Api.php               # 前台 AJAX：搜索建议/转存状态
│   │   └── admin/
│   │       ├── Base.php
│   │       ├── Login.php
│   │       ├── Dashboard.php
│   │       ├── Site.php          # 站点信息
│   │       ├── Seo.php           # SEO 设置
│   │       ├── Geo.php           # GEO 设置
│   │       ├── Inject.php        # 代码注入（head/footer）
│   │       ├── Account.php       # 网盘账户池
│   │       ├── Resource.php      # 资源管理
│   │       ├── Transfer.php      # 转存记录
│   │       ├── Submit.php        # 投稿审核
│   │       ├── Feedback.php      # 反馈处理
│   │       ├── Bulk.php          # 批量操作
│   │       ├── Promo.php         # 拉新任务管理
│   │       ├── Sync.php          # 数据源同步 + 云端采集触发
│   │       ├── Analytics.php     # 运营统计报表
│   │       └── Admin.php         # 管理员/日志/诊断/reset-password
│   ├── model/                    # ThinkORM 模型（薄封装）
│   ├── service/
│   │   ├── SearchService.php
│   │   ├── ImportService.php
│   │   ├── TransferService.php   # 转存队列调度
│   │   ├── AccountService.php    # 选号/健康度
│   │   ├── SeoService.php        # TDK/sitemap/结构化数据
│   │   ├── GeoService.php        # llms.txt/事实摘要/爬虫放行
│   │   ├── InjectService.php     # 代码注入白名单渲染
│   │   ├── StatsService.php      # 统计采集 + 聚合报表
│   │   ├── SubmitService.php     # 投稿入库 + 校验
│   │   ├── FeedbackService.php   # 反馈入库 + 状态流转
│   │   └── Pan/
│   │       ├── DriverInterface.php
│   │       ├── QuarkCliDriver.php
│   │       └── Dto.php
│   ├── middleware/
│   │   ├── CheckInstalled.php
│   │   ├── AdminAuth.php
│   │   └── RateLimit.php
│   └── common.php
├── config/                       # app/database/cache/console
├── route/app.php
├── view/                         # 纯 PHP 模板（layout + 页面）
├── public/
│   ├── index.php
│   ├── assets/app.css            # Tailwind 构建产物
│   ├── sitemap.xml               # 动态生成
│   ├── llms.txt                  # 动态生成
│   └── robots.txt
├── storage/
│   ├── app.sqlite
│   ├── cache/
│   ├── pan/                      # 每账号授权会话状态 http_session.json（0600）
│   ├── logs/
│   └── sync_state.json
├── data/                         # 本地数据源副本（gitignored）
├── tailwind-src.css
├── package.json
├── composer.json
├── think
└── .example.env
```

---

## 3. 建表 SQL

完整脚本位于 `web/install/schema.sql`，安装向导与 `php think init` 共用。

```sql
PRAGMA journal_mode = WAL;
PRAGMA busy_timeout = 5000;
PRAGMA foreign_keys = ON;

-- ---------- 资源 ----------
CREATE TABLE IF NOT EXISTS resources (
    id            TEXT PRIMARY KEY,
    title         TEXT NOT NULL,
    core_title    TEXT NOT NULL DEFAULT '',
    type          TEXT NOT NULL DEFAULT 'other',
    year          INTEGER,
    season        INTEGER,
    episode       INTEGER,
    complete      INTEGER NOT NULL DEFAULT 0,
    provider      TEXT NOT NULL DEFAULT 'unknown',
    share_url     TEXT NOT NULL,
    pwd           TEXT,
    status        TEXT NOT NULL DEFAULT 'unchecked',
    checked_at    TEXT,
    sources       INTEGER NOT NULL DEFAULT 1,
    mirrors_json  TEXT NOT NULL DEFAULT '[]',
    channel       TEXT,
    post_url      TEXT,
    posted_at     TEXT,
    desc          TEXT,
    origin        TEXT NOT NULL DEFAULT 'repo',
    hidden        INTEGER NOT NULL DEFAULT 0,
    created_at    TEXT NOT NULL,
    updated_at    TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_res_posted  ON resources(posted_at DESC);
CREATE INDEX IF NOT EXISTS idx_res_type    ON resources(type, posted_at DESC);
CREATE INDEX IF NOT EXISTS idx_res_provider ON resources(provider, posted_at DESC);
CREATE INDEX IF NOT EXISTS idx_res_core    ON resources(core_title);
CREATE INDEX IF NOT EXISTS idx_res_channel ON resources(channel);
CREATE INDEX IF NOT EXISTS idx_res_year    ON resources(year);
CREATE INDEX IF NOT EXISTS idx_res_status  ON resources(status);

-- FTS5 虚表（trigram 支持中文子串；短词 <3 字回退 LIKE）
CREATE VIRTUAL TABLE IF NOT EXISTS resources_fts USING fts5(
    title, core_title, desc,
    content='resources', content_rowid='rowid', tokenize='trigram'
);
-- 触发器保持索引同步
CREATE TRIGGER IF NOT EXISTS res_ai AFTER INSERT ON resources BEGIN
    INSERT INTO resources_fts(rowid, title, core_title, desc)
    VALUES (new.rowid, new.title, new.core_title, new.desc);
END;
CREATE TRIGGER IF NOT EXISTS res_ad AFTER DELETE ON resources BEGIN
    INSERT INTO resources_fts(resources_fts, rowid, title, core_title, desc)
    VALUES ('delete', old.rowid, old.title, old.core_title, old.desc);
END;
CREATE TRIGGER IF NOT EXISTS res_au AFTER UPDATE ON resources BEGIN
    INSERT INTO resources_fts(resources_fts, rowid, title, core_title, desc)
    VALUES ('delete', old.rowid, old.title, old.core_title, old.desc);
    INSERT INTO resources_fts(rowid, title, core_title, desc)
    VALUES (new.rowid, new.title, new.core_title, new.desc);
END;

-- ---------- 搜索别名（保留旧数据语义：PS→Photoshop 等） ----------
CREATE TABLE IF NOT EXISTS aliases (
    term      TEXT PRIMARY KEY,
    variants  TEXT NOT NULL,      -- JSON 数组
    enabled   INTEGER NOT NULL DEFAULT 1,
    updated_at TEXT NOT NULL
);

-- ---------- 网盘账户池 ----------
CREATE TABLE IF NOT EXISTS pan_accounts (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    platform        TEXT NOT NULL DEFAULT 'quark',
    label           TEXT NOT NULL,             -- 后台备注名
    oauth_token_enc TEXT NOT NULL,             -- TokenSet JSON，AES-256-GCM 密文
    weight          INTEGER NOT NULL DEFAULT 100,
    daily_limit     INTEGER NOT NULL DEFAULT 200,
    used_today      INTEGER NOT NULL DEFAULT 0,
    status          TEXT NOT NULL DEFAULT 'active',  -- active/cooldown/disabled/expired
    last_success_at TEXT,
    last_error      TEXT,
    cooldown_until  TEXT,
    created_at      TEXT NOT NULL,
    updated_at      TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_acc_status ON pan_accounts(status, weight DESC);

-- ---------- 转存记录 ----------
CREATE TABLE IF NOT EXISTS transfers (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    resource_id TEXT NOT NULL,
    account_id  INTEGER NOT NULL,
    share_id    TEXT,                    -- 官方返回的 share_id
    share_url   TEXT,
    passcode    TEXT,
    status      TEXT NOT NULL DEFAULT 'pending',  -- pending/processing/active/failed
    error_msg   TEXT,
    expires_at  TEXT,                    -- created_at + 24h，仅展示用
    created_at  TEXT NOT NULL,
    updated_at  TEXT NOT NULL,
    FOREIGN KEY (account_id) REFERENCES pan_accounts(id)
);
CREATE INDEX IF NOT EXISTS idx_tr_status  ON transfers(status, created_at);
CREATE INDEX IF NOT EXISTS idx_tr_expires ON transfers(expires_at);
CREATE INDEX IF NOT EXISTS idx_tr_res     ON transfers(resource_id);

-- ---------- 配置（site/seo/geo/stats 分组 KV） ----------
CREATE TABLE IF NOT EXISTS settings (
    grp        TEXT NOT NULL,
    key        TEXT NOT NULL,
    value      TEXT,
    type       TEXT NOT NULL DEFAULT 'text',  -- text/textarea/code/switch/select
    label      TEXT NOT NULL DEFAULT '',
    sort       INTEGER NOT NULL DEFAULT 0,
    updated_at TEXT NOT NULL,
    PRIMARY KEY (grp, key)
);

-- ---------- 管理员 ----------
CREATE TABLE IF NOT EXISTS admins (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    username      TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    last_login_at TEXT,
    created_at    TEXT NOT NULL
);

-- ---------- 操作日志 ----------
CREATE TABLE IF NOT EXISTS logs (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    kind       TEXT NOT NULL,          -- login/sync/import/transfer/account/setting
    ok         INTEGER NOT NULL DEFAULT 1,
    message    TEXT NOT NULL DEFAULT '',
    stats_json TEXT NOT NULL DEFAULT '{}',
    ip_hash    TEXT,
    created_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_log_kind ON logs(kind, created_at DESC);

-- ---------- 搜索/访问统计 ----------
CREATE TABLE IF NOT EXISTS search_logs (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    keyword     TEXT NOT NULL,
    result_cnt  INTEGER NOT NULL DEFAULT 0,
    ua_kind     TEXT NOT NULL DEFAULT 'human',  -- human/search_bot/ai_bot/other
    ip_hash     TEXT,
    created_at  TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_sl_created ON search_logs(created_at DESC);
CREATE INDEX IF NOT EXISTS idx_sl_kw      ON search_logs(keyword);

CREATE TABLE IF NOT EXISTS page_views (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    resource_id TEXT NOT NULL,
    kind       TEXT NOT NULL DEFAULT 'detail',  -- detail/share_click
    ip_hash    TEXT,
    ua_kind    TEXT NOT NULL DEFAULT 'human',
    created_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_pv_res  ON page_views(resource_id, kind);
CREATE INDEX IF NOT EXISTS idx_pv_time ON page_views(created_at DESC);

-- ---------- 按天聚合计数（报表走这张表，避免全表 GROUP BY） ----------
CREATE TABLE IF NOT EXISTS stats_daily (
    day             TEXT NOT NULL,        -- YYYY-MM-DD
    metric          TEXT NOT NULL,        -- search/detail/transfer_active/transfer_failed/share_click
    ref_key         TEXT NOT NULL DEFAULT '',  -- 关键词或资源 id，整体统计时为空
    cnt             INTEGER NOT NULL DEFAULT 0,
    PRIMARY KEY (day, metric, ref_key)
);
CREATE INDEX IF NOT EXISTS idx_sd_metric ON stats_daily(metric, day DESC);

-- ---------- 频次控制计数（按 IP 哈希 / 会话 / 账号 / 全局） ----------
CREATE TABLE IF NOT EXISTS rate_counters (
    scope       TEXT NOT NULL,       -- ip / session / account / global
    scope_key   TEXT NOT NULL,       -- ip_hash / session_id / account_id / 'all'
    window      TEXT NOT NULL,       -- YYYY-MM-DD 或 YYYY-MM-DDTHH
    action      TEXT NOT NULL,       -- transfer
    cnt         INTEGER NOT NULL DEFAULT 0,
    updated_at  TEXT NOT NULL,
    PRIMARY KEY (scope, scope_key, window, action)
);
CREATE INDEX IF NOT EXISTS idx_rc_window ON rate_counters(window, action);

-- ---------- 用户投稿 ----------
CREATE TABLE IF NOT EXISTS submissions (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    title       TEXT NOT NULL,
    share_url   TEXT NOT NULL,
    pwd         TEXT,
    provider    TEXT NOT NULL DEFAULT 'unknown',
    type        TEXT NOT NULL DEFAULT 'other',
    category    TEXT,
    note        TEXT,
    status      TEXT NOT NULL DEFAULT 'pending',  -- pending/approved/rejected/duplicate
    review_note TEXT,
    reviewed_by INTEGER,
    reviewed_at TEXT,
    resource_id TEXT,                 -- 审核通过后生成的资源 id
    ip_hash     TEXT,
    created_at  TEXT NOT NULL,
    updated_at  TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_sub_status ON submissions(status, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_sub_url    ON submissions(share_url);

-- ---------- 敏感词（审核模式用） ----------
CREATE TABLE IF NOT EXISTS sensitive_words (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    word       TEXT NOT NULL UNIQUE,
    grp        TEXT NOT NULL DEFAULT 'default',
    enabled    INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL
);

-- ---------- 用户反馈（失效/违规/其他） ----------
CREATE TABLE IF NOT EXISTS feedback (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    kind        TEXT NOT NULL,        -- invalid/illegal/wrong_info/other
    resource_id TEXT,
    detail      TEXT NOT NULL DEFAULT '',
    contact     TEXT,                 -- 可选联系方式，明文仅管理员可见
    status      TEXT NOT NULL DEFAULT 'open',  -- open/processing/resolved/ignored
    handle_note TEXT,
    handled_by  INTEGER,
    handled_at  TEXT,
    ip_hash     TEXT,
    created_at  TEXT NOT NULL,
    updated_at  TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_fb_status ON feedback(status, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_fb_res    ON feedback(resource_id, kind);

-- schema 版本
PRAGMA user_version = 1;
```

### 3.1 关键字段说明

**`pan_accounts.oauth_token_enc`**：`TokenSet` JSON 加密后的密文，含 `access_token / refresh_token / access_token_expired_at / refresh_token_expired_at / scope / user_id / server_device_id`。密钥取 `OAUTH_ENC_KEY` 环境变量（32 字节），不入库、不进打包。

**`transfers.status`**：
- `pending` — 已入队，等待 worker
- `processing` — worker 已领取，网盘接口执行中
- `active` — 分享链接已生成，24 小时内有效
- `failed` — 失败，记录 `error_msg`，不自动重试（避免刷接口）

**`settings` 预置项**：

| grp | key | 说明 |
|---|---|---|
| site | site_name / site_desc / notice / site_url / logo / favicon / icp / footer / seo_index_search | 外观与站点基础 |
| seo | title_tpl / desc_tpl / keywords / canonical_base / sitemap_enable | SEO 元数据（结构化标签，自动转义） |
| geo | llms_enable / llms_intro / faq_json / ai_bot_allow / fact_summary_tpl / geo_ai_robots_on | GEO |
| search | page_size / hot_words / show_invalid / show_unchecked / alias_on / alias_extra | 搜索与展示 |
| submit | submit_open / submit_daily / submit_dup_skip | 投稿 |
| review | review_mode / review_low_auto_targets / review_notify_admin / report_auto_invalid / report_auto_switch | 审核与举报 |
| promo | promo_open / promo_auto_approve / promo_daily_limit / promo_min_interval | 拉新（min_interval 控制两次转存最小间隔，防封号） |
| source | repo_github / repo_branch / repo_dir / repo_proxy / repo_token / repo_timeout / github_repo / github_token | 数据源与云端采集 |
| inject | head_enable / head_code / footer_enable / footer_code / ad_detail_top_on / ad_detail_top / ad_detail_bottom_on / ad_detail_bottom / ad_list_insert / ad_list_position / ad_search_on / ad_search | 代码注入与广告位（原样输出，唯一信任豁免） |
| stats | enabled / exclude_bots / exclude_self / exclude_ips / hot_days / retention_days | 统计口径 |
| limit | global_daily / ip_hour / session_hour / per_resource_hour / submit_daily / enabled | 转存/投稿频次上限 |

> **注意**：`seo.head_code` 与 `site.analytics_code` 不设——统计/任意代码统一走 `inject` 组。SEO 组只放会被转义的结构化标签，两者安全等级不同，不能混。

> **来源**：配置分组沿用现有站后台的八组语义（外观/投稿/审核/搜索/统计/拉新/数据源/注入与GEO），仅按新设计补齐 seo/geo/limit 三组。老板已熟悉这套分组，不改习惯。

---

## 4. 模块接口

### 4.1 前台路由（`route/app.php`）

| 方法 | 路径 | 控制器 | 说明 |
|---|---|---|---|
| GET | `/` | Home/index | 首页 |
| GET | `/install` | Install/index | 安装向导（GET/POST，AJAX 分批导数） |
| GET | `/s/:id` | Home/detail | 资源详情（SEO 友好短路径） |
| GET | `/detail` | Home/detail301 | 旧链接 301 兜底 |
| GET | `/search` | Home/search | 搜索结果 |
| GET | `/movie` `/duanju` `/course` `/ebook` `/software` `/music` | Home/landing | 分类落地页 |
| GET | `/channel/:slug` | Home/channel | 频道落地页 |
| GET | `/channels` | Home/channels | 频道总览 |
| GET | `/updates` | Home/updates | 追更列表 |
| GET | `/submit` | Submit/index | 投稿表单 |
| POST | `/submit` | Submit/doSubmit | 提交投稿（限流 + 校验） |
| GET | `/s/:id/feedback` | Feedback/index | 该资源反馈表单 |
| POST | `/report` | Feedback/report | 举报（兼容旧链接） |
| POST | `/api/feedback` | Api/feedback | 提交反馈（限流） |
| GET | `/api/search` | Api/search | 搜索 JSON（OpenSearch 用） |
| GET | `/opensearch.xml` | Home/opensearch | OpenSearch 描述文件 |
| GET | `/rss.xml` | Feed/latest | 最新资源 RSS/Atom |
| GET | `/updates.xml` | Feed/updates | 追更 RSS/Atom |
| GET | `/sitemap.xml` | Sitemap/index | sitemap 索引 |
| GET | `/sitemap-core.xml` | Sitemap/core | 核心页 sitemap |
| GET | `/sitemap-res-:n.xml` | Sitemap/res | 资源分片 sitemap（按 n 分片） |
| GET | `/robots.txt` | Robots/index | 动态 robots.txt |
| GET | `/llms.txt` | Geo/llms | 动态 llms.txt |
| GET | `/api/suggest` | Api/suggest | 搜索联想 |

兜底：未知路径返回真 404（软 404 是收录陷阱）。

### 4.2 后台路由

统一前缀 `/admin`，`AdminAuth` 中间件。

| 路径 | 控制器 | 主要动作 |
|---|---|---|
| `/admin/login` | Login | index / doLogin / logout |
| `/admin` | Dashboard | 总览、统计图表 |
| `/admin/site` | Site | index / save |
| `/admin/seo` | Seo | index / save / rebuildSitemap |
| `/admin/geo` | Geo | index / save / previewLlms |
| `/admin/inject` | Inject | index / save |
| `/admin/account` | Account | index / add / authorize / callback / edit / toggle / delete |
| `/admin/resource` | Resource | index / edit / toggleHidden / batchDelete / 失效换源 |
| `/admin/transfer` | Transfer | index / retry / export |
| `/admin/submit` | Submit | index / approve / reject / batchDelete / 免审规则 |
| `/admin/feedback` | Feedback | index / process / resolve / ignore / 自动失效阈值 |
| `/admin/bulk` | Bulk | 批量改分类/类型/状态/隐藏/删除 |
| `/admin/promo` | Promo | 拉新任务列表 / run / runAll / retry / cancel |
| `/admin/analytics` | Analytics | traffic / search / content / funnel / health / limit / export |
| `/admin/log` | Admin | logs / admins / changePassword / resetPassword / diagnose |
| `/admin/sync` | Sync | dashboard / run（增量导入）/ trigger（云端采集触发） |

### 4.3 服务层接口（PHP 签名）

```php
// SearchService
search(array $filters, int $page = 1, int $per = 20): array
    // filters: q/type/provider/year/sort/only_valid/hide_invalid/duanju
    // 返回 items/total/page/pages/per/alias_hits/alias_expanded
suggest(string $prefix, int $limit = 8): array
facets(array $base = []): array       // 分类/平台/年份计数，60s 缓存
probe(string $q): bool                 // 轻量存在性探测
versions(string $coreTitle, int $limit = 12): array
updates(int $days = 14, int $limit = 200): array

// ImportService
index(): ?array                        // 拉 index.json
sync(array $opts = []): array          // 增量同步，返回 insert/update/same/skipped
importHot(): array
importShard(string $shardId): array
ftsRebuild(): int
state(): array                         // sync_state.json

// Pan\DriverInterface
authorizeUrl(string $accountId): string          // 生成授权页 URL
exchangeCode(string $accountId, string $code): TokenSet
refresh(string $accountId): TokenSet
saveAs(string $shareUrl, ?string $passcode, string $targetDir): SaveAsResult
createShare(string $fid, int $expiredType = 2): ShareResult  // 2=1天
status(string $taskId): TaskStatus

// TransferService
enqueue(string $resourceId, string $ipHash): int   // 建 pending 记录
process(int $limit = 20): array                    // worker 批量消费
status(int $transferId): array
fail(int $transferId, string $reason): void

// AccountService
pickOne(): ?array        // 按 weight/used_today/status/cooldown 选号
markSuccess(int $id): void
markFailure(int $id, string $error): void
resetDaily(): void       // cron 每日重置 used_today

// SeoService
title(string $page, array $ctx): string
jsonLd(string $page, array $ctx): array
sitemap(): string

// GeoService
llms(): string
factSummary(array $resource): array
isAiBot(string $ua): bool

// InjectService
headHtml(): string          // inject.head_enable 时原样返回 head_code，否则 ''
footerHtml(): string        // inject.footer_enable 时原样返回 footer_code，否则 ''
save(array $input, int $adminId): void   // 写入 + 记 logs(kind='inject')

// RateLimitService
check(string $ipHash, string $sessionId, string $resourceId, ?int $accountId = null): array
    // 返回 ok:bool, reason:string, retry_after:int
    // 顺序：全局每日 → 账号每日 → IP 小时 → 会话小时 → 单资源小时
hit(string $ipHash, string $sessionId, string $resourceId, int $accountId): void
dailyUsed(string $scope, string $key, string $window): int
resetWindow(string $scope, string $key, string $window): void

// StatsService（采集，请求链路调用，静默失败）
trackSearch(string $keyword, int $resultCnt, string $uaKind, string $ipHash): void
trackView(string $resourceId, string $kind, string $uaKind, string $ipHash): void
trackTransfer(int $transferId, string $status): void

// StatsService（报表，后台读取）
topKeywords(int $days = 7, int $limit = 20, bool $zeroOnly = false): array
topDetails(int $days = 7, int $limit = 20): array
dailyTrend(int $days = 7, string $metric): array
funnel(int $days = 7): array       // 搜索→详情→点转存→转存成功→拿链接
accountHealth(int $days = 7): array // 每账号成功/失败/额度使用
referrers(int $days = 7): array
aggregate(): array                 // 明细表 → stats_daily，按天幂等

// SubmitService
submit(array $input, string $ipHash): int     // 校验 URL/去重/入库，返回 id
    // 校验：provider 识别、URL 合法性、必填项、单 IP 每日上限
    // 去重：按 share_url 比对 submissions + resources，命中则标 duplicate
approve(int $id, int $adminId): ?string       // 生成资源 id 入库，返回 resource_id
reject(int $id, int $adminId, string $note): void
pendingCount(): int

// FeedbackService
submit(array $input, string $ipHash): int
    // kind: invalid/illegal/wrong_info/other；同 IP + 同资源 + 同类型 1 小时内不重复收
process(int $id, int $adminId, string $note): void
resolve(int $id, int $adminId, string $note): void
ignore(int $id, int $adminId, string $note): void
openCount(): int
```

### 4.4 Console 命令（仅作高级备用，日常无需使用）

**用户友好优先**：下列能力在后台「运维中心 / 数据同步 / 日志与管理」均有可视化按钮；定时任务只剩「数据同步」必配、「转存队列」可选兜底两条，其余已改为有人访问时自动执行，不要求登录服务器、不要求记忆或执行 PHP 指令。命令仅保留给无法访问后台的紧急场景。

| 命令 | 说明 |
|---|---|
| `php think init` | 建库 + 建表 + 建管理员 |
| `php think sync:run [--all] [--shard=]` | 数据源增量导入 |
| `php think fts:rebuild` | 重建全文索引 |
| `php think transfer:process [--limit=20]` | 消费转存队列（有人访问时已自动执行；此命令仅站点长期无人访问时兜底） |
| `php think account:reset-daily` | 重置每日额度（已改为当天首个请求自动执行） |
| `php think stats:aggregate [--days=1]` | 统计聚合（统计已实时写入，此命令仅手动兜底） |
| `php think stats:prune` | 明细表按 retention_days 清理（已并入每日自动重置） |
| `php think backup:run` | 数据库备份（手动执行） |
| `php think diagnose` | 部署诊断（扩展/权限/FTS5/数据源连通） |
| `php think admin:reset-password <username>` | 重置管理员密码 |
| `php think submit:moderate` | 批量审核投稿 |

### 4.5 网盘驱动（PHP 原生 HTTP 直连，零 node 依赖）

`QuarkHttpDriver` 用 PHP curl 直连官方接口，复刻 wire 协议（来源：开源 Go 驱动 quark-skill-driver 对官方 skill 的真机侦察）。这是默认驱动；`QuarkCliDriver` 保留作兼容，`MockDriver` 用于验证。

```
基址：   https://open-api-drive.quark.cn
签名：   x-pan-token = SHA256("METHOD&path&毫秒时间戳&signKey")
凭证：   clientID=third_party_agent / signKey=cf134812e2de4032bd1cb7c3727e84b3
授权：   POST /agent/v1/get_authorize_page_url → 浏览器授权 → GET /agent/v1/oauth/get_aac_by_pagecode 自动轮询 code → GET /agent/v1/oauth/agent_auth_code 换 token（后台可视化向导，无需手工复制 code；超时可手动兜底）
刷新：   POST /agent/v1/oauth/access_token/rotate
转存：   POST /open/v1/share/saveas（先客态 detail 取 stoken）
任务：   POST /open/v1/task/query（0待处理/1处理中/2成功/3失败/4暂停）
建分享： POST /agent/v1/share/create（expired_type=2 为 1 天）
```

- 每账号授权会话存 `storage/pan/<id>/http_session.json`（0600），含 `client_device_id`/`page_code`/`device_id`，换 token 须与创建会话一致
- token 由 `AccountService` 加密入库；worker 选号后 `setContext()` 注入驱动（CLI 驱动同步支持）
- 限流 `HTTP 429` / `errno 42900/32003/32004/41035/41014/11001` **不重试**
- 目录统一：`/拉新中转`，管理员定期在夸克 App 手动清空
- **风险**：signKey 属官方内置凭证，非公开承诺，官方更新可能失效；详见 `docs/web3-p4-deploy.md` 第七节真机验证清单

---

## 5. 数据源导入

仓库配置（`settings` 或 `.env`）：

```
github  = adream2/Pan-Data
branch  = data
dir     = data
token   = 可选（匿名 60 次/小时，Token 5000 次/小时）
proxy   = 可选
```

文件：`index.json`（清单）、`resources.json`（近 90 天热数据）、`shards/YYYY-MM.json`（历史分片）。

增量算法：
1. 拉 `index.json`，比对 `generated_at` 与每分片 `resources/bytes`
2. 未变则跳过；变化则下载该分片
3. 按 `id` 幂等 upsert，逐字段比对，内容一致不写库
4. 每 500 条一个事务，避免长事务持锁
5. 失败分片不写状态，下次自动重试
6. 完成后刷缓存；首次导入用快速通道（不写 FTS），最后一次性 `ftsRebuild()`

字段语义照旧数据源契约，`mirrors_json` 原样保留——拉新链接全在这里面。

---

## 6. 拉新流程（无感拉新）

**前台无转存按钮，用户无需任何操作。** 拉新是后台行为：系统提前把选中资源转存到管理员账号，生成分享链接后自动替换详情页主链接。

```
选品（三条入口）
  ① 后台手动勾选 / 热度 Top N / 关键词匹配（运营主动补货）
  ② 详情页被真人访问且资源无有效链接 → HousekeepingService::onDetail() 按需入队（每天上限 promo_visit_quota）
  ③ 均无 → 保持原始链接
  → 过滤：非夸克 / 已有有效链接 / 已在队列 / 敏感词命中
  → PromoService 入队 → TransferService::enqueue() 建 pending

worker（有人访问后响应结束自动消费，间隔 promo.pump_interval；cron 每分钟为可选兜底）
  → 取 pending 记录，标 processing
  → 冷却间隔判断（promo_min_interval，未到则软跳过）
  → RateLimitService::checkQuota() 校验额度层（全局/账号每日）
  → AccountService::pickOne() 选号
  → 从 mirrors_json 筛 provider=quark 的 share_url
  → Driver::saveAs(url, pwd, "/拉新中转") 得到 fid
  → Driver::createShare(fid, expiredType=2) 得到 share_url
  → 写 transfers.status=active, expires_at=now+24h
  → PromoLinkService::apply() 回填 resources.promo_share_url/expires
  → AccountService::markSuccess() + RateLimitService::hit()

失败：status=failed + error_msg，账号 markFailure（cooldown/disabled），不自动重试
```

前台展示（`Home@detail` + `view/detail.php`）：
- 资源有有效拉新链接（`promo_share_expires > now`）→ 主链接 = 我们的链接，原始链接退入「备用链接」区（标注"原始链接"）
- 链接过期 → 展示层自动回退原始链接（不改数据），可再次选品生成新链接
- 未做拉新的资源 → 保持原始链接
- 无「转存」字样、无轮询 API；仅保留链接点击埋点 `share_click`

**手动兜底**：`promo.promo_auto_approve=0` 时只入队不执行，管理员在 `/admin/promo` 手动 run / runAll / retry / cancel。生产默认开自动执行，手动模式留作接口异常时的人工接管通道。

**不做**：前台转存交互、邀请参数、归因追踪、撤销分享、删副本、半小时清理。

---

### 6.1 运营统计与频次控制

#### 6.1.1 后台报表（`/admin/analytics`，五个页签）

| 页签 | 内容 | 数据源 |
|---|---|---|
| 流量总览 | 近 7/30 天搜索量、详情页 PV、访客 UV、转存次数趋势折线 | `stats_daily` |
| 搜索分析 | **近七天搜索排行 Top 20**、零结果词 Top（选题依据）、同义词命中数、按天趋势 | `search_logs` → `stats_daily` |
| 内容分析 | **详情页访问排行 Top 20**、热门资源/频道、PV 与转存点击对比 | `page_views` → `stats_daily` |
| 转化漏斗 | 搜索 → 详情 → 点转存 → 转存成功 → 拿到链接，各环节人数与转化率 | `stats_daily` + `transfers` |
| 系统健康 | 每账号成功/失败数、额度使用、冷却状态；同步状态；AI 爬虫抓取量 | `pan_accounts` / `logs` / `search_logs` |

频次上限配置放同页第六个页签「频次策略」，对应 `limit` 配置组。

图表用 ECharts 5（BootCDN + 固定版本 + SRI + 本地回退，与项目既有策略一致），不引 jQuery。

采集走 `StatsService::track*()`，静默失败、不阻塞主流程：写入明细的同时直接 `bumpDay()` 累加到 `stats_daily`，报表只查聚合表，**不需要定时聚合任务**。`stats:aggregate` 仅作历史数据修复的手动兜底（按 `day+metric+ref_key` 幂等覆盖）。明细过期清理并入「当天首个请求」自动执行。

#### 6.1.2 频次与冷却（无感拉新）

拉新由后台触发，前台无转存交互，因此原 IP/会话/资源三道防刷层不再需要。保留两道额度层 + 一道冷却阀：

| 层 | 配置键 | 默认值 | 窗口 | 目的 |
|---|---|---|---|---|
| 全局每日 | `limit.global_daily` | 300 | 自然日 | 保护所有账号总额度，防止 overnight 跑爆 |
| 账号每日 | `pan_accounts.daily_limit` | 200/号 | 自然日 | 单号额度硬上限，与选号联动 |

另有一道**冷却间隔**：`promo.promo_min_interval`（默认 60 秒），两次转存之间的最小间隔；由 worker 在领取任务前判 `last_success_at`，未到间隔则退回 pending 等下一轮，不计失败。这是防封号的关键阀，别省。

执行顺序：worker 领取后判冷却 → `checkQuota()` 校验额度层 → `pickOne()` 选号；成功后 `markSuccess()` + `hit()` 累加。选品层做去重（已有有效链接 / 已在队列 / 非夸克 / 敏感词命中跳过），避免队列堆积无效任务。

超限/冷却行为：任务退回 pending，不写失败记录，等下一轮窗口。

运营可配置项：`limit.enabled` 一键关停额度校验（仅限管理员调试用，关停写 `logs` 审计）；各阈值后台随时改，改完即时生效不重启。

账号额度由 `HousekeepingService::dailyOnce()` 在**当天第一个请求**重置 `used_today`（日期记入 settings，一天只执行一次）；`rate_counters` 按窗口 key 自然过期，同一次请求一并清理旧窗口与过期统计明细。站点长期无人访问时额度本就未被消耗，无需 cron。

---

### 6.2 投稿与反馈

#### 6.2.1 前台投稿（`/submit`）

表单字段：标题（必填）、分享链接（必填）、提取码（选填）、类型/分类（选填）、备注（选填）。

提交校验：
- URL 合法性 + `provider` 自动识别（baidu/quark/aliyun 等），识别不出来的归 `unknown`，不拒绝提交
- 必填项非空、长度上限（标题 200、备注 500）
- **去重**：按 `share_url` 比对 `submissions` 与 `resources`，命中则直接标 `duplicate` 并提示用户「该资源已收录」，不进审核队列
- **限流**：单 IP 每日投稿 5 条，复用 `rate_counters`（`action=submit`，阈值取 `limit.submit_daily`）
- 简单验证码或 honey-pot 字段防机器人，不上第三方验证码服务

状态流转：`pending → approved / rejected / duplicate`。审核通过后 `SubmitService::approve()` 按数据源契约生成 `id`（`sha1(url)` 前 12 位），写入 `resources`，`origin='submit'`，回写 `submissions.resource_id`；FTS 索引由触发器自动同步。拒绝必须填 `review_note`，后台可见。

#### 6.2.2 前台反馈（`/s/:id/feedback`）

详情页固定「反馈失效 / 举报违规」入口，也可从首页进通用反馈。类型：

| kind | 含义 | 处理动作 |
|---|---|---|
| `invalid` | 链接失效 | 管理员核实后改资源 `status='invalid'` |
| `illegal` | 违规内容 | 核实后 `hidden=1` 下架，严重的上报平台 |
| `wrong_info` | 信息错误 | 管理员编辑资源字段 |
| `other` | 其他 | 人工判断 |

防刷：同 IP + 同资源 + 同类型 1 小时内只收一条，重复提交返回「已收到反馈，请勿重复提交」。联系方式选填，明文存库但**仅后台可见**，前台不回显。

状态流转：`open → processing → resolved / ignored`。处理必须写 `handle_note`，记处理人。

#### 6.2.3 后台审核与提醒

- `/admin/submit`：待审队列，按时间正序（先提交先审），显示去重状态；批量通过/拒绝
- `/admin/feedback`：待处理队列，按类型筛选；一键跳转对应资源详情页
- Dashboard 顶部角标显示 `pendingCount()` / `openCount()`，避免漏审
- 所有审核动作写 `logs(kind='submit'/'feedback')`，记操作人，不记用户联系方式正文
- 统计报表「系统健康」页签增加：投稿量、通过率、反馈量、平均处理时长

#### 6.2.4 审核模式与自动处置（沿用现有站语义）

审核模式 `review_mode` 三档：

| 档位 | 行为 |
|---|---|
| `all` | 全部人工审核（默认） |
| `low_auto` | 低风险类型 + 无敏感词自动通过，其余进人工队列 |
| `none` | 免审，全部直接入库；风控拦截的照样拦 |

低风险类型由 `review_low_auto_targets` 配置（逗号分隔）；敏感词表建 `sensitive_words` 表（词 + 分组 + 启用），命中即转人工或直接拒绝。

举报自动处置：
- `report_auto_invalid`：同一资源被 N 个不同 IP 举报“失效”即自动标 `status='invalid'`（默认 2，0=只人工）
- `report_auto_switch`：标记失效时，若 `mirrors_json` 有其它平台备用链接，自动提升为主链接（默认开）。换源动作写 `logs`
- 自动处置全部可关，关掉后只进人工队列

#### 6.2.5 备用链接（mirrors）展示

详情页展示 `mirrors_json` 中的备用链接（平台 + 提取码 + 状态），支持一键复制。用户可“反馈失效”触发换源判定。列表默认按配置 `show_invalid` / `show_unchecked` 决定是否展示失效/未巡检资源，详情页始终可直达。

---

### 6.3 内容分发与运营资产

对齐现有站已验证的运营能力，全部服务端生成：

- **RSS/Atom**：`/rss.xml` 最新资源、`/updates.xml` 追更列表，供订阅用户与采集器使用
- **OpenSearch**：`/opensearch.xml` + `/api/search`，浏览器地址栏直接搜本站
- **sitemap 分片**：索引 + 核心页 + 资源分片（`/sitemap-res-:n.xml`），资源量大时不生成单文件巨表
- **分类落地页**：movie / duanju / course / ebook / software / music 六个固定分类页
- **频道页**：`/channels` 总览 + `/c/:name` 频道详情（来源平台聚合，内链枢纽）
- **站内公告**：`site.notice` 配置，顶栏展示
- **广告位**：详情页顶部/底部、列表第 N 条后插入、搜索页顶部，共 4 个槽位，开关 + 代码走 `inject` 组，管理员可控，原样渲染
- **301 兜底**：`/detail?id=xxx` → `/s/xxx`，保住旧链接

---

### 6.4 运维能力

- **安装向导**：三步流程（检查 → 建库建号 → AJAX 分批导入），空库时全站引导到 `/install`
- **批量操作**：后台按条件（分类/类型/状态/时间）批量改状态、隐藏、删除、换源
- **云端采集触发**：`source.github_token` 配好后，后台一键触发 GitHub Actions 采集（需 `actions:write`）；与数据仓库拉取 Token 分开配
- **运维中心**：`/admin/ops` 汇总健康自检（扩展/权限/FTS5/数据源）、一键处理拉新队列、每日重置、统计聚合、重建索引、在线备份与下载、密钥一键生成、定时任务链接复制，执行结果实时显示并记入运维日志
- **可视化定时任务**：页面生成带 token 的 `/cron/run?token=...&task=...` 链接。**只有数据同步必配、转存队列可选兜底**；每日重置/选品补货/统计清理已改为访问触发，不再出现在 cron 列表。密钥可在后台一键轮换
- **重置密码**：后台「日志与管理」直接修改/重置，命令仅作紧急恢复用
- **统计导出**：`/admin/analytics/export` 导出 CSV

Console 命令补充：`php think diagnose`、`php think admin:reset-password`、`php think submit:moderate`（批量审核）。

---

## 7. SEO / GEO / 代码注入

### SEO
- TDK 模板后台可配，`{title}/{type}/{year}` 占位符
- 详情页 JSON-LD：`WebSite + SearchAction + BreadcrumbList + Dataset`
- `sitemap.xml` 动态生成，按类型/频道分组，`lastmod` 取 `updated_at`
- `robots.txt` 后台可编辑
- 伪静态：`/s/{id}`、`/type/{type}`、`/channel/{slug}`
- canonical、OG 标签、面包屑

### GEO（生成式引擎优化）
- `llms.txt`：站点介绍、能力声明、主要页面、内容范围（后台可编辑 intro）
- 详情页事实性摘要：资源名、类型、年份、网盘类型、来源频道、更新时间，结构化输出
- FAQ 页：`FAQPage` JSON-LD，后台维护问答 JSON
- `robots.txt` 放行 GPTBot / ClaudeBot / PerplexityBot / Bytespider
- UA 分类统计（`ai_bot`）验证 GEO 抓取效果

### 代码注入（head / footer）

后台「代码注入」页提供两个开关 + 两个多行 textarea，内容**原样输出、不转义**。这是全站唯一的信任豁免点，只给已登录管理员。

| 槽位 | 配置键 | 模板位置 |
|---|---|---|
| head | `inject.head_enable` / `inject.head_code` | `view/layout.php` 的 `</head>` 前 |
| footer | `inject.footer_enable` / `inject.footer_code` | `view/layout.php` 的 `</body>` 前 |

渲染约定：

```php
// view/layout.php
<?= InjectService::headHtml() ?>   // </head> 前
...
<?= InjectService::footerHtml() ?> // </body> 前
```

- `headHtml()` / `footerHtml()` 只在开关为启用时返回配置原文，否则返回空串
- 页面文案里不写字面 `</head>` / `</body>`（设置页会经过 `e()` 输出，会显示成可见文本）
- 后台表单 kind=`code` 用 6 行等宽 textarea，不渲染成单行 input
- 每次保存写 `logs(kind='inject', ok=1, message='更新 head 注入')`，只记谁改了哪个槽位，**不记代码正文**
- 统计代码（Clarity / 百度统计等）统一走这里，`seo` 组不再放代码类配置

---

### 统计口径
- 站长 IP 后台配置，统计时排除（写入时就丢，不进明细表）
- IP 哈希存储，不落明文
- 详情页 PV 与外链点击分开记；UA 四分类 `human/search_bot/ai_bot/other`，报表默认只看 human
- 埋点必须在 P1/P2 随功能一起落地，否则上线即数据断档，补不回来

---

## 8. 安全

- 管理员密码 `password_hash`（bcrypt）
- OAuth token AES-256-GCM 加密，密钥仅存环境变量
- 后台 CSRF token + 登录失败限流
- 转存走三层五道频次控制（全局/账号/IP/会话/单资源），详见 §6.1.2；关停限流写 `logs` 审计
- 代码注入是全站唯一信任豁免：`head_code` / `footer_code` 原样输出，仅管理员可改；保存写 `logs(kind='inject')` 审计且不记正文；前台只在固定槽位渲染，任何用户可控输入都不得进入这两个槽位
- 投稿/反馈是用户可控输入：入库前校验 URL 与长度，输出一律 `e()` 转义；联系方式仅后台可见，日志不记正文；提交限流 + honey-pot 防刷
- `.env` / `storage/app.sqlite` / `storage/pan/` 全部 gitignore

---

## 9. 实施阶段

| 阶段 | 内容 | 产出 |
|---|---|---|
| P0 | Composer/ scaffolds / Tailwind 构建 / .example.env | 可运行空壳 |
| P1 | schema + 安装向导 + init 命令 + ImportService + sync 命令 | 数据可导入 |
| P2 | SearchService + 前台路由 + 模板 + SEO/GEO + RSS/OpenSearch/sitemap 分片 + 统计埋点 + 投稿/反馈表单 | 前台可用 |
| P3 | 后台模块 + 五页签统计报表 + 频次策略 + 投稿/反馈审核 + 批量操作 + 广告位 + 权限 | 后台可用 |
| P4 | 官方 CLI 驱动 + OAuth 授权流程 + 转存队列 + worker + **频次控制接入** | 拉新闭环 |
| P5 | 压测 / 备份 / 打包脚本 / 部署文档 | 可上线 |

P4 放最后：官方接口与授权流程仍需真机验证，先做会拖垮节奏。

---

## 10. 待验证事项（真机部署前）

PHP 原生 HTTP 驱动已复刻官方 wire 协议并通过本地构造验证，但未用本站账号真机跑通。详见 `docs/web3-p4-deploy.md` 第七节：

1. 创建授权会话能否返回可打开的授权页
2. 授权码换 token 能否完成（参数须与会话一致）
3. refresh 能否刷新
4. `expired_type=2` 是否确为 1 天
5. 转存链路（客态 detail → saveas → task 轮询 → 取 fid 建分享）是否全通
6. 若鉴权失败，优先核对 signKey 是否变更、x-pan-tm 是否毫秒、签名 path 是否匹配
7. 同账号只允许一个 AI 助手授权在线，他处授权会互踢（errno 11001）
