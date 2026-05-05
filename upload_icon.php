<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

while (ob_get_level() > 0) {
    ob_end_clean();
}

function uploadJson(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

ini_set('display_errors', '0');
set_error_handler(static function ($severity, $message, $file, $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        uploadJson(['success' => false, 'error' => '仅支持 POST 上传。'], 405);
    }

    if (!isLoggedIn()) {
        uploadJson(['success' => false, 'error' => '登录状态已失效，请刷新后台后重试。'], 401);
    }

    verifyCsrf();

    if (!isset($_FILES['icon']) || !is_array($_FILES['icon'])) {
        uploadJson(['success' => false, 'error' => '未检测到上传文件。'], 400);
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
        uploadJson(['success' => false, 'error' => $message], 400);
    }

    if (($file['size'] ?? 0) > 2 * 1024 * 1024) {
        uploadJson(['success' => false, 'error' => '图片不能超过 2MB。'], 400);
    }

    $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    $allowed = ['png', 'jpg', 'jpeg', 'gif', 'svg', 'webp', 'ico'];
    if (!in_array($ext, $allowed, true)) {
        uploadJson(['success' => false, 'error' => '仅支持 png/jpg/jpeg/gif/svg/webp/ico。'], 400);
    }

    $dataDir = __DIR__ . '/data';
    if (!is_dir($dataDir) && !@mkdir($dataDir, 0777, true) && !is_dir($dataDir)) {
        uploadJson(['success' => false, 'error' => '站点 data 目录不可写。'], 500);
    }

    $uploadDir = $dataDir . '/icons';
    if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0777, true) && !is_dir($uploadDir)) {
        uploadJson(['success' => false, 'error' => '无法创建图标目录。'], 500);
    }
    if (!is_writable($uploadDir)) {
        uploadJson(['success' => false, 'error' => '图标目录不可写，请检查 `/data/icons` 权限。'], 500);
    }

    $filename = uniqid('icon_', true) . '.' . $ext;
    $target = $uploadDir . '/' . $filename;

    if (!move_uploaded_file((string) $file['tmp_name'], $target)) {
        uploadJson(['success' => false, 'error' => '服务器保存文件失败。'], 500);
    }

    restore_error_handler();
    uploadJson(['success' => true, 'url' => '/data/icons/' . $filename]);
} catch (Throwable $exception) {
    restore_error_handler();
    uploadJson(['success' => false, 'error' => '上传失败：' . $exception->getMessage()], 500);
}
