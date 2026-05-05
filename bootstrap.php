<?php
declare(strict_types=1);

session_start();

function dataDir(): string
{
    static $resolved = null;

    if (is_string($resolved)) {
        return $resolved;
    }

    $candidates = [
        __DIR__ . '/data',
        __DIR__ . '/storage',
        sys_get_temp_dir() . '/bing-nav-data',
    ];

    foreach ($candidates as $dir) {
        if (ensureWritableDirectory($dir)) {
            $resolved = $dir;
            return $resolved;
        }
    }

    throw new RuntimeException(
        '无法创建或写入 SQLite 数据目录。请检查站点目录权限，至少确保以下目录可写：' . __DIR__ . '/data'
    );
}

function dbPath(): string
{
    return dataDir() . '/nav.sqlite';
}

function ensureWritableDirectory(string $dir): bool
{
    if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
        return false;
    }

    if (!is_writable($dir)) {
        @chmod($dir, 0777);
    }

    if (!is_writable($dir)) {
        return false;
    }

    $probe = rtrim($dir, '/') . '/.write-test';
    $bytes = @file_put_contents($probe, 'ok');
    if ($bytes === false) {
        return false;
    }

    @unlink($probe);

    return true;
}

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    try {
        $pdo = new PDO('sqlite:' . dbPath());
    } catch (PDOException $exception) {
        throw new RuntimeException(
            'SQLite 数据库无法打开，请检查目录写权限。当前尝试路径：' . dbPath(),
            0,
            $exception
        );
    }

    if (!file_exists(dbPath())) {
        @touch(dbPath());
        @chmod(dbPath(), 0666);
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA journal_mode = WAL;');
    $pdo->exec('PRAGMA foreign_keys = ON;');

    initializeDatabase($pdo);

    return $pdo;
}

function initializeDatabase(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS settings (
            setting_key TEXT PRIMARY KEY,
            setting_value TEXT NOT NULL
        )'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS categories (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            slug TEXT NOT NULL UNIQUE,
            description TEXT NOT NULL DEFAULT "",
            sort_order INTEGER NOT NULL DEFAULT 0,
            is_visible INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS links (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            category_id INTEGER NOT NULL,
            name TEXT NOT NULL,
            url TEXT NOT NULL,
            icon TEXT NOT NULL DEFAULT "",
            description TEXT NOT NULL DEFAULT "",
            badge TEXT NOT NULL DEFAULT "",
            sort_order INTEGER NOT NULL DEFAULT 0,
            is_featured INTEGER NOT NULL DEFAULT 0,
            is_visible INTEGER NOT NULL DEFAULT 1,
            open_in_new_tab INTEGER NOT NULL DEFAULT 1,
            clicks INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
        )'
    );

    $settingCount = (int) $pdo->query('SELECT COUNT(*) FROM settings')->fetchColumn();
    if ($settingCount === 0) {
        $defaults = [
            'site_title' => '必应导航',
            'site_tagline' => '轻量化重构的科技与服务导航站',
            'hero_title' => '复刻原站内容，并为低配服务器重新优化',
            'hero_description' => '完整纳入目标站主要栏目与导航链接，使用 PHP 7.4 + SQLite 驱动，兼顾速度、维护性与稳定性。',
            'search_placeholder' => '筛选网站名称、简介或分类...',
            'announcement' => '已内置目标站 12 个栏目与完整站点数据，后台支持增删查改、推荐位、排序、显示开关与点击统计。',
            'footer_text' => '由轻量化 PHP + SQLite 驱动',
        ];

        $stmt = $pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (:key, :value)');
        foreach ($defaults as $key => $value) {
            $stmt->execute(['key' => $key, 'value' => $value]);
        }
    }

    $userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($userCount === 0) {
        $stmt = $pdo->prepare('INSERT INTO users (username, password_hash) VALUES (:username, :password_hash)');
        $stmt->execute([
            'username' => 'admin',
            'password_hash' => password_hash('admin123', PASSWORD_DEFAULT),
        ]);
    }

    syncCatalogData($pdo);
}

function syncCatalogData(PDO $pdo): void
{
    $catalog = require __DIR__ . '/catalog.php';
    $currentVersion = settingValue($pdo, 'catalog_version', '');

    if ($currentVersion === ($catalog['version'] ?? '')) {
        return;
    }

    $categoryInsert = $pdo->prepare(
        'INSERT INTO categories (name, slug, description, sort_order, is_visible)
         VALUES (:name, :slug, :description, :sort_order, 1)'
    );
    $categoryUpdate = $pdo->prepare(
        'UPDATE categories
         SET name = :name, description = :description, sort_order = :sort_order
         WHERE slug = :slug'
    );

    foreach ($catalog['categories'] as $category) {
        $stmt = $pdo->prepare('SELECT id FROM categories WHERE slug = :slug LIMIT 1');
        $stmt->execute(['slug' => $category['slug']]);
        $exists = $stmt->fetch();
        if ($exists) {
            $categoryUpdate->execute($category);
        } else {
            $categoryInsert->execute($category);
        }
    }

    $categoryMap = [];
    $rows = $pdo->query('SELECT id, slug FROM categories')->fetchAll();
    foreach ($rows as $row) {
        $categoryMap[$row['slug']] = (int) $row['id'];
    }

    $linkInsert = $pdo->prepare(
        'INSERT INTO links (
            category_id, name, url, icon, description, badge, sort_order, is_featured, is_visible, open_in_new_tab
        ) VALUES (
            :category_id, :name, :url, :icon, :description, :badge, :sort_order, :is_featured, 1, :open_in_new_tab
        )'
    );
    $linkUpdate = $pdo->prepare(
        'UPDATE links
         SET category_id = :category_id, name = :name, icon = :icon, description = :description,
             badge = :badge, sort_order = :sort_order, is_featured = :is_featured,
             is_visible = 1, open_in_new_tab = :open_in_new_tab, updated_at = CURRENT_TIMESTAMP
         WHERE url = :url'
    );

    foreach ($catalog['links'] as [$slug, $name, $url, $icon, $description, $badge, $sortOrder, $featured]) {
        if (!isset($categoryMap[$slug])) {
            continue;
        }

        $payload = [
            'category_id' => $categoryMap[$slug],
            'name' => $name,
            'url' => normalizeUrl($url),
            'icon' => normalizeUrl($icon),
            'description' => $description,
            'badge' => $badge,
            'sort_order' => $sortOrder,
            'is_featured' => $featured,
            'open_in_new_tab' => 1,
        ];

        $stmt = $pdo->prepare('SELECT id FROM links WHERE url = :url LIMIT 1');
        $stmt->execute(['url' => $payload['url']]);
        if ($stmt->fetch()) {
            $linkUpdate->execute($payload);
        } else {
            $linkInsert->execute($payload);
        }
    }

    saveSetting($pdo, 'catalog_version', (string) ($catalog['version'] ?? ''));
}

