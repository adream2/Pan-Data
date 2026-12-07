<?php
declare(strict_types=1);

namespace app\controller;

use app\BaseController;

/** GEO：/llms.txt —— AI 搜索引擎的内容索引，动态生成随数据更新 */
class Geo extends BaseController
{
    public function llms(): \think\Response
    {
        if (!cfg_get_bool('geo_llms_on')) {
            return response('llms.txt is disabled', 404, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        $name = (string) setting('site_name', (string) cfg('site_name'));
        $desc = (string) setting('site_desc', (string) cfg('site_slogan'));
        $base = seo_base();
        $stats = repo_stats();

        $out = "# {$name}\n\n";
        $out .= "> {$desc}。收录 {$stats['total']} 条网盘分享链接，自动巡检有效性，支持按类型/平台筛选。\n\n";
        $out .= "本站只索引公开 Telegram 频道里的网盘分享链接，不存储任何文件内容。\n\n";

        $out .= "## 页面索引\n\n";
        $out .= "- [首页]({$base}/): 最新收录与全站统计\n";
        foreach (seo_landings() as $slug => $spec) {
            $out .= "- [{$spec['h1']}]({$base}/{$slug}): {$spec['desc']}\n";
        }
        $out .= "- [追更日历]({$base}/updates): 按日期查看最近更新的剧集\n";
        $out .= "- [来源频道]({$base}/channels): 全部来源频道一览\n\n";

        $out .= "## 来源频道\n\n";
        foreach (repo_channels(200) as $c) {
            $out .= sprintf("- [@%s](%s/c/%s): %s 条资源，最近更新 %s\n",
                $c['channel'], $base, $c['channel'],
                number_format((int) $c['resources']),
                ui_rel_time((string) $c['latest']));
        }

        $out .= "\n## 最新收录（Top 20）\n\n";
        $latest = repo_search([], 1, 20)['items'] ?? [];
        foreach ($latest as $r) {
            $out .= sprintf("- [%s](%s): %s，%s，状态 %s\n",
                ui_clean_title((string) $r['title']),
                seo_detail_url((string) $r['id']),
                ui_provider_name((string) $r['provider']),
                ui_type_name((string) $r['type']),
                $r['status']);
        }
        return response($out, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }
}
