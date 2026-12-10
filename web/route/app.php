<?php
declare(strict_types=1);

use think\facade\Route;

$ic = '\\app\\controller\\';

// 安装与健康
Route::get('/', $ic . 'Home@index');
Route::get('install', $ic . 'Install@index');
Route::post('install/ajax', $ic . 'Install@ajax');
Route::get('health', $ic . 'Index@health');
Route::get('favicon.ico', $ic . 'Index@favicon');
// 定时任务网页入口（1Panel 计划任务只需粘贴链接，无 PHP 命令）
Route::get('cron/run', $ic . 'Cron@run');
Route::post('cron/run', $ic . 'Cron@run');

// 内容页
foreach (['movie', 'duanju', 'course', 'ebook', 'software', 'music'] as $t) {
    Route::get($t, $ic . 'Home@landing');
}
Route::get('channels', $ic . 'Home@channels');
Route::get('channel/:slug', $ic . 'Home@channel');
Route::get('updates', $ic . 'Home@updates');
Route::get('search', $ic . 'Home@search');
Route::get('detail', $ic . 'Home@detail301');
Route::get('s/:id/feedback', $ic . 'Feedback@index');
Route::get('s/:id', $ic . 'Home@detail');
Route::get('about', $ic . 'Home@page')->append(['name' => 'about']);
Route::get('faq', $ic . 'Home@page')->append(['name' => 'faq']);
Route::get('disclaimer', $ic . 'Home@page')->append(['name' => 'disclaimer']);

// 投稿与反馈
Route::get('submit', $ic . 'Submit@index');
Route::post('submit', $ic . 'Submit@doSubmit');
Route::post('report', $ic . 'Feedback@report');

// API
Route::get('api/suggest', $ic . 'Api@suggest');
Route::get('api/search', $ic . 'Api@search');
Route::post('api/feedback', $ic . 'Api@feedback');
Route::post('api/track', $ic . 'Api@track');

// 分发与 SEO
Route::get('rss.xml', $ic . 'Feed@latest');
Route::get('updates.xml', $ic . 'Feed@updates');
Route::get('opensearch.xml', $ic . 'Feed@opensearch');
Route::get('sitemap.xml', $ic . 'Sitemap@index');
Route::get('sitemap-core.xml', $ic . 'Sitemap@core');
Route::get('sitemap-res-:n.xml', $ic . 'Sitemap@res');
Route::get('robots.txt', $ic . 'Robots@index');
Route::get('llms.txt', $ic . 'Geo@llms');

// 后台（统一 AdminAuth 中间件，登录页除外）
// 子路由放前面，避免被非完全匹配的 /admin/login 抢走
Route::post('admin/login/do', $ic . 'admin\Login@doLogin');
Route::get('admin/login/out', $ic . 'admin\Login@logout');
Route::get('admin/login', $ic . 'admin\Login@index');

