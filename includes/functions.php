<?php

declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

const APP_NAME      = 'BantuIT';
const SUPPORT_EMAIL = 'it.support@nusantara.co.id';
const SUPPORT_PHONE = 'Ekstensi 150';
const SERVICE_HOURS = 'Senin–Jumat, 08.00–17.00 WIB';

const USER_ROLES = [
    'admin'      => 'Administrator',
    'technician' => 'Teknisi',
    'user'       => 'Karyawan',
];

const DEPARTMENTS = [
    'Operasional',
    'Teknologi Informasi',
    'Sumber Daya Manusia',
    'Keuangan',
    'Penjualan',
    'Pemasaran',
    'Umum',
];

const MONTHS_LONG  = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const MONTHS_SHORT = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const DAYS_SHORT   = [1 => 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

set_exception_handler(static function (Throwable $e): void {
    error_log('[helpdesk] Uncaught ' . get_class($e) . ': ' . $e->getMessage()
        . ' in ' . $e->getFile() . ':' . $e->getLine());

    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, 'Error: ' . $e->getMessage() . PHP_EOL);
        exit(1);
    }
    if (!headers_sent()) {
        http_response_code(500);
    }
    render_error_page(500, 'Terjadi kesalahan', 'Terjadi kesalahan tak terduga. Silakan coba lagi nanti.');
});

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function paragraphs(string $text): string
{
    $blocks = preg_split("/\R{2,}/u", trim($text)) ?: [];
    $html = '';
    foreach ($blocks as $block) {
        $html .= '<p>' . nl2br(e($block), false) . '</p>';
    }

    return $html;
}

function icon(string $name, string $class = 'icon'): string
{
    if (preg_match('/^[a-z0-9-]+-(\d+)$/', $name, $m) !== 1) {
        return '';
    }

    return '<img class="' . e($class) . '" src="/assets/icons/' . e($name) . '.svg" width="' . $m[1]
        . '" height="' . $m[1] . '" alt="" aria-hidden="true">';
}

function badge(string $label, string $tone = 'gray'): string
{
    return '<span class="badge badge-' . e($tone) . '"><span class="badge-dot"></span>' . e($label) . '</span>';
}

function render_error_page(int $code, string $title, string $message): void
{
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> | <?= e(APP_NAME) ?></title>
    <link rel="icon" href="data:,">
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body class="error-page">
    <main class="panel error-card">
        <p class="error-code"><?= e($code) ?></p>
        <h1 class="panel-title"><?= e($title) ?></h1>
        <p class="muted"><?= e($message) ?></p>
        <a class="btn btn-primary" href="/">Kembali ke dasbor</a>
    </main>
</body>
</html>
    <?php
}

function abort(int $code, string $title = '', string $message = ''): never
{
    $defaults = [
        400 => ['Permintaan tidak valid', 'Permintaan tidak dapat diproses.'],
        403 => ['Akses ditolak', 'Anda tidak memiliki izin untuk membuka halaman ini.'],
        404 => ['Halaman tidak ditemukan', 'Halaman yang Anda cari tidak tersedia.'],
        405 => ['Metode tidak diizinkan', 'Aksi ini tidak diizinkan.'],
    ];

    http_response_code($code);
    render_error_page(
        $code,
        $title !== '' ? $title : ($defaults[$code][0] ?? 'Kesalahan'),
        $message !== '' ? $message : ($defaults[$code][1] ?? 'Terjadi kesalahan.')
    );
    exit;
}

function password_policy_error(string $password, string $name = '', string $email = ''): ?string
{
    if (mb_strlen($password, 'UTF-8') < 12) {
        return 'Kata sandi minimal 12 karakter.';
    }
    if (strlen($password) > 72) {
        return 'Kata sandi maksimal 72 karakter.';
    }
    if (
        !preg_match('/\p{Lu}/u', $password) || !preg_match('/\p{Ll}/u', $password)
        || !preg_match('/\d/', $password) || !preg_match('/[^\p{L}\d]/u', $password)
    ) {
        return 'Gabungkan huruf besar, huruf kecil, angka, dan simbol.';
    }

    $lower = mb_strtolower($password, 'UTF-8');
    $words = preg_split('/[\s._@-]+/u', mb_strtolower($name . ' ' . strstr($email . '@', '@', true), 'UTF-8')) ?: [];
    foreach ($words as $word) {
        if (mb_strlen($word, 'UTF-8') >= 3 && str_contains($lower, $word)) {
            return 'Kata sandi tidak boleh memuat nama atau email Anda.';
        }
    }

    return null;
}

