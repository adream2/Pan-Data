<?php
// 全局中间件定义文件
return [
    // 原生会话：lib 层 flash/csrf/登录态依赖，替代 TP SessionInit
    \app\middleware\NativeSession::class,
    // 安装引导：未安装时一切页面 → /install
    \app\middleware\CheckInstalled::class,
];
