# PANSOU Web 端重构实施方案 v2

技术选型：ThinkPHP 8 + SQLite + Bootstrap 5 + jQuery
版本说明：2026-12-07 决策——**放弃新旧并行与 SEO 兼容包袱，直接重构**；网盘数据可从 GitHub 仓库重新导入，收录从零积累。SEO / GEO / 广告代码 / 统计代码注入作为**原生功能**设计进架构。

---

## 0. 结论

- **直接重构，单轨上线**：不需要绞杀者模式、不需要新旧对拍、不需要 301 映射表。重构完成、数据重新导入后直接切换。
- **SEO 重新做，但这次做进架构**：URL 结构一次定型，sitemap/robots/canonical/结构化数据是服务层能力，不是事后补丁。
- **GEO（生成式引擎优化）新增**：面向 AI 搜索（Perplexity、豆包、Kimi、AI Overviews）的内容可读性设计——`llms.txt`、AI 爬虫放行策略、事实性摘要、稳定 URL。
- **广告与统计 = 后台设置组的代码注入能力**：管理员在后台粘贴第三方代码片段，按槽位渲染，零文件改动。
- **后台真统计模块**：PV/UV/来源/AI 爬虫识别/搜索零结果分析/转化漏斗/系统健康五页签报表（§8），站长打开后台就知道核心状态。
- 工作量比 v1 下降：**约 14~18 人日**（省掉对拍测试与并行观察期）。

---

## 1. 重建功能清单（以现站功能为基线）

重构 = 功能对齐 + 架构升级，以下为必须覆盖的面：

| 域 | 内容 |
|---|---|
| 前台 | 首页（总量/最新/类型平台分布）、搜索（FTS5 trigram + 短词 LIKE 回退 + 同义词扩展 + 空结果兜底 + 三种排序 + 类型/平台筛选）、详情（主链接/mirrors/同剧来源/相关推荐/举报）、7 个分类落地页、频道总览 + 单频道页、追更日历、投稿 |
| 后台 | 概览统计、投稿审核（三档模式 + 违禁词硬闸）、资源管理、同步与采集（增量同步/分片导入/本地采集/触发云端）、举报处理（DISTINCT IP + 自动换源）、批量录入、拉新任务、网盘账号、设置 |
| CLI | init / sync(index,hot,all,auto,shard) / crawl / reset-password / diagnose |
| 安全 | argon2id、登录限流、CSRF、统一转义、文件级限流 |
| **新增** | SEO 服务层、GEO 能力、**广告位注入**、**统计/自定义代码注入**（见 §5、§6） |

**逻辑层平移策略**：`repo.php`（搜索/导入核心 1,045 行）、`alias.php`、`stats.php`、`health.php`、`quark.php`、`moderation.php` 从 `src/` 平移改造为 service 类——这些是踩坑换来的实现，重写等于重踩。URL 这层**自由设计**，不受旧路由约束（但仍沿用 `/s/{id}`、`/movie` 这类已被验证合理的结构，省得重新想）。

---

## 2. 技术架构

```
web/
├── app/
│   ├── index/            # 前台：controller × 10（含 seo/llms 路由）
│   ├── admin/            # 后台：controller × 10（含注入设置）
│   ├── service/          # Repo/Search/Alias/Stats/Health/Promo/Quark/Moderation/Settings
│   │                     # + Seo（sitemap/robots/canonical/JSON-LD）
│   │                     # + Geo（llms.txt/事实性摘要）
│   │                     # + Inject（广告/统计槽位渲染）
│   └── command/          # InitCommand / SyncCommand / CrawlCommand / ResetPasswordCommand
├── config/               # database(sqlite) / view / route / inject（槽位定义）
├── public/               # 入口 + 主题 CSS + CDN 加载失败时的本地兜底文件
├── runtime/              # TP 缓存日志
├── vendor/               # composer 产物随包发布，服务器不跑 composer
└── storage/              # app.sqlite + sync_state.json + 限流文件
```

要点：

1. **FTS5 走原生 SQL**，think-orm 只管普通 CRUD。
2. **schema 零改动**：21 张表沿用，PRAGMA user_version 机制保留在 InitCommand 里，不用 think-migration。
3. **settings 表扩展注入分组**（`inject.*`、`ad.*`、`seo.*`、`geo.*`），见 §5/§6。
4. **资产走 CDN（v2.1 调整，见 §4.1）**：BootCDN + SRI + 本地回退；前台保持零 JS（jQuery 仅后台与安装向导）。

### 2.1 资产策略：CDN + SRI + 本地回退

选型结论（2026-12 核实）：

