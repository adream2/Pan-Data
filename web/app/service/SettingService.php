<?php
declare(strict_types=1);

namespace app\service;

use think\facade\Db;

/** 设置元数据 + 白名单保存。所有后台设置页由此驱动。 */
class SettingService
{
    /** group => [字段 => [label, type, hint]]；type: text/textarea/code/switch/number/select/password */
    public const GROUPS = [
        'site' => ['label' => '站点信息', 'fields' => [
            'site_name' => ['站点名称', 'text'],
            'site_desc' => ['站点描述', 'text'],
            'notice' => ['站内公告', 'textarea', '显示在顶栏，留空不显示'],
            'site_url' => ['站点域名', 'text', '如 https://pansou.example.com，用于 canonical/sitemap'],
            'logo' => ['Logo URL', 'text'],
            'favicon' => ['Favicon URL', 'text'],
            'icp' => ['ICP 备案号', 'text'],
            'footer' => ['页脚文案', 'textarea'],
            'webmaster_ip' => ['站长 IP', 'text', '统计时排除，多个用英文逗号分隔'],
        ]],
        'seo' => ['label' => 'SEO 设置', 'fields' => [
            'title_tpl' => ['标题模板', 'text', '占位符：{title} {type} {year}'],
            'desc_tpl' => ['描述模板', 'textarea', '占位符：{title} {type}'],
            'keywords' => ['默认关键词', 'text'],
            'canonical_base' => ['Canonical 基址', 'text', '留空则取站点域名'],
            'sitemap_enable' => ['启用 Sitemap', 'switch'],
            'robots_txt' => ['自定义 robots.txt', 'textarea', '留空则使用默认规则（含 AI 爬虫放行）'],
        ]],
        'geo' => ['label' => 'GEO 设置', 'fields' => [
            'llms_enable' => ['启用 llms.txt', 'switch'],
            'llms_intro' => ['站点介绍', 'textarea', '写入 llms.txt 的事实性描述'],
            'faq_json' => ['FAQ 列表', 'code', 'JSON 数组：[{"q":"...","a":"..."}]'],
            'ai_bot_allow' => ['放行 AI 爬虫', 'switch'],
            'fact_summary_tpl' => ['事实摘要模板', 'textarea'],
            'geo_ai_robots_on' => ['robots 放行 AI 爬虫', 'switch'],
        ]],
        'search' => ['label' => '搜索设置', 'fields' => [
            'page_size' => ['每页条数', 'number'],
            'hot_words' => ['热门词数量', 'number', '首页展示几个热词'],
            'hot_words_default' => ['初始热词', 'text', '还没有人搜索时显示的兜底词，逗号分隔；有人搜索后自动换成真实热词'],
            'show_invalid' => ['显示失效资源', 'switch'],
            'show_unchecked' => ['显示未巡检资源', 'switch'],
            'alias_on' => ['启用别名扩展', 'switch'],
            'alias_extra' => ['额外别名', 'textarea', '每行一条：别名=词1,词2'],
        ]],
        'submit' => ['label' => '投稿设置', 'fields' => [
            'submit_open' => ['开放投稿', 'switch'],
            'submit_daily' => ['单 IP 每日上限', 'number'],
            'submit_dup_skip' => ['重复链接跳过审核', 'switch'],
        ]],
        'review' => ['label' => '审核规则', 'fields' => [
            'review_mode' => ['审核模式', 'select', 'all=全人工 / low_auto=低风险免审 / none=全免审'],
            'review_low_auto_targets' => ['低风险类型', 'text', '逗号分隔：ebook,software'],
            'review_notify_admin' => ['待审提醒', 'switch'],
            'report_auto_invalid' => ['自动失效阈值', 'number', '同资源独立举报达到此数自动标失效，0=关闭'],
            'report_auto_switch' => ['失效后自动换源', 'switch'],
        ]],
        'promo' => ['label' => '拉新策略', 'fields' => [
            'promo_open' => ['开放拉新', 'switch'],
            'promo_auto_approve' => ['自动执行转存', 'switch', '关闭后需在后台手动运行'],
            'promo_daily_limit' => ['全站每日上限', 'number'],
            'promo_min_interval' => ['转存最小间隔（秒）', 'number', '防封号，建议 60 秒以上'],
            'promo_auto_top' => ['每日选品数量', 'number', '后台手动选品时用；日常补货已改为详情页访问自动触发'],
            'promo_auto_days' => ['选品热度天数', 'number', '后台手动选品时用'],
            'promo_visit_quota' => ['每日按需入队上限', 'number', '用户访问详情页时自动补货的每天上限，0=关闭自动补货'],
            'pump_interval' => ['队列消费间隔（秒）', 'number', '有人访问时顺带处理队列的最小间隔，默认 120；留空由 cron 兜底'],
        ]],
        'source' => ['label' => '数据源', 'fields' => [
            'repo_github' => ['数据仓库', 'text', '定时在线同步拉取的仓库，格式 owner/repo'],
            'repo_branch' => ['分支', 'text'],
            'repo_dir' => ['目录', 'text'],
            'repo_proxy' => ['代理地址', 'text', '如 http://127.0.0.1:7890，留空直连'],
            'repo_token' => ['数据仓 Token', 'password', '仅读取仓库用'],
            'repo_timeout' => ['超时（秒）', 'number'],
            'sync_max_shards' => ['每轮同步分片数', 'number', '默认 8。每轮 cron 只拉这么多分片，多次自动续传；调大更快但可能触发 FPM 超时'],
            'github_repo' => ['采集仓库', 'text', '用于触发 GitHub Actions'],
            'github_token' => ['Actions Token', 'password', '需 actions:write 权限'],
        ]],
        'inject' => ['label' => '代码注入', 'fields' => [
            'head_enable' => ['启用头部注入', 'switch'],
            'head_code' => ['头部代码', 'code', '原样输出，仅管理员可改'],
            'footer_enable' => ['启用底部注入', 'switch'],
            'footer_code' => ['底部代码', 'code', '原样输出，仅管理员可改'],
            'ad_detail_top_on' => ['详情顶部广告', 'switch'],
            'ad_detail_top' => ['详情顶部代码', 'code'],
            'ad_detail_bottom_on' => ['详情底部广告', 'switch'],
            'ad_detail_bottom' => ['详情底部代码', 'code'],
            'ad_list_insert' => ['列表插入代码', 'code'],
            'ad_list_position' => ['插入位置（第 N 条后）', 'number', '0=不插入'],
            'ad_search_on' => ['搜索页广告', 'switch'],
            'ad_search' => ['搜索页代码', 'code'],
        ]],
        'stats' => ['label' => '统计口径', 'fields' => [
            'enabled' => ['启用统计', 'switch'],
            'exclude_bots' => ['排除爬虫', 'switch'],
            'exclude_self' => ['排除站长', 'switch'],
            'exclude_ips' => ['排除 IP', 'text', '多个用英文逗号分隔'],
            'hot_days' => ['热门统计天数', 'number'],
            'retention_days' => ['明细保留天数', 'number'],
        ]],
        'limit' => ['label' => '频次控制', 'fields' => [
            'enabled' => ['启用限流', 'switch', '仅限调试时关闭，关闭会写审计'],
            'global_daily' => ['全站每日上限', 'number'],
            'ip_hour' => ['单 IP 每小时', 'number'],
            'session_hour' => ['单会话每小时', 'number'],
            'per_resource_hour' => ['单资源每小时', 'number'],
            'submit_daily' => ['单 IP 每日投稿', 'number'],
        ]],
    ];

