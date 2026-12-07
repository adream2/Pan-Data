# 盘搜 web2 上线部署文档（1Panel / OpenResty + PHP84）

对应方案：`docs/rebuild-thinkphp-plan.md` v2.2 · 部署目标：老板服务器 `pansou.lxzt.fun`

## 0. 交付物打包

```bash
# 本地（有 PHP + Composer + Node 的机器）
cd web2
composer install --no-dev --optimize-autoloader   # 或直接使用现有 vendor/（已含）
# 前端样式（Tailwind CSS 4，改过模板后要重新构建）
cd web2 && npm run build                          # 产物 public/assets/app.css
# 打包：zip 无顶层目录，含 vendor/，不含 storage/app.sqlite 与 node_modules
```

**vendor 必须随包发布**（服务器不跑 composer）；**node_modules 不打包**（样式已预编译）。
**storage/app.sqlite 不打包**——上线后 `sync all` 从 GitHub 重新导入。

## 1. 服务器环境前置检查（PHP84 容器内）

```bash
docker exec PHP84 php -m | grep -E "pdo_sqlite|sqlite3|curl|mbstring|fileinfo"
docker exec PHP84 php -i | grep -E "opcache.enable"    # 必须为 On
```

缺扩展在 1Panel → PHP84 → 设置 → 安装扩展。

## 2. 解压与权限（沿用已知排障流程）

```bash
# 面板解压不带权限位，必须重打：
docker exec PHP84 find /www/sites/pansou.lxzt.fun/index -type d -exec chmod 755 {} \;
docker exec PHP84 chmod -R 775 /www/sites/pansou.lxzt.fun/index/storage \
  /www/sites/pansou.lxzt.fun/index/runtime
# FPM 用户 www-data(uid=1000)：排障必须用 --user www-data，root 检查无效
docker exec --user www-data PHP84 ls /www/sites/pansou.lxzt.fun/index/storage
```

## 3. nginx 配置（OpenResty）

关键差异 vs 旧站：TP 走 pathinfo，root 指向 `index/public`。

```nginx
root /www/sites/pansou.lxzt.fun/index/public;
index index.php;

location ~* ^/(storage|runtime)/ { deny all; }
location ~* \.(sqlite|sqlite-wal|sqlite-shm)$ { deny all; }

location / {
    try_files $uri $uri/ /index.php?$query_string;
}
location ~ [^/]\.php(/|$) {
    include fastcgi_params;
    fastcgi_pass unix:/run/php/php8.4-fpm.sock;   # 按容器实际 sock
    fastcgi_index index.php;
    fastcgi_split_path_info ^((?U).+\.php)(/?.+)$;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    fastcgi_param PATH_INFO $fastcgi_path_info;
    fastcgi_read_timeout 300;
}
# 静态资源缓存
location ~* \.(css|js|woff2)$ { expires 30d; add_header Cache-Control "public, immutable"; }
```

`404 File not found / Primary script unknown` = FPM 没找到脚本，查 root 路径与权限，与代码无关。

## 4. 安装（浏览器三步向导，无需 SSH）

```bash
# 解压后直接打开浏览器：
#   https://pansou.lxzt.fun/install
# 第 1 步 环境自检（PHP 版本/扩展/storage 可写/FTS5/public 根目录安全检查）
# 第 2 步 站点名称 + 完整地址 + 管理员账号密码；境内服务器在"数据拉取设置"里填代理/Token
# 第 3 步 分批导入（热数据 + 68 个历史分片，约 123k 条，实测 2~3 分钟）
# 装完自动登录并跳转后台；向导自动锁定（重复访问提示已安装）
```

命令行替代（无 web 权限时）：`php think init admin '<密码>'` + `php think sync all`。

## 5. cron（1Panel 计划任务，容器内执行）

```cron
# 数据增量同步（:15/:45 避开采集 :07/:37 写入）
15,45 * * * * php /www/sites/pansou.lxzt.fun/index/think sync auto
# 每日备份（settings/Cookie/任务不在 GitHub 仓库！保留 14 份）
5 4 * * * php /www/sites/pansou.lxzt.fun/index/think backup:db
# 每日 IP 明细清理 + 备份清理（backup 自带保留 14 份）
10 4 * * * php /www/sites/pansou.lxzt.fun/index/think sync prune   # 见下方说明
```

> `sync prune` 未实现为独立命令，visitor_ips 90 天清理可在 backup cron 前手工跑一次 SQL，或后续加命令。
> **同步停滞告警**：监控 `storage/sync_state.json` 的 last_run 超 2 小时未动 → Server酱/TG 通知（1Panel 健康检查或外部监控均可）。

## 6. 上线切换与 SEO 收尾

1. 后台 → 设置 → 外观 → 站点完整地址填 `https://pansou.lxzt.fun`
2. 验收清单（`docs/rebuild-thinkphp-plan.md` §14）逐项过
3. GSC / 必应站长 / 百度站长提交 `https://pansou.lxzt.fun/sitemap.xml`
4. 旧站 `web/` 目录下线归档（不做并行期，方案已定）

## 7. 本地验收状态（2026-12-07 实测）

| 项 | 结果 |
|---|---|
| 前台 15 类路由（首页/搜索/详情/分类/频道/追更/投稿/API） | 全 200 |
| 详情页 GEO 事实摘要 / mirrors / 同剧版本 / 再搜一下 | 正常 |
| 301 `/detail?id=` → `/s/{id}` | 301 ✓ |
| 软 404 防线（未知路径） | 真 404 ✓ |
| sitemap 索引 + core + res 分片 / robots / llms.txt / rss / opensearch | 全 200 |
| 投稿 → 风控 → 待审 → 后台审核通过 → 入库 | 全链路 ✓ |
| 批量审核 / 举报队列 / 批量录入 / 拉新 / 账号 / 设置 | 全 200 |
| 注入槽位（head/footer/详情广告）原样渲染 | ✓ |
| 真统计：PV/UV/UA 四分类（AI 爬虫单独识别）/ 零结果词 / 同义词触发率 | 落库 ✓ |
| `think backup:db`（VACUUM INTO 热备 86.2MB） | ✓ |
| `think sync index`（GitHub 直连，123,240 条 / 68 分片） | ✓ |
| CDN（BootCDN+SRI）+ 本地兜底 | bootstrap/jquery/echarts 全 200 |

## 8. 已知差异与注意事项

- **think-orm 与自研 PDO 撞名**：lib 层函数已改名 `sdb()/surl()/sredirect()`，TP 的 `db()/url()/redirect()` 保持框架语义，两者勿混用
- **会话**：`app/middleware/NativeSession.php` 替代 TP SessionInit，全站统一原生会话（cookie 名 `pansou2_sid`）
- **统计口径**：本机 127.0.0.1 / 站长会话恒定排除（线上由反代 XFF 取真实 IP）
- **后台路径别名**：当前固定 `/admin`，如需随机路径在 nginx 层 rewrite（后续可做成设置项）
- 注入代码（广告/统计）为唯一 raw 输出通道，变更进 `logs`（kind=setting_inject）审计
