<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';

const SESSION_IDLE_TIMEOUT     = 1800;
const SESSION_ABSOLUTE_TIMEOUT = 12 * 3600;

if (session_status() !== PHP_SESSION_ACTIVE) {
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

    session_name('HELPDESKSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
}

if (isset($_SESSION['last_activity']) && time() - (int) $_SESSION['last_activity'] > SESSION_IDLE_TIMEOUT) {
    $wasLoggedIn = !empty($_SESSION['user_id']);
    $_SESSION = [];
    session_regenerate_id(true);
    if ($wasLoggedIn) {
        $_SESSION['flash'][] = ['type' => 'warning', 'message' => 'Sesi Anda berakhir karena tidak ada aktivitas. Silakan masuk kembali.'];
    }
}
$_SESSION['last_activity'] = time();

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): void
{
    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || $token === '' || !hash_equals(csrf_token(), $token)) {
        security_log('csrf_rejected', ['uri' => $_SERVER['REQUEST_URI'] ?? '']);
        abort(
            400,
            'Permintaan tidak dapat diverifikasi',
            'Sesi Anda mungkin telah berakhir atau berkas yang diunggah terlalu besar. Kembali, muat ulang halaman, lalu coba lagi.'
        );
    }
}

foreach ([$_GET, $_POST] as $input) {
    foreach ($input as $key => $value) {
        if (is_array($value) && $key !== 'remove_attachments') {
            abort(400);
        }
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_verify();
}

function current_user(bool $refresh = false): ?array
{
    static $cached = false;

    if ($cached !== false && !$refresh) {
        return $cached;
    }

    $cached = null;
    $userId = $_SESSION['user_id'] ?? null;

    if (is_int($userId) && $userId > 0) {
        $stmt = db()->prepare(
            'SELECT id, name, email, role, department, job_title, phone, photo, is_active, notify_status, notify_reply,
                    last_seen_at, password_changed_at, created_at, updated_at, password_hash
             FROM users WHERE id = ?'
        );
        $stmt->execute([$userId]);
        $user = $stmt->fetch();

        $fingerprint = (string) ($_SESSION['password_fingerprint'] ?? '');
        $samePassword = $user && hash_equals(hash('sha256', $user['password_hash']), $fingerprint);
        $expired      = !$samePassword || time() - (int) ($_SESSION['auth_time'] ?? 0) > SESSION_ABSOLUTE_TIMEOUT;

        if ($user && (int) $user['is_active'] === 1 && $expired) {
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['flash'][] = ['type' => 'warning', 'message' => 'Sesi Anda telah berakhir. Silakan masuk kembali.'];
        } elseif ($user && (int) $user['is_active'] === 1) {
            unset($user['password_hash']);
            $user['id'] = (int) $user['id'];
            $cached = $user;

            if (time() - (int) ($_SESSION['last_seen_write'] ?? 0) > 60) {
                db()->prepare('UPDATE users SET last_seen_at = NOW(), updated_at = updated_at WHERE id = ?')
                    ->execute([$user['id']]);
                $_SESSION['last_seen_write'] = time();
            }
        } else {
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['flash'][] = ['type' => 'error', 'message' => 'Akun Anda tidak aktif lagi. Hubungi administrator.'];
        }
    }

    return $cached;
}

