<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: /');
    exit;
}

$pdo = db();
$stmt = $pdo->prepare('SELECT id, url, is_visible FROM links WHERE id = :id LIMIT 1');
$stmt->execute(['id' => $id]);
$link = $stmt->fetch();

if (!$link || (int) $link['is_visible'] !== 1) {
    header('Location: /');
    exit;
}

$update = $pdo->prepare('UPDATE links SET clicks = clicks + 1, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
$update->execute(['id' => $id]);

header('Location: ' . $link['url'], true, 302);
exit;
