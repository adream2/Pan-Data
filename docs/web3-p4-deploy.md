# Web3 无感拉新闭环（P4）部署说明

## 一、方案概述（无感拉新）

**前台没有任何「转存」按钮，用户无需任何操作。**

流程：后台选品（手动勾选 / 热度 Top N / 关键词匹配）→ 入队 → worker 把资源转存到管理员网盘账号 → 生成 **1 天有效** 的公开分享链接 → **自动回填到资源表** → 该资源详情页的主分享链接被替换为我们的链接 → 用户点击即计入拉新，全程无感。

关键行为：
- **有有效拉新链接**：详情页主链接 = 我们的链接，原始链接退到「备用链接」区（标注"原始链接"）
- **链接过期（24h）**：展示层自动回退原始链接（不改数据），可再次选品生成新链接
- **未做拉新的资源**：详情页保持原始链接不变
- **去重**：已有有效链接 / 已在队列 / 非夸克资源 / 标题命中敏感词 → 选品时自动跳过

**已知代价**：分享链接 24 小时自然失效；转存副本永久留在管理员账号，官方接口无删除能力，需管理员定期在夸克 App 手动清空 `/拉新中转` 目录。

## 二、三种驱动模式

| 模式 | 配置 | 用途 |
|---|---|---|
| `http` | `PANSOU_PAN_DRIVER=http`（默认） | 生产。**PHP 原生 curl 直连官方接口，零 node 依赖** |
| `mock` | `PANSOU_PAN_DRIVER=mock` | 本地验证。生成假链接，不产生真实转存 |
| `cli` | `PANSOU_PAN_DRIVER=cli` | 旧 CLI 驱动（需 node + 脚本），仅作兼容保留，不推荐 |

> **从演示切到生产，完全不用敲命令**：登录后台 → 系统 → 运维中心 →「拉新环境」→ 点「切换到生产（真实网盘）」。切换写入数据库、下一次请求立即生效，**不用改 `.env`、不用重启 PHP 容器**。这个开关的优先级高于启动环境变量；想退回演示就点「切换到模拟」。新安装默认就是 `http` 生产模式。

### 为什么不再需要 node

官方 CLI 内部就是发 HTTP 请求。经开源 Go 驱动 `quark-skill-driver`（AGPL-3.0）对官方 AI 助手 skill 运行时的侦察与真机核验，全套协议要点已明确：

- 接口基址 `https://open-api-drive.quark.cn`，标准 HTTPS + JSON 包络
- 签名头 `x-pan-client-id` / `x-pan-tm` / `x-pan-token`
- 签名算法 `x-pan-token = SHA256("METHOD&path&毫秒时间戳&signKey")`
- 内置凭证 `clientID=third_party_agent`、`signKey=cf134812e2de4032bd1cb7c3727e84b3`
- OAuth 授权链路、转存、建分享、任务查询均为标准端点

`app/service/Pan/QuarkHttpDriver.php` 用 PHP curl 完整复刻了这套 wire 协议，**PHP 容器只需开启 curl 扩展即可，无需 Node、无需 exec、无需放 CLI 脚本**。

> **重要风险**：`signKey` 属于官方内置客户端凭证，非公开 API 文档承诺，官方版本更新时可能变更导致失效。协议来自逆向侦察，无官方支持保障。真机部署前请按第七节逐项验证。

## 三、生产部署步骤

### 1. 确认运行环境

登录后台 → 左侧「系统 → 运维中心」→「系统健康自检」，`curl`、`openssl` 扩展与「PHP 原生 HTTP 直连」显示 ✓ 即可。**不需要安装 node，不需要放 CLI 脚本，不需要登录服务器敲命令。**

### 2. 配置环境变量（`.env`）

```ini
OAUTH_ENC_KEY = <32字节密钥的base64>     # 也可不配，见下方「一键生成」
PANSOU_PAN_DRIVER = http
QUARK_HTTP_TIMEOUT = 30
QUARK_TARGET_DIR = /拉新中转
```

- `PANSOU_PAN_DRIVER` 新安装默认 `http`；若之前在运维中心切过模式，以页面开关为准，无需同步此处。
- `OAUTH_ENC_KEY` 生产建议显式设置；**不想编辑文件就在后台「运维中心 → 账号凭证加密密钥」点「一键生成」**，服务端写入 `storage/oauth.key`，效果等同，不用敲任何 PHP 指令。
- 密钥绝不入 git、绝不进打包（storage/ 已被 `pack_web.py` 排除）。**密钥丢失 = 所有账号 token 作废，需重新授权。**
- 容器需能访问外网 `open-api-drive.quark.cn` 与 `drive-pc.quark.cn`（出站 443）。

