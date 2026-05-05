<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

function jsonResponse(array $payload, int $status = 200): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$pdo = db();
$redirect = '/admin.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'upload_icon') {
        ini_set('display_errors', '0');
        set_error_handler(static function ($severity, $message, $file, $line): bool {
            throw new ErrorException($message, 0, $severity, $file, $line);
        });

        try {
            verifyCsrf();
            requireLogin();

            if (!isset($_FILES['icon']) || !is_array($_FILES['icon'])) {
                jsonResponse(['success' => false, 'error' => '未检测到上传文件。'], 400);
            }

            $file = $_FILES['icon'];
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                $errors = [
                    UPLOAD_ERR_INI_SIZE => '上传文件超过服务器限制。',
                    UPLOAD_ERR_FORM_SIZE => '上传文件超过表单限制。',
                    UPLOAD_ERR_PARTIAL => '文件仅部分上传，请重试。',
                    UPLOAD_ERR_NO_FILE => '请选择要上传的图片。',
                ];
                $message = $errors[$file['error']] ?? '文件上传失败。';
                jsonResponse(['success' => false, 'error' => $message], 400);
            }

            if (($file['size'] ?? 0) > 2 * 1024 * 1024) {
                jsonResponse(['success' => false, 'error' => '图片不能超过 2MB。'], 400);
            }

            $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
            $allowed = ['png', 'jpg', 'jpeg', 'gif', 'svg', 'webp', 'ico'];
            if (!in_array($ext, $allowed, true)) {
                jsonResponse(['success' => false, 'error' => '仅支持 png/jpg/jpeg/gif/svg/webp/ico。'], 400);
            }

            $uploadDir = __DIR__ . '/data/icons';
            if (!ensureWritableDirectory(__DIR__ . '/data')) {
                jsonResponse(['success' => false, 'error' => '站点 data 目录不可写。'], 500);
            }
            if (!ensureWritableDirectory($uploadDir)) {
                jsonResponse(['success' => false, 'error' => '图标目录不可写，请检查 `/data/icons` 权限。'], 500);
            }

            $filename = uniqid('icon_', true) . '.' . $ext;
            $target = $uploadDir . '/' . $filename;
            if (!move_uploaded_file((string) $file['tmp_name'], $target)) {
                jsonResponse(['success' => false, 'error' => '服务器保存文件失败。'], 500);
            }

            @chmod($target, 0666);
            restore_error_handler();
            jsonResponse(['success' => true, 'url' => '/data/icons/' . $filename]);
        } catch (Throwable $exception) {
            restore_error_handler();
            jsonResponse(['success' => false, 'error' => '上传失败：' . $exception->getMessage()], 500);
        }
    }

    verifyCsrf();

    if ($action === 'login') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $stmt = $pdo->prepare('SELECT * FROM users WHERE username = :username LIMIT 1');
        $stmt->execute(['username' => $username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            flash('success', '登录成功。');
            header('Location: /admin.php');
            exit;
        }

        flash('error', '账号或密码不正确。');
        header('Location: /admin.php');
        exit;
    }

    requireLogin();

    if ($action === 'save_settings') {
        $settingKeys = [
            'site_title',
            'site_tagline',
            'hero_title',
            'hero_description',
            'search_placeholder',
            'announcement',
            'footer_text',
        ];
        $stmt = $pdo->prepare('REPLACE INTO settings (setting_key, setting_value) VALUES (:key, :value)');
        foreach ($settingKeys as $key) {
            $stmt->execute([
                'key' => $key,
                'value' => trim((string) ($_POST[$key] ?? '')),
            ]);
        }
        flash('success', '站点设置已保存。');
        $redirect = '/admin.php#settings';
    } elseif ($action === 'save_category') {
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $slug = ensureUniqueCategorySlug($pdo, slugify((string) ($_POST['slug'] ?? $name)), $id);
        $description = trim((string) ($_POST['description'] ?? ''));
        $sortOrder = (int) ($_POST['sort_order'] ?? 0);
        $isVisible = isset($_POST['is_visible']) ? 1 : 0;

        if ($name === '') {
            flash('error', '分类名称不能为空。');
            header('Location: /admin.php#categories');
            exit;
        }

        if ($id > 0) {
            $stmt = $pdo->prepare(
                'UPDATE categories
                 SET name = :name, slug = :slug, description = :description, sort_order = :sort_order, is_visible = :is_visible
                 WHERE id = :id'
            );
            $stmt->execute([
                'id' => $id,
                'name' => $name,
                'slug' => $slug,
                'description' => $description,
                'sort_order' => $sortOrder,
                'is_visible' => $isVisible,
            ]);
            flash('success', '分类已更新。');
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO categories (name, slug, description, sort_order, is_visible)
                 VALUES (:name, :slug, :description, :sort_order, :is_visible)'
            );
            $stmt->execute([
                'name' => $name,
                'slug' => $slug,
                'description' => $description,
                'sort_order' => $sortOrder,
                'is_visible' => $isVisible,
            ]);
            flash('success', '分类已新增。');
        }
        $redirect = '/admin.php#categories';
    } elseif ($action === 'delete_category') {
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('DELETE FROM categories WHERE id = :id');
        $stmt->execute(['id' => $id]);
        flash('success', '分类已删除。');
        $redirect = '/admin.php#categories';
    } elseif ($action === 'save_link') {
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $url = normalizeUrl((string) ($_POST['url'] ?? ''));
        $icon = normalizeUrl((string) ($_POST['icon'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $badge = trim((string) ($_POST['badge'] ?? ''));
        $categoryId = (int) ($_POST['category_id'] ?? 0);
        $sortOrder = (int) ($_POST['sort_order'] ?? 0);
        $isFeatured = isset($_POST['is_featured']) ? 1 : 0;
        $isVisible = isset($_POST['is_visible']) ? 1 : 0;
        $openInNewTab = isset($_POST['open_in_new_tab']) ? 1 : 0;

        if ($name === '' || $url === '' || $categoryId === 0) {
            flash('error', '请填写完整的导航信息。');
            header('Location: /admin.php#links');
            exit;
        }

        if ($id > 0) {
            $stmt = $pdo->prepare(
                'UPDATE links
                 SET category_id = :category_id, name = :name, url = :url, icon = :icon, description = :description,
                     badge = :badge, sort_order = :sort_order, is_featured = :is_featured,
                     is_visible = :is_visible, open_in_new_tab = :open_in_new_tab, updated_at = CURRENT_TIMESTAMP
                 WHERE id = :id'
            );
            $stmt->execute([
                'id' => $id,
                'category_id' => $categoryId,
                'name' => $name,
                'url' => $url,
                'icon' => $icon,
                'description' => $description,
                'badge' => $badge,
                'sort_order' => $sortOrder,
                'is_featured' => $isFeatured,
                'is_visible' => $isVisible,
                'open_in_new_tab' => $openInNewTab,
            ]);
            flash('success', '导航链接已更新。');
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO links (
                    category_id, name, url, icon, description, badge, sort_order, is_featured, is_visible, open_in_new_tab
                 ) VALUES (
                    :category_id, :name, :url, :icon, :description, :badge, :sort_order, :is_featured, :is_visible, :open_in_new_tab
                 )'
            );
            $stmt->execute([
                'category_id' => $categoryId,
                'name' => $name,
                'url' => $url,
                'icon' => $icon,
                'description' => $description,
                'badge' => $badge,
                'sort_order' => $sortOrder,
                'is_featured' => $isFeatured,
                'is_visible' => $isVisible,
                'open_in_new_tab' => $openInNewTab,
            ]);
            flash('success', '导航链接已新增。');
        }
        $redirect = '/admin.php#links';
    } elseif ($action === 'delete_link') {
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('DELETE FROM links WHERE id = :id');
        $stmt->execute(['id' => $id]);
        flash('success', '导航链接已删除。');
        $redirect = '/admin.php#links';
    } elseif ($action === 'change_password') {
        $oldPassword = (string) ($_POST['old_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if ($newPassword === '' || $newPassword !== $confirmPassword) {
            flash('error', '新密码为空或两次输入不一致。');
            header('Location: /admin.php#security');
            exit;
        }

        $stmt = $pdo->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $_SESSION['user_id']]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($oldPassword, $user['password_hash'])) {
            flash('error', '原密码不正确。');
            header('Location: /admin.php#security');
            exit;
        }

        $stmt = $pdo->prepare('UPDATE users SET password_hash = :password_hash WHERE id = :id');
        $stmt->execute([
            'id' => $_SESSION['user_id'],
            'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
        ]);
        flash('success', '管理员密码已修改。');
        $redirect = '/admin.php#security';
    }

    header('Location: ' . $redirect);
    exit;
}