- 字节跳动公共库 2025-08 已下线（404），排除；jsDelivr / cdnjs / unpkg 国内速度不稳，不作主选
- 国内可用的是 **BootCDN（bootcdn.cn）** 与 **Staticfile（七牛，staticfile.org）**，两家**都有供应链投毒前科**（2023-2024 同一运营方向页面注入恶意脚本事件，2025 年仍有反馈）——所以 CDN 能用，但**不能裸引**

方案：**BootCDN 主选（速度最快）+ 三重防护**

1. **固定版本号**：Bootstrap 5.3.x、jQuery 3.7.1 完整版（后台 AJAX 轮询需要完整版，不用 slim）；不追 latest，升级 = 改版本 + 重算 SRI，作为一次变更走
2. **SRI 全覆盖**：所有 CDN 引用带 `integrity` + `crossorigin`——CDN 被篡改时浏览器直接拒绝执行，投毒在客户端层面失效
3. **本地回退**：CDN 加载失败自动切 `public/assets/fallback/` 下的同名文件（随包发布，平时不产生流量）；Bootstrap CSS 用加载检测、JS 用 onerror 检测

字体不进 CDN：钉钉进步体（标题/Logo 用）作为品牌资产随站点自托管——子集化 woff2 + `font-display: swap` + preload，正文系统字体栈。第三方公共库 CDN 不收录这个字体，也别把品牌字体押在别人家的可用性上。

---

## 3. 数据与初始化

- 全新安装：`php think init` 建表 + 管理员 → 后台填数据源 → `sync all` 从 GitHub 仓库导入全量（热文件 + 29 分片，幂等 upsert）。
- **导入即完成数据准备**，FTS 索引随导入自动重建，无任何手工迁移。
- `sync_state.json` 全新生成，cron `sync auto`（:15/:45）接管增量。
- 设置三层回落保留：后台设置值 → `config.local.php` → 内置默认。

---

## 4. 页面与交互（Bootstrap 重做）

- 前台视觉沿用 urldb 风格语言（深色页头/胶囊/深表头/移动端卡片流），**Bootstrap 5.3 + 自定义主题层**实现；主题 CSS 先出首页对照稿确认再铺开。
- 交互基线不变：全站表单 POST + flash 重定向；jQuery 只用于后台批量勾选/批量执行/安装向导进度条。
- 前台零 JS——每 KB 都影响 LCP，不为「统一技术栈」给前台塞 jQuery。

---

## 5. SEO 设计（重构版，一次定型）

| 能力 | 实现 |
|---|---|
| URL 结构 | `/`、`/s/{id}`、`/movie|duanju|course|ebook|software|music`、`/channels`、`/c/{channel}`、`/updates`、`/search`——沿用已验证的结构，TP 路由原生支持 |
| 收录策略 | 分类页/频道页/详情/追更 = index；`/search?q=` 默认 noindex follow（设置可改）；筛选组合 noindex；未知路径真 404（防软 404 收录陷阱） |
| canonical | 分页 self-canonical、首页与 `/search` 第 1 页合并；noindex 页不输出 canonical |
| sitemap | 索引式：core（首页+分类+频道总览+追更）+ 详情分片 5000/片；lastmod 用真实资源时间 |
| robots | 动态生成；站点域名走设置 |
| 结构化数据 | WebSite+SearchAction、CollectionPage+ItemList+FAQPage、WebPage+BreadcrumbList；不标 Movie/Dataset（不是内容发布者，乱标会被判垃圾） |
| 301 | 仅保留一条：`/detail?id=` → `/s/{id}`（旧站外链残留流量兜底） |

## 6. GEO 设计（新增能力）

面向 AI 搜索引擎（Perplexity、豆包、Kimi、AI Overviews）抓取、理解和引用，四件事：

1. **`/llms.txt`**：站点说明 + 分类页/频道页/热门资源清单的 Markdown 索引，动态生成，随数据更新。
2. **AI 爬虫策略**：robots 显式放行 GPTBot / PerplexityBot / ClaudeBot / Bytespider 等（设置组可整体开关）。
3. **事实性摘要**：详情页固定输出一段「这是什么资源的哪个版本、来自哪个频道、什么时间收录、链接当前状态」的结构化文字——AI 引擎最爱引用的就是这种可验证事实段。数据全在库里（title/core_title/episode/checked_at/channel/status），生成零成本。
4. **FAQ 标记**：分类页 FAQPage 复用于 GEO（AI 引擎对 FAQ schema 的抽取率高于正文）。