function siteSettings(): array
{
    $stmt = db()->query('SELECT setting_key, setting_value FROM settings');
    $settings = [];
    foreach ($stmt->fetchAll() as $row) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }

    return $settings;
}

function categoriesWithLinks(bool $onlyVisible = true): array
{
    $pdo = db();
    $categorySql = 'SELECT * FROM categories';
    if ($onlyVisible) {
        $categorySql .= ' WHERE is_visible = 1';
    }
    $categorySql .= ' ORDER BY sort_order ASC, id ASC';

    $categories = $pdo->query($categorySql)->fetchAll();
    $linkStmt = $pdo->prepare(
        'SELECT * FROM links
         WHERE category_id = :category_id ' . ($onlyVisible ? 'AND is_visible = 1 ' : '') . '
         ORDER BY is_featured DESC, sort_order ASC, id ASC'
    );

    foreach ($categories as &$category) {
        $linkStmt->execute(['category_id' => $category['id']]);
        $category['links'] = $linkStmt->fetchAll();
    }
    unset($category);

    return $categories;
}

function allCategories(): array
{
    return db()->query('SELECT * FROM categories ORDER BY sort_order ASC, id ASC')->fetchAll();
}

function allLinks(): array
{
    return db()->query(
        'SELECT links.*, categories.name AS category_name
         FROM links
         INNER JOIN categories ON categories.id = links.category_id
         ORDER BY categories.sort_order ASC, links.is_featured DESC, links.sort_order ASC, links.id ASC'
    )->fetchAll();
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
    }

    return $_SESSION['csrf_token'];
}

function verifyCsrf(): void
{
    $submitted = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $submitted)) {
        http_response_code(419);
        exit('CSRF token mismatch.');
    }
}

function isLoggedIn(): bool
{
    return !empty($_SESSION['user_id']);
}

function requireLogin(): void
{
    if (!isLoggedIn()) {
        header('Location: /admin.php');
        exit;
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function pullFlash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);

    return $flash;
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function slugify(string $value): string
{
    $value = trim(strtolower($value));
    $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
    $value = trim($value, '-');

    return $value !== '' ? $value : 'category-' . time();
}

function normalizeUrl(string $url): string
{
    $url = html_entity_decode(trim($url), ENT_QUOTES, 'UTF-8');
    if ($url === '') {
        return '';
    }

    $startsWith = static function (string $haystack, string $needle): bool {
        return $needle === '' || substr($haystack, 0, strlen($needle)) === $needle;
    };

    if (
        $startsWith($url, '/') ||
        $startsWith($url, './') ||
        $startsWith($url, '../') ||
        $startsWith($url, 'data:') ||
        $startsWith($url, 'blob:')
    ) {
        return $url;
    }

    if (!preg_match('#^https?://#i', $url)) {
        $url = 'https://' . $url;
    }

    return $url;
}

function firstChar(string $value): string
{
    $chars = preg_split('//u', trim($value), -1, PREG_SPLIT_NO_EMPTY);

    return $chars[0] ?? strtoupper(substr($value, 0, 1));
}

function ensureUniqueCategorySlug(PDO $pdo, string $slug, int $ignoreId = 0): string
{
    $base = $slug !== '' ? $slug : 'category';
    $candidate = $base;
    $suffix = 2;

    while (true) {
        $stmt = $pdo->prepare('SELECT id FROM categories WHERE slug = :slug LIMIT 1');
        $stmt->execute(['slug' => $candidate]);
        $row = $stmt->fetch();

        if (!$row || (int) $row['id'] === $ignoreId) {
            return $candidate;
        }

        $candidate = $base . '-' . $suffix;
        $suffix++;
    }
}

function settingValue(PDO $pdo, string $key, string $default = ''): string
{
    $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = :key LIMIT 1');
    $stmt->execute(['key' => $key]);
    $value = $stmt->fetchColumn();

    return $value !== false ? (string) $value : $default;
}

function saveSetting(PDO $pdo, string $key, string $value): void
{
    $stmt = $pdo->prepare('REPLACE INTO settings (setting_key, setting_value) VALUES (:key, :value)');
    $stmt->execute([
        'key' => $key,
        'value' => $value,
    ]);
}