$flash = pullFlash();

if (!isLoggedIn()):
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>登录 - 导航站后台</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="/assets/admin.css?v=4">
</head>
<body class="login-body">
    <div class="login-wrapper">
        <div class="login-card">
            <div class="login-header">
                <i class="fa-solid fa-compass"></i>
                <h2>必应导航系统</h2>
                <p>轻量化管理后台</p>
            </div>
            <form method="post" class="login-form">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="action" value="login">
                
                <?php if ($flash): ?>
                    <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
                <?php endif; ?>
                
                <div class="form-group">
                    <label>用户名</label>
                    <div class="input-icon">
                        <i class="fa-solid fa-user"></i>
                        <input type="text" name="username" required value="admin" placeholder="输入用户名">
                    </div>
                </div>
                <div class="form-group">
                    <label>密码</label>
                    <div class="input-icon">
                        <i class="fa-solid fa-lock"></i>
                        <input type="password" name="password" required value="admin123" placeholder="输入密码">
                    </div>
                </div>
                <button type="submit" class="btn btn-primary btn-block">登录</button>
                <div class="login-footer">
                    <a href="/"><i class="fa-solid fa-arrow-left"></i> 返回前台首页</a>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
<?php
exit;
endif;

$settings = siteSettings();
$categories = allCategories();
$links = allLinks();
$editCategoryId = (int) ($_GET['edit_category'] ?? 0);
$editLinkId = (int) ($_GET['edit_link'] ?? 0);
$initialSection = $editLinkId > 0 ? '#links' : ($editCategoryId > 0 ? '#categories' : '#overview');
$categoryEdit = null;
$linkEdit = null;