    public static function group(string $group): ?array
    {
        return self::GROUPS[$group] ?? null;
    }

    public static function values(string $group): array
    {
        $rows = Db::name('settings')->where('grp', $group)->order('sort', 'asc')->select()->toArray();
        $out = [];
        foreach ($rows as $r) $out[$r['key']] = $r['value'];
        return $out;
    }

    /** 只保存白名单字段，返回实际更新数 */
    public static function save(string $group, array $input, int $adminId): int
    {
        $meta = self::group($group);
        if ($meta === null) return 0;
        $n = 0;
        foreach ($meta['fields'] as $key => $def) {
            if (!array_key_exists($key, $input)) continue;
            $v = $input[$key];
            if (is_array($v)) continue;
            $v = trim((string) $v);
            if ($def[1] === 'switch') $v = $v === '1' || $v === 'on' ? '1' : '0';
            if ($def[1] === 'number') $v = (string) max(0, min(1000000, (int) $v));
            $where = [['grp', '=', $group], ['key', '=', $key]];
            if (Db::name('settings')->where($where)->find()) {
                $n += Db::name('settings')->where($where)
                    ->update(['value' => $v, 'updated_at' => now_utc()]);
            } else {
                // 新增设置项首次保存时自动建行，避免字段定义了却存不进去
                Db::name('settings')->insert([
                    'grp' => $group, 'key' => $key, 'value' => $v,
                    'type' => $def[1], 'label' => $def[0], 'sort' => 0,
                    'updated_at' => now_utc(),
                ]);
                $n++;
            }
        }
        return $n;
    }
}