function rate_limit_count(string $action, string $identifier, int $windowSeconds): int
{
    $stmt = db()->prepare(
        'SELECT COUNT(*) FROM rate_limits
         WHERE action = ? AND identifier = ? AND created_at > NOW() - INTERVAL ? SECOND'
    );
    $stmt->execute([$action, mb_substr($identifier, 0, 255), $windowSeconds]);

    return (int) $stmt->fetchColumn();
}

function rate_limit_retry_after(string $action, string $identifier, int $windowSeconds, int $max): int
{
    $count = rate_limit_count($action, $identifier, $windowSeconds);
    if ($count < $max) {
        return 0;
    }

    $stmt = db()->prepare(
        'SELECT TIMESTAMPDIFF(SECOND, NOW(), created_at + INTERVAL ? SECOND) FROM rate_limits
         WHERE action = ? AND identifier = ? AND created_at > NOW() - INTERVAL ? SECOND
         ORDER BY created_at ASC, id ASC LIMIT 1 OFFSET ' . ($count - $max)
    );
    $stmt->execute([$windowSeconds, $action, mb_substr($identifier, 0, 255), $windowSeconds]);

    return max(1, (int) $stmt->fetchColumn());
}

function rate_limit_hit(string $action, string $identifier): void
{
    db()->exec('DELETE FROM rate_limits WHERE created_at < NOW() - INTERVAL 1 DAY');

    $stmt = db()->prepare('INSERT INTO rate_limits (action, identifier) VALUES (?, ?)');
    $stmt->execute([$action, mb_substr($identifier, 0, 255)]);
}

function rate_limit_attempt(string $action, string $identifier, int $windowSeconds, int $max): ?int
{
    if (rate_limit_count($action, $identifier, $windowSeconds) >= $max) {
        return null;
    }

    rate_limit_hit($action, $identifier);
    $id = (int) db()->lastInsertId();

    return rate_limit_count($action, $identifier, $windowSeconds) > $max ? null : $id;
}

function security_log(string $event, array $context = []): void
{
    $entry = ['event' => $event, 'ip' => $_SERVER['REMOTE_ADDR'] ?? 'cli', 'user_id' => $_SESSION['user_id'] ?? null] + $context;
    error_log('[security] ' . json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
}

function rate_limit_clear(string $action, string $identifier): void
{
    $stmt = db()->prepare('DELETE FROM rate_limits WHERE action = ? AND identifier = ?');
    $stmt->execute([$action, mb_substr($identifier, 0, 255)]);
}

function to_timestamp(?string $value): ?int
{
    if ($value === null || $value === '') {
        return null;
    }
    $time = strtotime($value);

    return $time === false ? null : $time;
}

function format_date_long(?string $value): string
{
    $t = to_timestamp($value);

    return $t === null ? '-' : date('j', $t) . ' ' . MONTHS_LONG[(int) date('n', $t)] . ' ' . date('Y', $t);
}

function format_date_short(?string $value): string
{
    $t = to_timestamp($value);

    return $t === null ? '-' : date('j', $t) . ' ' . MONTHS_SHORT[(int) date('n', $t)] . ' ' . date('Y', $t);
}

function format_datetime(?string $value): string
{
    $t = to_timestamp($value);

    return $t === null ? '-' : format_date_short($value) . ', ' . date('H.i', $t);
}

function format_datetime_long(?string $value): string
{
    $t = to_timestamp($value);

    return $t === null ? '-' : format_date_long($value) . ', ' . date('H.i', $t) . ' WIB';
}

function format_day_time(?string $value): string
{
    $t = to_timestamp($value);

    return $t === null ? '-' : date('d', $t) . ' ' . MONTHS_SHORT[(int) date('n', $t)] . ', ' . date('H.i', $t);
}

function format_clock(?string $value): string
{
    $t = to_timestamp($value);
    if ($t === null) {
        return '-';
    }

    return date('Y-m-d', $t) === date('Y-m-d') ? date('H.i', $t) : format_day_time($value);
}

function format_relative(?string $value): string
{
    $t = to_timestamp($value);
    if ($t === null) {
        return '-';
    }
    $diff = time() - $t;
    if ($diff < 60) {
        return 'Baru saja';
    }
    if ($diff < 3600) {
        return intdiv($diff, 60) . ' menit lalu';
    }
    if (date('Y-m-d', $t) === date('Y-m-d')) {
        return intdiv($diff, 3600) . ' jam lalu';
    }
    if (date('Y-m-d', $t) === date('Y-m-d', strtotime('-1 day'))) {
        return 'Kemarin, ' . date('H.i', $t);
    }

    return format_day_time($value);
}

function format_duration(?float $seconds): string
{
    if ($seconds === null) {
        return '-';
    }
    if ($seconds < 3600) {
        return max(1, (int) round($seconds / 60)) . ' menit';
    }
    if ($seconds < 172800) {
        return number_format($seconds / 3600, 1, ',', '.') . ' jam';
    }

    return number_format($seconds / 86400, 1, ',', '.') . ' hari';
}

function format_bytes(int $bytes): string
{
    if ($bytes < 1024 * 1024) {
        return max(1, (int) round($bytes / 1024)) . ' KB';
    }

    return number_format($bytes / 1048576, 1, ',', '.') . ' MB';
}

function user_initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $initials = '';
    foreach (array_slice($parts, 0, 2) as $part) {
        $initials .= mb_strtoupper(mb_substr($part, 0, 1, 'UTF-8'), 'UTF-8');
    }

    return $initials !== '' ? $initials : '?';
}

