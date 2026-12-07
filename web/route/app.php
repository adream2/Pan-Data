<?php
use think\facade\Route;

/** 前台 / SEO/GEO / 后台路由。分派统一用「全限定类名@方法」 */
$ic = '\\app\\controller\\';
$ac = '\\app\\controller\\admin\\';

/* ---------------- 前台（URL 结构沿用已验证的形态） ---------------- */
Route::get('/', $ic . 'Index@home');
Route::get('install', $ic . 'Install@index');   // 安装向导（POST 同入口；ajax=import 分批导数）
Route::post('install', $ic . 'Install@index');
Route::get('search', $ic . 'Index@search');
Route::get('s/:id', $ic . 'Index@detail')->pattern(['id' => '[A-Za-z0-9_-]+']);
Route::get('detail', $ic . 'Index@detail301'); // 旧链接 301 兜底
Route::get('channels', $ic . 'Index@channels');
Route::get('c/:name', $ic . 'Index@channel')->pattern(['name' => '[A-Za-z0-9_]+']);
Route::get('updates', $ic . 'Index@updates');
Route::get('submit', $ic . 'Index@submit');
Route::post('submit', $ic . 'Index@submitPost');
Route::post('report', $ic . 'Index@report');
Route::get('api/search', $ic . 'Index@apiSearch');
Route::get('opensearch.xml', $ic . 'Index@opensearch');
Route::get('rss.xml', $ic . 'Feed@latest');
Route::get('updates.xml', $ic . 'Feed@updates');

// 分类落地页
Route::get(':slug', $ic . 'Index@landing')
    ->pattern(['slug' => 'movie|duanju|course|ebook|software|music']);

/* ---------------- SEO / GEO 资产 ---------------- */
Route::get('sitemap.xml', $ic . 'Sitemap@index');
Route::get('sitemap-core.xml', $ic . 'Sitemap@core');
Route::get('sitemap-res-:n.xml', $ic . 'Sitemap@res')->pattern(['n' => '\d+']);
Route::get('robots.txt', $ic . 'Robots@index');
Route::get('llms.txt', $ic . 'Geo@llms');

/* ---------------- 后台 ---------------- */
Route::group('admin', function () use ($ac) {
    Route::get('login', $ac . 'Login@index');
    Route::post('login', $ac . 'Login@doLogin');
    Route::get('logout', $ac . 'Login@logout');
    Route::get('/', $ac . 'Dash@index');
    Route::get('submissions', $ac . 'Submissions@index');
    Route::post('submissions', $ac . 'Submissions@act');
    Route::get('resources', $ac . 'Resources@index');
    Route::post('resources', $ac . 'Resources@act');
    Route::get('reports', $ac . 'Reports@index');
    Route::post('reports', $ac . 'Reports@act');
    Route::get('sync', $ac . 'SyncC@index');
    Route::post('sync', $ac . 'SyncC@act');
    Route::get('bulk', $ac . 'Bulk@index');
    Route::post('bulk', $ac . 'Bulk@act');
    Route::get('promo', $ac . 'Promo@index');
    Route::post('promo', $ac . 'Promo@act');
    Route::get('accounts', $ac . 'Accounts@index');
    Route::post('accounts', $ac . 'Accounts@act');
    Route::get('settings', $ac . 'SettingsC@index');
    Route::post('settings', $ac . 'SettingsC@act');
    Route::get('analytics', $ac . 'Analytics@index');
    Route::get('analytics/export', $ac . 'Analytics@export');
});

// 未知路径真 404（软 404 是收录陷阱）
Route::miss(function () {
    return response('404 Not Found', 404);
});