Route::group('admin', function () use ($ic) {
    Route::get('/', $ic . 'admin\Dashboard@index');

    // 设置页（共用 Setting 控制器）
    foreach (['site', 'seo', 'geo', 'inject', 'search', 'review', 'promo-setting', 'source', 'stats-setting', 'limit'] as $g) {
        Route::get($g, $ic . 'admin\Setting@index')->append(['group' => $g === 'promo-setting' ? 'promo' : ($g === 'stats-setting' ? 'stats' : $g)]);
    }
    Route::post('setting/save', $ic . 'admin\Setting@save');

    // 内容管理
    Route::get('resource', $ic . 'admin\Resource@index');
    Route::post('resource/edit', $ic . 'admin\Resource@edit');
    Route::post('resource/toggleHidden', $ic . 'admin\Resource@toggleHidden');
    Route::post('resource/batchDelete', $ic . 'admin\Resource@batchDelete');
    Route::post('resource/switchSource', $ic . 'admin\Resource@switchSource');
    Route::post('resource/addPromo', $ic . 'admin\Resource@addPromo');

    // 子路由放前面，避免 ThinkPHP 默认非完全匹配时被父路由 /submit 抢走
    Route::get('submit/words', $ic . 'admin\Submit@words');
    Route::get('submit', $ic . 'admin\Submit@index');
    Route::post('submit/approve', $ic . 'admin\Submit@approve');
    Route::post('submit/reject', $ic . 'admin\Submit@reject');
    Route::post('submit/batchDelete', $ic . 'admin\Submit@batchDelete');
    Route::post('submit/wordAdd', $ic . 'admin\Submit@wordAdd');
    Route::post('submit/wordDelete', $ic . 'admin\Submit@wordDelete');

    Route::get('feedback', $ic . 'admin\Feedback@index');
    Route::post('feedback/process', $ic . 'admin\Feedback@process');
    Route::post('feedback/resolve', $ic . 'admin\Feedback@resolve');
    Route::post('feedback/ignore', $ic . 'admin\Feedback@ignore');

    // 统计报表
    Route::get('analytics/export', $ic . 'admin\Analytics@export');
    Route::get('analytics', $ic . 'admin\Analytics@index');

    // 运维
    Route::get('log', $ic . 'admin\Log@index');
    Route::post('log/changePassword', $ic . 'admin\Log@changePassword');
    Route::post('log/resetPassword', $ic . 'admin\Log@resetPassword');
    Route::post('log/addAdmin', $ic . 'admin\Log@addAdmin');
    Route::post('log/deleteAdmin', $ic . 'admin\Log@deleteAdmin');

    Route::get('sync', $ic . 'admin\Sync@index');
    Route::post('sync/run', $ic . 'admin\Sync@run');
    Route::post('sync/ftsRebuild', $ic . 'admin\Sync@ftsRebuild');
    Route::post('sync/trigger', $ic . 'admin\Sync@trigger');

    // 可视化运维中心（子路由放前面，避免被 ops 规则抢先匹配）
    Route::get('ops/download', $ic . 'admin\Ops@download');
    Route::post('ops/diagnose', $ic . 'admin\Ops@diagnose');
    Route::post('ops/run', $ic . 'admin\Ops@run');
    Route::post('ops/switchMode', $ic . 'admin\Ops@switchMode');
    Route::post('ops/restore', $ic . 'admin\Ops@restore');
    Route::post('ops/markPantry', $ic . 'admin\Ops@markPantry');
    Route::post('ops/fillIp', $ic . 'admin\Ops@fillIp');
    Route::post('ops/rotateToken', $ic . 'admin\Ops@rotateToken');
    Route::post('ops/ensureKey', $ic . 'admin\Ops@ensureKey');
    Route::get('ops', $ic . 'admin\Ops@index');

    Route::get('account', $ic . 'admin\Account@index');
    Route::post('account/add', $ic . 'admin\Account@add');
    Route::post('account/authorize', $ic . 'admin\Account@authorize');
    Route::post('account/callback', $ic . 'admin\Account@callback');
    Route::post('account/poll', $ic . 'admin\Account@poll');
    Route::post('account/edit', $ic . 'admin\Account@edit');
    Route::post('account/toggle', $ic . 'admin\Account@toggle');
    Route::post('account/delete', $ic . 'admin\Account@delete');

    Route::get('promo', $ic . 'admin\Promo@index');
    Route::post('promo/select', $ic . 'admin\Promo@select');
    Route::post('promo/run', $ic . 'admin\Promo@run');
    Route::post('promo/runAll', $ic . 'admin\Promo@runAll');
    Route::post('promo/retry', $ic . 'admin\Promo@retry');
    Route::post('promo/cancel', $ic . 'admin\Promo@cancel');
    Route::post('promo/batchDelete', $ic . 'admin\Promo@batchDelete');
    Route::post('promo/clear', $ic . 'admin\Promo@clear');

    Route::get('transfer/export', $ic . 'admin\Transfer@export');
    Route::post('transfer/batchDelete', $ic . 'admin\Transfer@batchDelete');
    Route::post('transfer/clear', $ic . 'admin\Transfer@clear');
    Route::get('transfer', $ic . 'admin\Transfer@index');
})->middleware(\app\middleware\AdminAuth::class);

Route::miss(function () {
    return response('404 Not Found', 404)->contentType('text/plain');
});