不做假动作：不给 AI 爬虫喂与页面不一致的内容，不搞隐藏文本——被标记作弊得不偿失。

---

## 7. 广告与统计代码注入（后台设置组，新增）

### 7.1 槽位设计

| 键 | 槽位 | 说明 |
|---|---|---|
| `inject.head` | `<head>` 末尾 | 统计代码（百度统计/GA/CNZZ）、meta 验证、字体等 |
| `inject.footer` | `</body>` 前 | 统计、客服、脚本 |
| `ad.detail_top` | 详情页主链接区上方 | 广告位 |
| `ad.detail_bottom` | 详情页底部 | 广告位 |
| `ad.list_insert` | 列表第 N 条后插入 | 配 `ad.list_position`（N，0=关） |
| `ad.search_result` | 搜索结果顶部 | 广告位 |

- 后台以代码 textarea 渲染，**原样存储、原样输出（raw）**——这是唯一的信任豁免点：只有已登录管理员能写，其余输入路径全部转义。注入值不进任何 `htmlspecialchars` 通道。
- 每个槽位独立开关 + 默认全空，一键清空全站广告。
- Inject service 统一供模板取值，槽位在 layout/detail/list 模板各留一个锚点，代码里不出现裸 echo。

### 7.2 安全边界（明确写死）

- 注入内容管理员自负——文档写明「粘贴的第三方代码等同信任该服务商」。
- 注入设置变更写 `logs` 表（kind=setting_inject，记录槽位与长度，不存全文），留审计痕迹。
- 不设 CSP（设了会杀掉广告和统计），安全边界就是「唯一入口 = 已登录管理员」这一条。

---

## 8. 后台真统计（数据分析模块，新增）

目标：站长打开后台就能回答四个问题——**流量从哪来、用户搜什么、搜到了没有、库健康吗**。现站的「概览」只有今日数字 + 两个榜单，是计数器不是分析；这个模块把统计做成体系。

### 8.1 采集层（schema 增量，走 PRAGMA user_version=3）

| 表/改动 | 内容 |
|---|---|
| `page_views(day, route, count)` | 页面级 PV，按路由类型分：home / search / detail / category / channel / updates |
| `visitor_days(day, uv)` + `visitor_ips(day, ip_hash)` | UV 聚合永久保留，IP 哈希明细保留 90 天后滚动清除 |
| `referrers(day, host, count)` | 来源域：google / bing / baidu / 直接访问 / AI 引擎（perplexity 等） |
| `search_logs` 加列 | `zero_count`（零结果次数）、`synonym_count`（同义词触发次数） |
| UA 分类 `ua_class` | human / search_bot / ai_bot / other——**AI 爬虫（GPTBot/PerplexityBot/ClaudeBot/Bytespider）单独识别，GEO 做没做成就看这条曲线** |

约束：IP 加盐哈希不存明文；完整沿用现有统计口径（爬虫排除/站长排除/站点时区分日/写失败掉单横幅）；写入端聚合计数 + 静默失败，不做事件明细流——SQLite 扛得住，这个量级不需要事件系统。

### 8.2 报表层（后台五个页签，ECharts 图表）

| 页签 | 回答的问题 |
|---|---|
| 流量总览 | PV/UV 趋势（7/30/90 天 + 环比）、来源域 Top、真人 vs 搜索引擎 vs AI 爬虫占比 |
| 搜索分析 | 热搜 Top、**零结果词 Top（最值钱的表——直接告诉你用户想要库里没有的东西，选题/扩容依据）**、同义词触发率、搜索→点击转化率（搜了没点 = 白搜） |
| 内容分析 | 类型/平台/频道分布与趋势、失效率曲线、自动换源成功率、频道产出榜（哪个频道在凉，一目了然） |
| 转化漏斗 | 投稿 → 审核 → 入库 → 点击 → 举报率，每一步转化 |
| 系统健康 | 同步状态、备份状态、限流触发次数、统计掉单次数——运维问题不出这个页签 |

通用能力：日期范围选择、环比上一周期、每个表格支持 CSV 导出。

### 8.3 实现要点

- 图表用 **ECharts 5**（Apache 项目、国内生态最熟、BootCDN 有收录），同样走 §2.1 的 CDN + SRI + 本地回退策略；只加载核心包（折线/柱/饼够用）
- 报表查询全部打聚合表 + 60s 缓存，与前台零竞争
- 详情页 PV 与外链点击分开统计——「看了详情没点链接」和「点了链接」是两个不同信号，前者反映内容质量，后者反映链接质量

---

## 9. 权限与表单

