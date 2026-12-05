<?php
/**
 * BantuIT - Delete Ticket
 *
 * Security:
 * - POST method only
 * - Authentication
 * - Owner/admin authorization
 * - CSRF protection
 * - Prepared statement
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

start_secure_session();
require_login();

$userId = (int) $_SESSION['user_id'];
$role = $_SESSION['role'] ?? 'user';

// 1. Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed.');
}

// 2. Validate CSRF token
$csrfToken = $_POST['csrf_token'] ?? '';

if (
    empty($_SESSION['ticket_delete_csrf']) ||
    !is_string($csrfToken) ||
    !hash_equals($_SESSION['ticket_delete_csrf'], $csrfToken)
) {
    http_response_code(403);
    exit('Permintaan tidak valid.');
}

// 3. Validate ticket ID
$ticketId = filter_input(
    INPUT_POST,
    'id',
    FILTER_VALIDATE_INT
);

if (!$ticketId || $ticketId < 1) {
    http_response_code(400);
    exit('ID tiket tidak valid.');
}

try {

    // 4. Check authorization and delete ticket
    if ($role === 'admin') {

        $stmt = $pdo->prepare(
            "DELETE FROM tickets WHERE id = ?"
        );

        $stmt->execute([$ticketId]);

    } else {

        $stmt = $pdo->prepare(
            "DELETE FROM tickets
             WHERE id = ? AND user_id = ?"
        );

        $stmt->execute([
            $ticketId,
            $userId
        ]);
    }

    // 5. Check deletion result
    if ($stmt->rowCount() !== 1) {
        http_response_code(404);
        exit('Tiket tidak ditemukan atau akses ditolak.');
    }

    // 6. Redirect to ticket list
    header('Location: index.php');
    exit;

} catch (PDOException $e) {

    error_log($e->getMessage());

    http_response_code(500);
    exit('Gagal menghapus tiket. Silakan coba lagi.');
}