foreach ($categories as $category) {
    if ((int) $category['id'] === $editCategoryId) {
        $categoryEdit = $category;
        break;
    }
}

foreach ($links as $link) {
    if ((int) $link['id'] === $editLinkId) {
        $linkEdit = $link;
        break;
    }
}

$totalClicks = 0;
$featuredCount = 0;
foreach ($links as $link) {
    $totalClicks += (int) $link['clicks'];
    if ((int) $link['is_featured'] === 1) {
        $featuredCount++;
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>管理后台 - <?= e($settings['site_title'] ?? '必应导航') ?></title>
    <!-- Favicon -->
    <link rel="icon" href="/assets/logo.svg?v=7" type="image/svg+xml">
    <!-- FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="/assets/admin.css?v=4">
</head>
<body class="admin-body" data-initial-section="<?= e($initialSection) ?>">
    <!-- Sidebar -->
    <aside class="admin-sidebar">
        <div class="sidebar-header">
            <i class="fa-solid fa-compass"></i>
            <span>导航控制台</span>
        </div>
        <ul class="admin-menu">
            <li><a href="#overview" class="active"><i class="fa-solid fa-chart-pie fa-fw"></i> 仪表盘概览</a></li>
            <li><a href="#settings"><i class="fa-solid fa-sliders fa-fw"></i> 站点设置</a></li>
            <li><a href="#categories"><i class="fa-solid fa-folder-tree fa-fw"></i> 分类管理</a></li>
            <li><a href="#links"><i class="fa-solid fa-link fa-fw"></i> 链接管理</a></li>
            <li><a href="#security"><i class="fa-solid fa-shield-halved fa-fw"></i> 安全设置</a></li>
            <li class="logout-link"><a href="/logout.php"><i class="fa-solid fa-right-from-bracket fa-fw"></i> 退出登录</a></li>
        </ul>
    </aside>

    <!-- Main Content -->
    <div class="admin-main">
        <header class="admin-topbar">
            <div class="topbar-left">
                <button class="mobile-menu-toggle"><i class="fa-solid fa-bars"></i></button>
                <h2>仪表盘</h2>
            </div>
            <div class="topbar-right">
                <a href="/" target="_blank" class="btn btn-outline"><i class="fa-solid fa-eye"></i> 预览前台</a>
                <div class="user-profile">
                    <div class="avatar"><?= e(strtoupper(substr((string)$_SESSION['username'], 0, 1))) ?></div>
                    <span><?= e((string) $_SESSION['username']) ?></span>
                </div>
            </div>
        </header>

        <div class="admin-content">
            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
            <?php endif; ?>

            <!-- Overview -->
            <section id="overview" class="admin-section active">
                <h3 class="section-title">系统概览</h3>
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-icon bg-blue"><i class="fa-solid fa-folder"></i></div>
                        <div class="stat-info">
                            <span class="stat-label">分类总数</span>
                            <span class="stat-value"><?= count($categories) ?></span>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon bg-green"><i class="fa-solid fa-link"></i></div>
                        <div class="stat-info">
                            <span class="stat-label">链接总数</span>
                            <span class="stat-value"><?= count($links) ?></span>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon bg-purple"><i class="fa-solid fa-star"></i></div>
                        <div class="stat-info">
                            <span class="stat-label">推荐展示</span>
                            <span class="stat-value"><?= $featuredCount ?></span>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon bg-orange"><i class="fa-solid fa-hand-pointer"></i></div>
                        <div class="stat-info">
                            <span class="stat-label">累计点击</span>
                            <span class="stat-value"><?= $totalClicks ?></span>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Settings -->
            <section id="settings" class="admin-section">
                <h3 class="section-title">站点设置</h3>
                <div class="card">
                    <div class="card-body">
                        <form method="post" class="standard-form">
                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                            <input type="hidden" name="action" value="save_settings">
                            
                            <div class="form-row">
                                <div class="form-group half">
                                    <label>站点名称</label>
                                    <input type="text" name="site_title" value="<?= e($settings['site_title'] ?? '') ?>" class="form-control">
                                </div>
                                <div class="form-group half">
                                    <label>副标题</label>
                                    <input type="text" name="site_tagline" value="<?= e($settings['site_tagline'] ?? '') ?>" class="form-control">
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label>首页主标题</label>
                                <input type="text" name="hero_title" value="<?= e($settings['hero_title'] ?? '') ?>" class="form-control">
                            </div>
                            
                            <div class="form-group">
                                <label>首页说明</label>
                                <textarea name="hero_description" rows="3" class="form-control"><?= e($settings['hero_description'] ?? '') ?></textarea>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group half">
                                    <label>搜索框占位文案</label>
                                    <input type="text" name="search_placeholder" value="<?= e($settings['search_placeholder'] ?? '') ?>" class="form-control">
                                </div>
                                <div class="form-group half">
                                    <label>页脚文案</label>
                                    <input type="text" name="footer_text" value="<?= e($settings['footer_text'] ?? '') ?>" class="form-control">
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label>站点公告</label>
                                <textarea name="announcement" rows="3" class="form-control"><?= e($settings['announcement'] ?? '') ?></textarea>
                            </div>
                            
                            <div class="form-actions">
                                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> 保存设置</button>
                            </div>
                        </form>
                    </div>
                </div>
            </section>

            <!-- Categories -->
            <section id="categories" class="admin-section">
                <h3 class="section-title">分类管理</h3>
                <div class="row-flex">
                    <div class="col-form">
                        <div class="card">
                            <div class="card-header">
                                <h4><?= $categoryEdit ? '编辑分类' : '新增分类' ?></h4>
                                <?php if($categoryEdit): ?>
                                    <a href="/admin.php#categories" class="btn btn-sm btn-outline">取消编辑</a>
                                <?php endif; ?>
                            </div>
                            <div class="card-body">
                                <form method="post" class="standard-form">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                    <input type="hidden" name="action" value="save_category">
                                    <input type="hidden" name="id" value="<?= e((string) ($categoryEdit['id'] ?? 0)) ?>">
                                    
                                    <div class="form-group">
                                        <label>分类名称 <span class="required">*</span></label>
                                        <input type="text" name="name" value="<?= e($categoryEdit['name'] ?? '') ?>" required class="form-control">
                                    </div>
                                    
                                    <div class="form-group">
                                        <label>分类别名</label>
                                        <input type="text" name="slug" value="<?= e($categoryEdit['slug'] ?? '') ?>" placeholder="留空自动生成" class="form-control">
                                        <small class="form-text">用于URL和图标匹配 (如: ai-tools)</small>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label>排序值</label>
                                        <input type="number" name="sort_order" value="<?= e((string) ($categoryEdit['sort_order'] ?? 0)) ?>" class="form-control">
                                        <small class="form-text">数字越小越靠前</small>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label>分类简介</label>
                                        <textarea name="description" rows="3" class="form-control"><?= e($categoryEdit['description'] ?? '') ?></textarea>
                                    </div>
                                    
                                    <div class="form-check">
                                        <input type="checkbox" name="is_visible" id="cat_visible" <?= isset($categoryEdit['is_visible']) ? ((int) $categoryEdit['is_visible'] === 1 ? 'checked' : '') : 'checked' ?>>
                                        <label for="cat_visible">在前台显示此分类</label>
                                    </div>
                                    
                                    <div class="form-actions">
                                        <button type="submit" class="btn btn-primary"><?= $categoryEdit ? '保存修改' : '确认新增' ?></button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    <div class="col-table">
                        <div class="card">
                            <div class="card-body table-responsive">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>排序</th>
                                            <th>名称</th>
                                            <th>别名</th>
                                            <th>状态</th>
                                            <th class="text-right">操作</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($categories as $cat): ?>
                                        <tr>
                                            <td><?= e((string)$cat['sort_order']) ?></td>
                                            <td><strong><?= e($cat['name']) ?></strong></td>
                                            <td><code><?= e($cat['slug']) ?></code></td>
                                            <td>
                                                <?php if((int)$cat['is_visible'] === 1): ?>
                                                    <span class="badge badge-success">显示</span>
                                                <?php else: ?>
                                                    <span class="badge badge-gray">隐藏</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-right actions">
                                                <a href="?edit_category=<?= $cat['id'] ?>#categories" class="btn-icon text-blue" title="编辑"><i class="fa-solid fa-pen"></i></a>
                                                <form method="post" class="inline-form" onsubmit="return confirm('确定要删除分类 [<?= e($cat['name']) ?>] 吗？其下的链接也会被删除！');">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                                    <input type="hidden" name="action" value="delete_category">
                                                    <input type="hidden" name="id" value="<?= $cat['id'] ?>">
                                                    <button type="submit" class="btn-icon text-red" title="删除"><i class="fa-solid fa-trash"></i></button>
                                                </form>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                        <?php if(empty($categories)): ?>
                                        <tr><td colspan="5" class="text-center text-gray py-4">暂无分类</td></tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Links -->
            <section id="links" class="admin-section">
                <h3 class="section-title">链接管理</h3>
                <div class="card mb-4">
                    <div class="card-header">
                        <h4><?= $linkEdit ? '编辑链接' : '新增链接' ?></h4>
                        <?php if($linkEdit): ?>
                            <a href="/admin.php#links" class="btn btn-sm btn-outline">取消编辑</a>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <form method="post" class="standard-form">
                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                            <input type="hidden" name="action" value="save_link">
                            <input type="hidden" name="id" value="<?= e((string) ($linkEdit['id'] ?? 0)) ?>">
                            
                            <div class="form-row">
                                <div class="form-group third">
                                    <label>所属分类 <span class="required">*</span></label>
                                    <select name="category_id" required class="form-control">
                                        <option value="">-- 请选择 --</option>
                                        <?php foreach ($categories as $cat): ?>
                                            <option value="<?= $cat['id'] ?>" <?= ((int) ($linkEdit['category_id'] ?? 0) === (int) $cat['id']) ? 'selected' : '' ?>>
                                                <?= e($cat['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group third">
                                    <label>链接名称 <span class="required">*</span></label>
                                    <input type="text" name="name" value="<?= e($linkEdit['name'] ?? '') ?>" required class="form-control">
                                </div>
                                <div class="form-group third">
                                    <label>排序值</label>
                                    <input type="number" name="sort_order" value="<?= e((string) ($linkEdit['sort_order'] ?? 0)) ?>" class="form-control">
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group half">
                                    <label>目标网址 (URL) <span class="required">*</span></label>
                                    <input type="url" name="url" value="<?= e($linkEdit['url'] ?? '') ?>" required class="form-control" placeholder="https://...">
                                </div>
                                <div class="form-group half">
                                    <label>图标地址 (Icon)</label>
                                    <div class="upload-field">
                                        <input type="text" name="icon" id="icon_input" value="<?= e($linkEdit['icon'] ?? '') ?>" class="form-control" placeholder="输入图标 URL，或点击右侧上传">
                                        <button type="button" class="btn btn-outline" id="icon_upload_trigger">上传图标</button>
                                    </div>
                                    <input type="file" id="icon_upload" accept=".png,.jpg,.jpeg,.gif,.svg,.webp,.ico,image/*" hidden>
                                    <div class="upload-progress" id="icon_upload_progress" hidden>
                                        <div class="upload-progress__bar" id="icon_upload_bar"></div>
                                    </div>
                                    <div class="upload-meta">
                                        <span class="form-text" id="icon_upload_status">支持 2MB 以内图片，上传后将保存到本地。</span>
                                        <div class="icon-preview" id="icon_preview_wrap" <?= empty($linkEdit['icon']) ? 'hidden' : '' ?>>
                                            <img id="icon_preview" src="<?= e($linkEdit['icon'] ?? '') ?>" alt="图标预览">
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group half">
                                    <label>一句话简介</label>
                                    <input type="text" name="description" value="<?= e($linkEdit['description'] ?? '') ?>" class="form-control">
                                </div>
                                <div class="form-group half">
                                    <label>角标文字 (Badge)</label>
                                    <input type="text" name="badge" value="<?= e($linkEdit['badge'] ?? '') ?>" class="form-control" placeholder="如: HOT, NEW">
                                </div>
                            </div>
                            
                            <div class="form-options">
                                <div class="form-check">
                                    <input type="checkbox" name="is_featured" id="link_featured" <?= isset($linkEdit['is_featured']) && (int) $linkEdit['is_featured'] === 1 ? 'checked' : '' ?>>
                                    <label for="link_featured">加入首页精选推荐</label>
                                </div>
                                <div class="form-check">
                                    <input type="checkbox" name="open_in_new_tab" id="link_newtab" <?= isset($linkEdit['open_in_new_tab']) ? ((int) $linkEdit['open_in_new_tab'] === 1 ? 'checked' : '') : 'checked' ?>>
                                    <label for="link_newtab">在新标签页打开</label>
                                </div>
                                <div class="form-check">
                                    <input type="checkbox" name="is_visible" id="link_visible" <?= isset($linkEdit['is_visible']) ? ((int) $linkEdit['is_visible'] === 1 ? 'checked' : '') : 'checked' ?>>
                                    <label for="link_visible">在前台显示此链接</label>
                                </div>
                            </div>
                            
                            <div class="form-actions mt-3">
                                <button type="submit" class="btn btn-primary"><?= $linkEdit ? '保存修改' : '确认新增' ?></button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <h4>所有链接</h4>
                    </div>
                    <div class="card-body table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th width="40">Icon</th>
                                    <th>名称</th>
                                    <th>分类</th>
                                    <th>网址</th>
                                    <th>排序</th>
                                    <th>点击</th>
                                    <th>状态</th>
                                    <th class="text-right">操作</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($links as $link): ?>
                                <tr>
                                    <td>
                                        <?php if($link['icon']): ?>
                                            <img src="<?= e($link['icon']) ?>" class="table-icon" alt="" onerror="this.style.display='none'">
                                        <?php else: ?>
                                            <div class="table-icon-text"><?= e(firstChar($link['name'])) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><strong><?= e($link['name']) ?></strong></td>
                                    <td><span class="badge badge-outline"><?= e($link['category_name']) ?></span></td>
                                    <td><a href="<?= e($link['url']) ?>" target="_blank" class="text-blue text-sm url-truncate" title="<?= e($link['url']) ?>"><?= e($link['url']) ?></a></td>
                                    <td><?= e((string)$link['sort_order']) ?></td>
                                    <td><span class="badge badge-gray"><?= e((string)$link['clicks']) ?></span></td>
                                    <td>
                                        <?php if((int)$link['is_featured'] === 1): ?><span class="badge badge-orange" title="推荐"><i class="fa-solid fa-star"></i></span><?php endif; ?>
                                        <?php if((int)$link['is_visible'] === 0): ?><span class="badge badge-gray">隐藏</span><?php endif; ?>
                                    </td>
                                    <td class="text-right actions">
                                        <a href="?edit_link=<?= $link['id'] ?>#links" class="btn-icon text-blue" title="编辑"><i class="fa-solid fa-pen"></i></a>
                                        <form method="post" class="inline-form" onsubmit="return confirm('确定要删除链接 [<?= e($link['name']) ?>] 吗？');">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                            <input type="hidden" name="action" value="delete_link">
                                            <input type="hidden" name="id" value="<?= $link['id'] ?>">
                                            <button type="submit" class="btn-icon text-red" title="删除"><i class="fa-solid fa-trash"></i></button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if(empty($links)): ?>
                                <tr><td colspan="8" class="text-center text-gray py-4">暂无链接</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <!-- Security -->
            <section id="security" class="admin-section">
                <h3 class="section-title">安全设置</h3>
                <div class="card" style="max-width: 600px;">
                    <div class="card-header">
                        <h4>修改管理员密码</h4>
                    </div>
                    <div class="card-body">
                        <form method="post" class="standard-form">
                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                            <input type="hidden" name="action" value="change_password">
                            
                            <div class="form-group">
                                <label>当前密码</label>
                                <input type="password" name="old_password" required class="form-control">
                            </div>
                            <div class="form-group">
                                <label>新密码</label>
                                <input type="password" name="new_password" required class="form-control" minlength="6">
                            </div>
                            <div class="form-group">
                                <label>确认新密码</label>
                                <input type="password" name="confirm_password" required class="form-control" minlength="6">
                            </div>
                            
                            <div class="form-actions mt-3">
                                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-key"></i> 更新密码</button>
                            </div>
                        </form>
                    </div>
                </div>
            </section>

        </div>
    </div>

    <script>
        // Simple tabs logic for SPA feel
        document.addEventListener('DOMContentLoaded', () => {
            const navLinks = document.querySelectorAll('.admin-menu a[href^="#"]');
            const sections = document.querySelectorAll('.admin-section');
            const topbarTitle = document.querySelector('.topbar-left h2');
            const initialSection = document.body.dataset.initialSection || '#overview';

            function activateTab(hash) {
                if (!hash) hash = '#overview';
                
                sections.forEach(sec => sec.classList.remove('active'));
                navLinks.forEach(link => link.classList.remove('active'));
                
                const targetSec = document.querySelector(hash);
                const targetLink = document.querySelector(`.admin-menu a[href="${hash}"]`);
                
                if (targetSec) targetSec.classList.add('active');
                if (targetLink) {
                    targetLink.classList.add('active');
                    topbarTitle.textContent = targetLink.textContent.trim();
                }
            }

            // Icon upload handling
            const iconUploadTrigger = document.getElementById('icon_upload_trigger');
            const iconUpload = document.getElementById('icon_upload');
            const iconInput = document.getElementById('icon_input');
            const iconProgress = document.getElementById('icon_upload_progress');
            const iconProgressBar = document.getElementById('icon_upload_bar');
            const iconStatus = document.getElementById('icon_upload_status');
            const iconPreviewWrap = document.getElementById('icon_preview_wrap');
            const iconPreview = document.getElementById('icon_preview');

            function setUploadStatus(message, isError = false) {
                if (!iconStatus) return;
                iconStatus.textContent = message;
                iconStatus.style.color = isError ? '#dc3545' : '';
            }

            function updatePreview(url) {
                if (!iconPreview || !iconPreviewWrap) return;
                iconPreview.src = url;
                iconPreviewWrap.hidden = !url;
            }

            if (iconUploadTrigger && iconUpload) {
                iconUploadTrigger.addEventListener('click', () => iconUpload.click());
            }

            if (iconInput) {
                iconInput.addEventListener('input', () => {
                    const value = iconInput.value.trim();
                    if (value.startsWith('http') || value.startsWith('/')) {
                        updatePreview(value);
                    }
                });
            }

            if (iconUpload) {
                iconUpload.addEventListener('change', (e) => {
                    if (!e.target.files.length) return;
                    const file = e.target.files[0];
                    const formData = new FormData();
                    formData.append('icon', file);
                    formData.append('action', 'upload_icon');
                    formData.append('csrf_token', document.querySelector('input[name="csrf_token"]').value);

                    if (iconProgress && iconProgressBar) {
                        iconProgress.hidden = false;
                        iconProgressBar.style.width = '0%';
                    }
                    setUploadStatus('正在上传图标...');

                    const xhr = new XMLHttpRequest();
                    xhr.open('POST', '/upload_icon.php', true);
                    xhr.withCredentials = true;
                    xhr.responseType = 'text';

                    xhr.upload.addEventListener('progress', (event) => {
                        if (!event.lengthComputable || !iconProgressBar) return;
                        const percent = Math.round((event.loaded / event.total) * 100);
                        iconProgressBar.style.width = percent + '%';
                        setUploadStatus('上传中 ' + percent + '%');
                    });

                    xhr.onload = () => {
                        let payload = null;
                        try {
                            payload = JSON.parse(xhr.responseText);
                        } catch (error) {
                            setUploadStatus('上传接口返回异常，请检查 PHP 错误输出。', true);
                            alert('上传出错: ' + xhr.responseText.slice(0, 200));
                            return;
                        }

                        if (xhr.status >= 200 && xhr.status < 300 && payload.success) {
                            if (iconInput) {
                                iconInput.value = payload.url;
                            }
                            updatePreview(payload.url);
                            if (iconProgressBar) {
                                iconProgressBar.style.width = '100%';
                            }
                            setUploadStatus('上传成功，已保存到本地。');
                        } else {
                            setUploadStatus(payload.error || '上传失败。', true);
                            alert(payload.error || '上传失败');
                        }
                    };

                    xhr.onerror = () => {
                        setUploadStatus('上传失败，请检查网络或服务器配置。', true);
                    };

                    xhr.onloadend = () => {
                        if (iconUpload) {
                            iconUpload.value = '';
                        }
                    };

                    xhr.send(formData);
                });
            }

            const currentHash = window.location.hash || initialSection;
            activateTab(currentHash);

            // Click handling
            navLinks.forEach(link => {
                link.addEventListener('click', (e) => {
                    e.preventDefault();
                    const hash = link.getAttribute('href');
                    activateTab(hash);
                    history.replaceState(null, '', hash);
                    // On mobile, close sidebar after clicking
                    if (window.innerWidth <= 768) {
                        document.querySelector('.admin-sidebar').classList.remove('show');
                    }
                });
            });

            // Mobile menu toggle
            const mobileToggle = document.querySelector('.mobile-menu-toggle');
            if (mobileToggle) {
                mobileToggle.addEventListener('click', () => {
                    document.querySelector('.admin-sidebar').classList.toggle('show');
                });
            }

            // Auto-hide alerts after 3 seconds
            setTimeout(() => {
                document.querySelectorAll('.alert').forEach(alert => {
                    alert.style.opacity = '0';
                    setTimeout(() => alert.remove(), 300);
                });
            }, 3000);
        });
    </script>
</body>
</html>
