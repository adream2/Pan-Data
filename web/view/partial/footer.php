<?php
$siteName = (string) setting('site.site_name', '盘搜');
$nav = [
    ['/', '首页'], ['/movie', '电影'], ['/duanju', '短剧'], ['/course', '课程'],
    ['/ebook', '电子书'], ['/software', '软件'], ['/music', '音乐'], ['/updates', '追更'], ['/channels', '频道'],
];
?>
<footer class="mt-10 border-t border-slate-200 bg-white py-8">
    <div class="mx-auto max-w-6xl px-4 text-center text-sm text-slate-500">
        <nav class="mb-4 flex flex-wrap justify-center gap-x-5 gap-y-2 text-slate-600" aria-label="频道导航">
            <?php foreach ($nav as [$url, $label]): ?>
                <a class="hover:text-blue-600" href="<?= e($url) ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="mb-3 flex flex-wrap justify-center gap-4 border-t border-slate-100 pt-4">
            <a class="hover:text-blue-600" href="/about">关于</a>
            <a class="hover:text-blue-600" href="/faq">FAQ</a>
            <a class="hover:text-blue-600" href="/disclaimer">免责声明</a>
            <a class="hover:text-blue-600" href="/rss.xml">RSS</a>
        </div>
        <p>© <?= date('Y') ?> <?= e($siteName) ?> · 生活如此美丽，折腾从不停止</p>
        <?php $icp = trim((string) setting('site.icp', '')); if ($icp !== ''): ?>
        <p class="mt-1"><?= e($icp) ?></p>
        <?php endif; ?>
    </div>
</footer>
