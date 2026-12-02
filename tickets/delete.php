<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = current_user();
if ($user === null) {
    $_SESSION['flash'][] = ['type' => 'warning', 'message' => 'Silakan masuk untuk melanjutkan.'];
    header('Location: /auth/login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    abort(405);
}

$id     = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
$ticket = $id !== null ? find_accessible_ticket($id) : null;

if ($ticket === null) {
    abort(404, 'Tiket tidak ditemukan', 'Tiket ini tidak ada atau Anda tidak memiliki akses.');
}

$isOwner = (int) $ticket['user_id'] === $user['id'];
if ($user['role'] !== 'admin' && !($isOwner && $ticket['status'] === 'open')) {
    abort(403, 'Tiket tidak dapat dihapus', 'Tiket yang sudah diproses hanya dapat dihapus oleh administrator.');
}

$stmt = db()->prepare('SELECT stored_name FROM attachments WHERE ticket_id = ?');
$stmt->execute([$ticket['id']]);
foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $stored) {
    delete_attachment_file($stored);
}
db()->prepare('DELETE FROM tickets WHERE id = ?')->execute([$ticket['id']]);

$_SESSION['flash'][] = ['type' => 'success', 'message' => 'Tiket ' . ticket_number($ticket) . ' telah dihapus.'];
header('Location: /tickets/');
exit;
