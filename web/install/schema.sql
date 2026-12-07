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
    -- 无感拉新：worker 转存成功后回填，展示层按 expires 判断是否替换主链接
    promo_share_url      TEXT NOT NULL DEFAULT '',
    promo_share_passcode TEXT NOT NULL DEFAULT '',
    promo_share_expires  TEXT NOT NULL DEFAULT '',
    promo_used           INTEGER NOT NULL DEFAULT 0,   -- 该资源是否曾用于拉新（去重）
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
    kind       TEXT NOT NULL DEFAULT 'detail',  -- detail/transfer_click/share_click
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