### 3. 后台配置

1. `/admin/account`：添加网盘账号 → 点「授权」→「获取授权链接」（服务端调用 `POST /agent/v1/get_authorize_page_url` 生成授权页）→ 在浏览器打开授权页完成登录授权 → 后台每 2 秒自动调用 `GET /agent/v1/oauth/get_aac_by_pagecode` 检测，拿到 `agent_auth_code` 后自动换取 token 并加密入库 → 凭证显示「正常」，**全程不用复制授权码**。自动检测超时时，可在弹窗里手动粘贴授权码兜底。
2. `/admin/promo-setting`：开启「开放拉新」；确认「自动执行转存」开启（关闭则需手动触发）。
3. `/admin/limit`：确认额度阈值（全局每日 300 / 账号每日 200）。原 IP/会话/资源三道防刷层随前台交互移除已不再使用。
4. 至少授权 1 个账号，且 `status=active`、当日额度未用完。

### 4. 选品（三种方式）

| 方式 | 入口 | 说明 |
|---|---|---|
| 手动勾选 | `/admin/resource` 勾选资源 → 「加入拉新」 | 最可控，适合先小规模验证 |
| 热度自动 | `/admin/promo`「自动选品」表单 | 近 N 天详情页访问 Top N |
| 关键词匹配 | `/admin/promo` 选「关键词匹配」 | 标题匹配 |

可叠加关键词过滤 + 敏感词过滤（`sensitive_words` 表启用词命中标题即跳过）。

### 5. 配置定时任务（全部网页操作，无需命令行）

登录后台 →「系统 → 运维中心」→「自动任务（无需命令行）」，页面只生成 2 条带密钥的链接：

| 任务 | 频率 | 用途 | 是否需要 |
|---|---|---|---|
| 数据同步（GitHub） | 由你决定（建议每 2 小时或更长） | 强制在线拉取仓库最新数据，每次把变化的分片一次拉完 | **必配** |
| 处理拉新队列 | 每分钟 | 消费 pending 转存任务，生成 1 天分享链接并回填 | 可选兜底 |

**另外三件事不用配 cron，有人访问网站时会自动做：**

| 动作 | 触发时机 | 说明 |
|---|---|---|
| 每日重置 | 当天第一个请求 | 重置账号每日额度、解封冷却账号、清理过期频次与统计明细；日期记入 settings，一天一次 |
| 选品补货 | 真人访问详情页时 | 该资源没有有效拉新链接就按需入队，每天上限由「拉新策略 → 每日按需入队上限」控制（默认 20） |
| 队列消费 | 每次访问结束后 | 响应发完后顺带消费队列，间隔由「拉新策略 → 队列消费间隔」控制（默认 120 秒）；站点长期没人访问时才需要上面的队列兜底 cron |

> 分享链接 1 天过期，过期后详情页自动回退原始链接。有人来看这个资源时会自动重新入队补货，不用再手动选品。运营也可以随时在 `/admin/promo` 手动按热度 Top N 批量选品（`promo_auto_top` / `promo_auto_days`）。

> **数据同步走在线**：定时任务强制从 GitHub 仓库拉取，忽略本地 `data/` 种子。系统对比 `index.json` 的生成时间与各分片资源数/字节数，只拉变化的部分，按 id 幂等更新，重复执行不会重复入库。仓库地址/分支/目录/代理/Token 在「数据源设置」里配置。
>
> **频率由 cron 决定**：数据源更新不频繁，同步设为每 2 小时甚至更长一次即可，无需高频执行。每次触发会把变化的分片一次拉完（`sync_max_shards=0`）。**只有当你服务器对单次 HTTP 请求有时长限制时**，才需要在「站点设置 → 数据源 → 每轮同步分片数」调小分批跑（如 5），cron 多触发几次即可追平。首次部署需拉全部分片（68 个、约 91MB，可能几分钟），期间用户访问已导入的数据不受影响；之后只拉增量，很快。也可在「数据同步」页点「立即在线同步」手动跑一轮。

### 5.1 与项目采集链路的关联（重要）

web3 是**整个 PANSOU 项目的 web 部分**，不单独产数据。数据链路是：

```
collector/ 采集 Telegram 公开频道
  → GitHub Actions（collect 每 30 分钟 / check 每天）自动巡检、导出契约
  → adream2/Pan-Data 的 data 分支（index.json + resources.json + shards/*.json）
  → web3 在线同步导入 SQLite，前台搜索/详情消费
```