- 单站长模型不变（`admins` 一行，argon2id，Auth 中间件守 admin 应用）。
- TP 内置 CSRF token 替换手写实现；投稿/举报/登录限流**平移文件级 `rate_limit()`**（口径与 DISTINCT IP 统计耦合，不用 think-throttle）。
- TP Validate 用于投稿/设置/批量录入；`moderation.php` 的违禁词硬闸与三档审核语义平移不改。

---

## 10. 部署与维护（1Panel / OpenResty + PHP84 容器）

- `vendor/` 随包发布，服务器零 composer；`tools/pack_web.py` 改造打包新结构。
- nginx：TP pathinfo 重写（`fastcgi_split_path_info`）+ `location /storage|/runtime { deny all }` + sqlite 文件 deny；root 指容器内路径带 `/public`。
- 权限：解压后 `find -type d -exec chmod 755` + `storage/` `runtime/` 775（FPM 用户 www-data uid=1000）；排障沿用 `docker exec --user www-data` 流程，`diagnose.php` 改写覆盖 TP 结构（扩展检查含 `fileinfo`）。
- cron：`php think sync:auto`，时间表不变（:15/:45）。
- 上线即切换：全新目录部署 → `sync all` 导入 → 验收 → 切 nginx root → GSC/必应提交新版 sitemap。旧目录直接下线归档，无回滚并行期。

---

## 11. 风险

| # | 风险 | 等级 | 对策 |
|---|---|---|---|
| 1 | **搜索语义实现走样**（短词回退/同义词/兜底逻辑重写丢细节） | 🔴 高 | `repo.php`/`alias.php` 平移不改逻辑；20+ 条查询用例做单测（对拍规格，不再对拍旧站） |
| 2 | **SEO 从零做但有低级错误**（noindex 泄漏、canonical 冲突、软 404） | 🟡 中 | §5 验收清单逐条勾；上线后 GSC 盯 2 周 |
| 3 | SQLite 写锁竞争（同步 vs 统计） | 🟡 中 | 沿用已验证参数：500 条/事务、busy_timeout=5000、统计静默失败 + 横幅 |
| 4 | Bootstrap 视觉走样（urldb 风格复刻不到位） | 🟡 中 | 主题层先出首页对照稿确认再铺开 |
| 5 | 注入槽位被滥用/植入恶意脚本 | 🟢 低 | 唯一入口 = 已登录管理员 + 变更审计日志 |
| 6 | Composer/TP 在容器水土不服（pathinfo/权限） | 🟡 中 | 本地 Docker 模拟 1Panel 结构先跑通 |
| 7 | 统计口径回归（爬虫误伤/时区分日/站长排除） | 🟡 中 | `test_stats_scope.php` 38 项用例平移，作为验收门禁 |
| 8 | 收录清零期流量低谷 | 🟢 已接受 | 老板已拍板。缩短真空期：重构期间 GitHub Actions 采集照常跑，上线当天 `sync all` 一次到位 |

---

## 12. 优化建议与增值项

### 12.1 性能（按收益排序）

1. **全页缓存**：分类落地页/频道页内容稳定，TP 视图缓存 5 分钟，`repo_mark_dirty()` 统一失效——现站只缓存了统计查询，新框架顺手做页面级缓存，分类页耗时可再降一个量级
2. **搜索结果缓存**：query + 参数 hash → 60s 缓存（FTS5 查询是全站最贵的操作，热搜词命中率会很高）
3. **OPcache**：确认 PHP84 容器 `opcache.enable=1`、生产 `validate_timestamps=0`；TP 生产配置 `app_debug=false`、`app_trace=false`（这两项忘了关是 TP 站最经典的性能自杀）
4. **SQLite 调优**：WAL + `synchronous=NORMAL` + `mmap_size`（只读查询受益）
5. **HTTP 层**：OpenResty 开 brotli + HTTP/2；CDN 资源天然命中浏览器缓存，主题 CSS 带 `?v=` 版本号 + `Cache-Control: immutable`

### 12.2 安全

6. **SRI 全覆盖**（见 §2.1）——公共 CDN 投毒前科是发生过的事，不是理论风险
7. 安全响应头：`X-Frame-Options: DENY`、`X-Content-Type-Options: nosniff`、`Referrer-Policy: strict-origin-when-cross-origin`；不设 CSP（§7.2 已说明，会杀广告和统计）
8. **后台路径别名**：`/admin` 改为后台设置的可配置路径；登录页不进 sitemap、加 noindex——现站「导航不放入口」的策略保留并加强

### 12.3 运维

