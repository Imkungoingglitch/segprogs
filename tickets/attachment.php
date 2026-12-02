<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = current_user();
if ($user === null) {
    $_SESSION['flash'][] = ['type' => 'warning', 'message' => 'Silakan masuk untuk melanjutkan.'];
    header('Location: /auth/login.php');
    exit;
}

$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
$file = null;
if ($id !== null) {
    $stmt = db()->prepare('SELECT ticket_id, original_name, stored_name, mime_type, size_bytes FROM attachments WHERE id = ?');
    $stmt->execute([$id]);
    $file = $stmt->fetch() ?: null;
}

if ($file === null || find_accessible_ticket((int) $file['ticket_id']) === null) {
    abort(404, 'Lampiran tidak ditemukan', 'Lampiran ini tidak ada atau Anda tidak memiliki akses.');
}

$path = ATTACHMENT_DIR . '/' . $file['stored_name'];
if (preg_match('/^[a-f0-9]{32}$/', $file['stored_name']) !== 1 || !is_file($path)) {
    abort(404, 'Lampiran tidak ditemukan', 'Berkas lampiran tidak tersedia.');
}

$mime     = isset(ATTACHMENT_TYPES[$file['mime_type']]) ? $file['mime_type'] : 'application/octet-stream';
$name     = clean_filename($file['original_name']);
$fallback = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name) ?: 'lampiran';

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: attachment; filename="' . $fallback . '"; filename*=UTF-8\'\'' . rawurlencode($name));
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: sandbox; default-src 'none'");
header('Cache-Control: private, no-store');

readfile($path);
