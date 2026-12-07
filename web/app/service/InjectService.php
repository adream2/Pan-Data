<?php
declare(strict_types=1);

namespace app\service;

/**
 * 代码注入。全站唯一原样输出通道，仅管理员可配置。
 * 用户可控输入永远不得进入这里。
 */
class InjectService
{
    public static function headHtml(): string
    {
        return (string) ((string) setting('inject.head_enable', '0') === '1'
            ? setting('inject.head_code', '') : '');
    }

    public static function footerHtml(): string
    {
        return (string) ((string) setting('inject.footer_enable', '0') === '1'
            ? setting('inject.footer_code', '') : '');
    }

    /** 广告位：detail_top / detail_bottom / list_insert / search */
    public static function ad(string $slot): string
    {
        $map = [
            'detail_top' => ['ad_detail_top_on', 'ad_detail_top'],
            'detail_bottom' => ['ad_detail_bottom_on', 'ad_detail_bottom'],
            'search' => ['ad_search_on', 'ad_search'],
            'list_insert' => ['ad_list_insert', 'ad_list_insert'],
        ];
        if (!isset($map[$slot])) return '';
        [$onKey, $codeKey] = $map[$slot];
        if ($slot === 'list_insert') {
            $pos = (int) setting('inject.ad_list_position', '0');
            return $pos > 0 ? (string) setting('inject.' . $codeKey, '') : '';
        }
        return (string) setting('inject.' . $onKey, '0') === '1'
            ? (string) setting('inject.' . $codeKey, '') : '';
    }

    /** 列表第 N 条后插入广告 */
    public static function listAd(int $index): string
    {
        $pos = (int) setting('inject.ad_list_position', '0');
        return $pos > 0 && $index === $pos ? (string) setting('inject.ad_list_insert', '') : '';
    }
}
