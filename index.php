<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$settings = siteSettings();
$categories = categoriesWithLinks(true);
$featuredLinks = [];

foreach ($categories as $category) {
    foreach ($category['links'] as $link) {
        if ((int) $link['is_featured'] === 1) {
            $featuredLinks[] = $link + [
                'category_name' => $category['name'],
                'category_slug' => $category['slug'],
            ];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($settings['site_title'] ?? '必应导航') ?></title>
    <meta name="description" content="<?= e($settings['hero_description'] ?? '') ?>">
    <!-- Favicon -->
    <link rel="icon" href="/assets/logo.svg?v=7" type="image/svg+xml">
    <!-- FontAwesome for icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="/assets/style.css?v=5">
</head>
<body class="page-body">
    <!-- Sidebar -->
    <aside class="sidebar-menu">
        <div class="sidebar-header">
            <a href="/" class="logo">
                <img src="/assets/logo.svg?v=6" alt="Logo" width="28" height="28" style="flex-shrink: 0;">
                <span><?= e($settings['site_title'] ?? '必应导航') ?></span>
            </a>
            <button class="mobile-toggle" id="mobile-toggle">
                <i class="fa-solid fa-bars"></i>
            </button>
        </div>
        <div class="sidebar-inner">
            <ul class="main-menu" id="main-menu">
                <?php foreach ($categories as $index => $category): ?>
                    <?php 
                    // Map categories to specific icons
                    $icon = 'fa-link';
                    $slug = $category['slug'];
                    if (strpos($slug, 'projects') !== false) $icon = 'fa-heart';
                    elseif (strpos($slug, 'ai-') !== false) $icon = 'fa-robot';
                    elseif (strpos($slug, 'overseas') !== false) $icon = 'fa-earth-americas';
                    elseif (strpos($slug, 'china') !== false) $icon = 'fa-cloud';
                    elseif (strpos($slug, 'drive') !== false) $icon = 'fa-database';
                    elseif (strpos($slug, 'webmaster') !== false) $icon = 'fa-wrench';
                    elseif (strpos($slug, 'domain') !== false) $icon = 'fa-network-wired';
                    elseif (strpos($slug, 'media') !== false) $icon = 'fa-play-circle';
                    elseif (strpos($slug, 'mail') !== false) $icon = 'fa-envelope-open-text';
                    elseif (strpos($slug, 'social') !== false) $icon = 'fa-comments';
                    elseif (strpos($slug, 'downloads') !== false) $icon = 'fa-cloud-arrow-down';
                    elseif (strpos($slug, 'payments') !== false) $icon = 'fa-money-bill';
                    ?>
                    <li>
                        <a href="#category-<?= e($category['slug']) ?>" class="smooth">
                            <i class="fa-solid <?= $icon ?> fa-fw"></i>
                            <span class="title"><?= e($category['name']) ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </aside>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Navbar -->
        <nav class="navbar user-info-navbar" role="navigation">
            <ul class="user-info-menu left-links">
                <li class="hidden-xs">
                    <a href="#" id="sidebar-toggle">
                        <i class="fa-solid fa-bars"></i>
                    </a>
                </li>
            </ul>
            <div class="ios-clock-widget" id="clock-widget">
                <div class="ios-time" id="clock-time">--:--:--</div>
                <div class="ios-date-group">
                    <div class="ios-date">
                        <span id="clock-date">----年--月--日</span>
                        <span id="clock-holiday" class="ios-badge" style="display:none;"></span>
                    </div>
                    <div class="ios-lunar" id="clock-lunar">农历 --</div>
                </div>
            </div>
        </nav>

        <!-- Search Area -->
        <div class="search-area">
            <div class="search-group">
                <ul class="search-type" id="search-type">
                    <li><input type="radio" name="type" id="type-baidu" value="https://www.baidu.com/s?wd=" data-placeholder="百度一下" checked><label for="type-baidu"><span style="color:#2319dc">百度</span></label></li>
                    <li><input type="radio" name="type" id="type-google" value="https://www.google.com/search?q=" data-placeholder="谷歌两下"><label for="type-google"><span style="color:#3B83FA">G</span><span style="color:#F3442C">o</span><span style="color:#FFC300">o</span><span style="color:#4696F8">g</span><span style="color:#2CAB4E">l</span><span style="color:#F54231">e</span></label></li>
                    <li><input type="radio" name="type" id="type-bing" value="https://cn.bing.com/search?q=" data-placeholder="微软Bing搜索"><label for="type-bing"><span style="color:#007daa">Bing</span></label></li>
                    <li><input type="radio" name="type" id="type-zhihu" value="https://www.zhihu.com/search?type=content&q=" data-placeholder="知乎"><label for="type-zhihu"><span style="color:#0084ff">知乎</span></label></li>
                    <li><input type="radio" name="type" id="type-zhannei" value="local" data-placeholder="站内搜索"><label for="type-zhannei"><span style="color:#888888">站内</span></label></li>
                </ul>
            </div>
            <form class="search-box" id="search-form" action="https://www.baidu.com/s" method="GET" target="_blank">
                <input type="text" id="search-input" name="wd" placeholder="百度一下" autocomplete="off">
                <button type="submit" id="search-btn"><i class="fa-solid fa-magnifying-glass"></i></button>
            </form>
        </div>

        <!-- Links Area -->
        <div class="sites-area" id="sites-area">
            <?php foreach ($categories as $category): ?>
                <h4 class="text-gray" id="category-<?= e($category['slug']) ?>">
                    <i class="fa-solid fa-tag icon-fw"></i><?= e($category['name']) ?>
                </h4>
                <div class="row">
                    <?php foreach ($category['links'] as $link): ?>
                        <div class="col-sm-3">
                            <a class="xe-widget xe-conversations box2 label-info" href="/go.php?id=<?= (int) $link['id'] ?>" target="<?= (int) $link['open_in_new_tab'] === 1 ? '_blank' : '_self' ?>" data-name="<?= e(strtolower($link['name'])) ?>" data-desc="<?= e(strtolower($link['description'])) ?>">
                                <div class="xe-comment-entry">
                                    <div class="xe-user-img">
                                        <?php if ($link['icon'] !== ''): ?>
                                            <img class="img-circle lazy" src="<?= e($link['icon']) ?>" alt="<?= e($link['name']) ?>" onerror="this.src='/assets/default-icon.png'">
                                        <?php else: ?>
                                            <div class="img-circle text-avatar"><?= e(firstChar($link['name'])) ?></div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="xe-comment">
                                        <div class="xe-user-name overflowClip_1">
                                            <strong><?= e($link['name']) ?></strong>
                                        </div>
                                        <p class="overflowClip_1"><?= e($link['description']) ?></p>
                                    </div>
                                </div>
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Footer -->
        <footer class="main-footer">
            <div class="footer-inner">
                <?= e($settings['footer_text'] ?? 'Copyright © 必应导航') ?>
            </div>
        </footer>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/chinese-days/dist/index.min.js"></script>
    <script src="/assets/app.js?v=5"></script>
</body>
</html>
