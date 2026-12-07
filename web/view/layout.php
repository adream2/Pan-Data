<?php
/**
 * 全站 layout。TDK / canonical / OG / JSON-LD / 注入槽位统一在此输出。
 * @var string $title
 * @var string $content
 * @var string $description
 * @var string $keywords
 * @var string $canonical
 * @var array  $jsonLd
 * @var string $q
 */
use app\service\InjectService;

$siteName = (string) setting('site.site_name', '盘搜');
$favicon = trim((string) setting('site.favicon', '')) ?: '/favicon.svg';
$description = $description ?? (string) setting('site.site_desc', '网盘资源聚合搜索');
$keywords = $keywords ?? (string) setting('seo.keywords', '');
$canonical = $canonical ?? '';
$jsonLd = $jsonLd ?? [];
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/svg+xml" href="<?= e($favicon) ?>">
    <link rel="apple-touch-icon" href="<?= e($favicon) ?>">
    <meta name="theme-color" content="#1d4ed8">
    <title><?= e($title) ?></title>
    <meta name="description" content="<?= e($description) ?>">
    <?php if ($keywords !== ''): ?><meta name="keywords" content="<?= e($keywords) ?>"><?php endif; ?>
    <?php if ($canonical !== ''): ?><link rel="canonical" href="<?= e($canonical) ?>"><?php endif; ?>
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="<?= e($siteName) ?>">
    <meta property="og:title" content="<?= e($title) ?>">
    <meta property="og:description" content="<?= e($description) ?>">
    <?php if ($canonical !== ''): ?><meta property="og:url" content="<?= e($canonical) ?>"><?php endif; ?>
    <link rel="alternate" type="application/rss+xml" title="<?= e($siteName) ?>最新资源" href="/rss.xml">
    <link rel="search" type="application/opensearchdescription+xml" title="<?= e($siteName) ?>" href="/opensearch.xml">
    <link rel="stylesheet" href="/assets/app.css">
    <?php foreach ($jsonLd as $ld): ?>
    <script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
    <?php endforeach; ?>
    <?= InjectService::headHtml() ?>
</head>
<body class="min-h-screen bg-slate-50 text-slate-800">
    <?php include __DIR__ . '/partial/header.php'; ?>
    <main class="mx-auto max-w-6xl px-4 py-6">
        <?php if (($breadcrumb ?? []) !== []): ?>
        <nav class="mb-4 flex flex-wrap items-center gap-1 text-sm text-slate-500" aria-label="面包屑">
            <?php foreach ($breadcrumb as $i => $b): ?>
                <?php if ($i > 0): ?><span class="text-slate-300">/</span><?php endif; ?>
                <?php if (!empty($b['url'])): ?>
                    <a class="hover:text-blue-600" href="<?= e($b['url']) ?>"><?= e($b['label']) ?></a>
                <?php else: ?>
                    <span class="text-slate-700"><?= e($b['label']) ?></span>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>
        <?php endif; ?>
        <?= $content ?>
    </main>
    <?php include __DIR__ . '/partial/footer.php'; ?>
    <?= InjectService::footerHtml() ?>
</body>
</html>