9. **每日数据库备份（重要）**：GitHub 仓库只救得回 resources——**settings、pan_accounts（Cookie）、promo_tasks、submissions、reports、logs 都不在仓库里**，重导不回来。新增 `php think backup:db`（SQLite `.backup` 热备 API，不锁库），cron 每日 04:00，保留 14 份，备份目录放 storage 外
10. **同步停滞告警**：cron 检查 `sync_state.json` 的 `last_run` 超 2 小时未动 → 推送通知（Server酱/TG bot 任选）。同步悄悄断掉 = 数据静默停更，是最常见的慢性故障
11. 上线即提交 GSC + 必应站长 + 百度站长，三份 sitemap

### 12.4 增值项（低成本高价值，P2 顺带做）

12. **RSS/Atom feed**：全站最新收录 + 追更日历两个 feed——回访留存 + SEO/GEO 双重信号，实现约半天
13. **OpenSearch 自动发现**：一行 `<link rel="search">`，浏览器地址栏可直接调起站内搜索
14. **OG 标签补全**：og:title/description/type 全站覆盖，og:image 用默认站标（无封面图体系下的替代方案），至少保证微信/ TG 分享卡片不裸奔

## 13. 阶段划分与优先级

| 阶段 | 内容 | 交付判据 | 工作量 | 优先级 |
|---|---|---|---|---|
| **P0 脚手架** | TP8 初始化 + SQLite 接入 + 本地 1Panel 模拟环境跑通 | 容器内路由/权限/pathinfo 全通 | 1 天 | P0 |
| **P1 数据与逻辑层** | service 平移（repo/alias/stats/health/moderation/quark/promo/settings）+ schema/FTS5 原生 SQL + sync/crawl 命令化 + **Inject service** + **统计采集层（§8.1，埋点随 P2 前台就位）** | `sync all` 从 GitHub 全量导入成功；20+ 查询用例单测通过 | 4 天 | **P0（地基）** |
| **P2 前台 + SEO/GEO** | 全部前台路由 + Bootstrap 主题层视图 + Seo service（sitemap/robots/canonical/JSON-LD）+ Geo（llms.txt/AI 爬虫/事实性摘要）+ **广告/统计槽位渲染** | §5/§6 验收清单全勾；首页冷启动 <100ms、搜索 <200ms | 4~5 天 | **P0（流量命脉）** |
| **P3 后台** | 登录/CSRF + 模块 Bootstrap 化 + jQuery 批量操作 + 安装向导 + **注入设置页（7 槽位）** + **真统计模块（§8：采集层 schema v3 + 五页签报表）** | 38 项统计口径测试过；投稿审核全链路通；注入槽位实测渲染；五页签报表有数且与日志表对账一致 | 4~6 天 | P1 |
| **P4 上线** | pack 改造 + diagnose 改写 + 部署 → `sync all` → 验收 → 切 nginx → GSC/必应提交 | 线上搜索/sitemap/注入代码全部工作正常 | 1~2 天 | P1 |

**合计约 14~18 人日。**

优先级逻辑：P1 地基（Inject service 与统计采集层前后台都依赖，采集埋点必须在 P2 前台上线时就位，否则数据断档）→ P2 前台/SEO/GEO → P3 后台（含真统计）→ P4 切换。数据采集在 GitHub Actions 上照常运行，与重构完全解耦；上线当天一次 `sync all` 补齐真空期数据。

## 14. 验收门禁

- [ ] `sync all` 全量导入成功，资源数与仓库 counts 一致
- [ ] 20+ 搜索用例（短词/同义词/空结果/三种排序）符合规格
- [ ] SEO 清单逐条勾（noindex/canonical/sitemap/robots/结构化数据/软 404）
- [ ] GEO：`/llms.txt` 可访问、AI 爬虫 UA 实测可抓、详情页事实摘要段输出
- [ ] 注入：7 个槽位粘贴测试代码实测渲染，普通输入路径转义不受影响，变更进 logs
- [ ] 统计口径 38 项测试全过
- [ ] 性能：首页 <100ms / 搜索 <200ms / sync auto 幂等
- [ ] 安全：CSRF/限流/argon2id/storage deny 全部实测
- [ ] CDN 资源带 SRI 实测（篡改模拟 → 浏览器拒绝加载）+ 断网回退本地文件生效
- [ ] `backup:db` 产出可恢复的 .sqlite 备份，恢复演练一次
- [ ] RSS/`/llms.txt`/OG 标签用校验器验证通过
- [ ] 真统计：模拟访问/搜索/点击后五页签报表出数正确；AI 爬虫 UA 正确归类；IP 哈希不落明文；掉单横幅可复现