function avatar_html(?string $photo, string $name, int $size = 36): string
{
    $class = 'avatar avatar-' . $size;

    if ((preg_match('/^[a-f0-9]{32}\.(jpg|png)$/', (string) $photo) === 1)) {
        return '<img class="' . $class . '" src="/uploads/profiles/' . e($photo) . '" alt="" width="' . $size
            . '" height="' . $size . '">';
    }

    return '<span class="' . $class . '" aria-hidden="true">' . e(user_initials($name)) . '</span>';
}

function send_notification(int $userId, string $preference, string $subject): void
{
    if (!in_array($preference, ['notify_status', 'notify_reply'], true)) {
        return;
    }
    $stmt = db()->prepare("SELECT email, {$preference} AS enabled FROM users WHERE id = ? AND is_active = 1");
    $stmt->execute([$userId]);
    $row = $stmt->fetch();

    if ($row && (int) $row['enabled'] === 1) {
        error_log('[helpdesk] Email to ' . $row['email'] . ': ' . str_replace(["\r", "\n"], ' ', $subject));
    }
}

function create_password_token(int $userId, int $ttlMinutes, string $logLabel): void
{
    $token = bin2hex(random_bytes(32));

    $pdo = db();
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([$userId]);
    $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, NOW() + INTERVAL ? MINUTE)')
        ->execute([$userId, hash('sha256', $token), $ttlMinutes]);
    $pdo->commit();

    error_log('[helpdesk] ' . $logLabel . ' for user #' . $userId . ': ' . rtrim(getenv('APP_URL') ?: 'http://localhost:8080', '/') . '/auth/reset-password.php?token=' . $token);
}

function message_box(string $tone, string $title, string $body = ''): string
{
    $icons = ['blue' => 'info-blue-18', 'amber' => 'info-amber-18', 'green' => 'circle-check-green-18', 'red' => 'info-amber-18'];

    return '<div class="message message-' . e($tone) . '" role="status">' . icon($icons[$tone] ?? 'info-blue-18')
        . '<div class="message-body"><p class="message-title">' . e($title) . '</p>'
        . ($body !== '' ? '<p class="message-text">' . e($body) . '</p>' : '') . '</div></div>';
}

function password_input(string $id, string $name, string $autocomplete, string $placeholder = '••••••••••••', array $attrs = []): string
{
    $extra = '';
    foreach ($attrs as $attr => $value) {
        $extra .= ' ' . e($attr) . ($value === true ? '' : '="' . e($value) . '"');
    }

    return '<div class="input-wrap">'
        . '<input class="input" type="password" id="' . e($id) . '" name="' . e($name) . '" autocomplete="' . e($autocomplete)
        . '" placeholder="' . e($placeholder) . '" maxlength="72"' . $extra . '>'
        . '<button type="button" class="input-addon" data-toggle-password="' . e($id) . '" aria-label="Tampilkan kata sandi" aria-pressed="false">'
        . icon('eye-off-gray-18') . '</button></div>';
}

require_once __DIR__ . '/tickets.php';