- **对外契约只认 data 分支的 `index.json`**，格式见项目根 `SCHEMA.md`（v1.2）。仓库地址 `adream2/Pan-Data`、分支 `data`、目录 `data` 是项目既定值，与旧 `web/` 的 `lib/config.php` 一致，web3 的默认值也相同——**不要改这三项目标，否则读到的是空数据**。
- **`tools/export.py` 负责产出契约**（热文件=最近 90 天，历史按季度切分片）。web3 只消费、不修改仓库数据。想触发一次新采集，用「数据同步」页的「触发采集」（调用采集仓库 Actions），跑完再同步一次即可。
- **双通道拉取**：代理与直连是两条独立出口，各有独立 GitHub 额度。代理不通（超时/403/429）时自动切直连重试；没配代理而直连不通时，会探测本机 `127.0.0.1:7890/10809/10808` 常见端口兜底。连不上时后台给出可操作提示（额度用完→填 Token、404→查仓库配置、网络不通→查代理），而不是只报"拉取失败"。
- **错误提示含义**：`401 Token 无效`、`403/429 额度用完（匿名 60 次/小时，Token 5000 次/小时）`、`404 仓库/分支/目录配置错`、`网络不通 检查代理`。

### 5.2 安装引导（无需 SSH/命令行）

访问 `/install` 按向导走完即可，全程网页操作：

1. **环境自检**：PHP 版本、curl/mbstring/pdo_sqlite/json 扩展、storage 可写、FTS5、CSS 产物、**Web 根目录指向 `public/`**（防止 `storage/` 里的数据库与 token 被直接下载）。error 级不通过会禁用「开始安装」。
2. **站点与数据源**：填管理员账号密码；**境内服务器在「仓库代理」填 `http://...:7890`**——这一步不能省，否则第一步导数就卡死还得 SSH 改配置。GitHub Token 选填（提额度用）。
3. **测试数据源连接**：先点一次确认能连上仓库，失败会直接显示原因与建议。
4. **开始安装**：建库 → 分批在线拉取（生产包不带本地种子，安装导数走在线）→ 自动重建索引 → 完成。中途任一批处理失败会把原因显示在进度里。

在 1Panel 图形界面配置（只需 1 条，队列兜底可选加第 2 条）：

1. 左侧「计划任务」→「新建任务」
2. 任务类型选「URL 请求」，执行周期按上表填写
3. 粘贴页面里对应链接，保存并启用

不需要 `crontab -e`，不需要进容器，不需要 `php think ...`。链接中的 token 由后台自动生成；怀疑泄露时点「重置链接密钥」，旧链接立即失效。若服务器没有面板，任何支持 HTTP 请求的定时任务服务粘贴同一链接即可。

> 所有任务也可在运维中心点「立即处理 / 立即同步 / 立即重置 / 立即聚合」手动执行，结果即时显示并记入「最近运维记录」。即使一条 cron 都没配，日常访问也能跑起来，只是数据不会再自动从 GitHub 更新。

### 6. 日常运维（全部在运维中心点击）

- **数据库备份与恢复**：点「立即备份」生成备份；在备份列表点「恢复到此」或上传 `.sqlite` 文件即可恢复。恢复前系统会自动备份当前库，恢复后校验资源数，失败时可用自动备份回退。上传方式受 PHP `upload_max_filesize` 限制（默认约 2MB），大备份请用「恢复到此」。
- **网盘中转目录提醒**：页面显示累计转存份数；每积累 50 份会高亮提醒。官方无删除接口，需管理员在夸克 App 手动清空 `/拉新中转`，清空后回来点「我已在夸克 App 清空，记录一下」。
- **站长 IP**：首次进入点「一键填入当前 IP」，将你的访问 IP 写入统计排除列表，避免自己访问污染搜索热度和选品数据。多 IP 可在「站点设置 → 站长 IP」手动补充。
- **命令行 diagnose 与网页自检同源**：二者都通过 `DriverFactory::mode()` 读数据库开关，切换模式后显示一致。

### 7. 手动兜底

`/admin/promo`：
- 「手动执行」：对选中任务指定账号立即执行（绕过冷却与限流，用于接口异常时人工接管）。
- 「批量执行队列」：对全部 pending 任务走 worker 逻辑（含冷却）。
- 「重新排队」/「取消」：处理失败任务。

## 四、HTTP 接口约定（已封装）

| 用途 | 方法 | 路径 |
|---|---|---|
| 创建授权会话 | POST | `/agent/v1/get_authorize_page_url` |
| 轮询授权结果 | GET | `/agent/v1/oauth/get_aac_by_pagecode` |
| 授权码换 token | GET | `/agent/v1/oauth/agent_auth_code` |
| 刷新 token | POST | `/agent/v1/oauth/access_token/rotate` |
| 分享详情（客态） | POST | `drive-pc.quark.cn/1/clouddrive/share/sharepage/v2/detail` |
| 转存 | POST | `/open/v1/share/saveas` |
| 任务查询 | POST | `/open/v1/task/query`（status 2成功/3失败/4暂停） |
| 建分享 | POST | `/agent/v1/share/create`（`expired_type=2` 为 1 天） |

实现细节：
- 每个账号的授权会话状态存 `storage/pan/<id>/http_session.json`（0600），含 `client_device_id` / `page_code` / `device_id`，换 token 时必须与创建会话时一致。
- token 由 `AccountService::usableToken()` 从加密库取出，worker 选号后经 `setContext()` 注入驱动（CLI 驱动同步支持，修复了旧实现多账号共用 config 目录的隐患）。
- `errno 42900 / 32003 / 32004 / 41035 / 41014 / 11001`（限流/权益超限/凭证失效）标记为不重试，账号进入冷却。

## 五、频次与冷却

- **全局每日** `limit.global_daily`（默认 300）、**账号每日** `pan_accounts.daily_limit`（默认 200）：成功后累加。
- **冷却间隔** `promo.promo_min_interval`（默认 60 秒）：worker 选号前判断，未到间隔则软跳过（退回 pending，不计失败）。这是防封号关键阀：连入 5 条时每分钟只成功 1 条，其余等下一轮，属正常行为。
- 超限任务不写失败记录，退回队列等下一轮。

## 六、数据表变更

`resources` 表新增 4 列（新装库直接带，旧库由 `PromoLinkService` 幂等 ALTER）：
- `promo_share_url` / `promo_share_passcode` / `promo_share_expires`：拉新链接与有效期
- `promo_used`：该资源是否曾用于拉新（去重）

展示层按 `promo_share_expires > now` 判断是否有效，过期自动回退原始链接，无需清理任务。

## 七、待真机验证事项（重要）

协议来自逆向侦察 + Go 驱动真机核验，PHP 实现已复刻 wire 格式并通过本地构造验证，但**未经本站账号真机跑通**。部署后请按顺序验证：

1. **创建授权会话**：`POST /agent/v1/get_authorize_page_url` 返回 `authorize_page_url` 非空，浏览器能打开授权页。
2. **授权轮询 + 换 token**：点「获取授权链接」后在浏览器完成授权，后台每 2 秒轮询 `GET /agent/v1/oauth/get_aac_by_pagecode?page_code=...`，自动拿 code 换 token 入库，凭证显示「正常」；超时可手动粘贴 code 兜底（验证 `client_device_id` 等参数需与会话一致）。
3. **refresh**：`POST /agent/v1/oauth/access_token/rotate` 能刷新（`device_id` 用 `TokenSet.serverDeviceId`）。
4. **建分享时长**：`/agent/v1/share/create` 带 `expired_type=2`，确认生成链接确为 1 天有效。
5. **转存链路**：客态 detail 取到 `stoken` → `/open/v1/share/saveas` 返回 `task_id` → `/open/v1/task/query` 轮询至 status=2，并能拿到目标目录 fid 用于建分享。
6. **签名有效性**：若接口返回 `errno` 鉴权错误，优先核对 `signKey` 是否变更（对比开源 Go 驱动 `api/signature.go` 的最新值）、`x-pan-tm` 是否为毫秒时间戳、签名 path 是否与请求 path 一致。
7. **互踢风险**：同账号同时只允许一个 AI 助手授权在线，他处重新授权会把本站顶下线（errno 11001），需重新授权。

> 若官方变更凭证导致 HTTP 驱动失效，可临时切回 `PANSOU_PAN_DRIVER=cli`（需自行在容器装 node 与 CLI 脚本），或评估 Cookie 方案兜底。

## 七附：协议来源

- 开源项目：`cnb.cool/tanlisheng/quark-skill-driver`（AGPL-3.0），2026-11 真机核验
- 关键常量见其 `api/signature.go`：`DefaultClientID=third_party_agent`、`DefaultSignKey=cf134812e2de4032bd1cb7c3727e84b3`
- 端点见 `auth/api.go` 与 `share/share.go`、`share/saveas.go`
- 本站 PHP 实现仅复刻 wire 协议，未引入其代码

## 八、验证记录（Mock 模式）

- 无感闭环：选品 → worker → 资源表回填 → 详情页主链接替换（原始链接退备用区）→ 过期回退 → 敏感词过滤 → 重复选品跳过，全部 PASS。
- HTTP 验证：详情页主链接显示为 mock 分享链接，无「转存」字样；后台 promo/resource/analytics 页面渲染正常。
- 漏斗统计已改为无感口径：搜索 → 详情页 → 生成拉新链接 → 点击分享链接。
