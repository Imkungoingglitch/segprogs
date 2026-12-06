<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/auth-layout.php';

if (current_user() !== null) {
    header('Location: /');
    exit;
}

const LOGIN_EMAIL_WINDOW = 300;
const LOGIN_EMAIL_MAX    = 5;
const LOGIN_IP_WINDOW    = 900;
const LOGIN_IP_MAX       = 30;
const REMEMBER_COOKIE    = 'bantuit_email';
const LOGIN_DUMMY_HASH   = '$2y$10$bdblEL9.6cKQwZalOGYM4uCevFTdwDcCXAsoLPJBz3fw6GTQhv//O';

$error      = null;
$retryAfter = 0;
$remembered = $_COOKIE[REMEMBER_COOKIE] ?? '';
$remembered = is_string($remembered) && (filter_var($remembered, FILTER_VALIDATE_EMAIL) !== false && strlen($remembered) <= 255) ? $remembered : '';
$email      = $remembered;
$remember   = $remembered !== '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = mb_strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $remember = ($_POST['remember'] ?? '') === '1';
    $ip       = $_SERVER['REMOTE_ADDR'];

    if ($email === '' || $password === '') {
        $error = 'Masukkan email dan kata sandi Anda.';
    } else {
        $ipAttempt    = rate_limit_attempt('login_ip', $ip, LOGIN_IP_WINDOW, LOGIN_IP_MAX);
        $emailAttempt = $ipAttempt !== null ? rate_limit_attempt('login_email', $email, LOGIN_EMAIL_WINDOW, LOGIN_EMAIL_MAX) : null;

        if ($emailAttempt === null) {
            $retryAfter = max(
                1,
                rate_limit_retry_after('login_email', $email, LOGIN_EMAIL_WINDOW, LOGIN_EMAIL_MAX),
                rate_limit_retry_after('login_ip', $ip, LOGIN_IP_WINDOW, LOGIN_IP_MAX)
            );
            security_log('login_blocked', ['email' => $email]);
        } else {
            $stmt = db()->prepare('SELECT id, password_hash, is_active FROM users WHERE email = ?');
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            $hash  = $user['password_hash'] ?? LOGIN_DUMMY_HASH;
            $valid = password_verify($password, $hash);

            if ($user && $valid && (int) $user['is_active'] === 1) {
                if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$hash, $user['id']]);
                }

                $cookie = ['path' => '/auth/', 'httponly' => true, 'samesite' => 'Strict',
                           'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'];
                if ($remember) {
                    setcookie(REMEMBER_COOKIE, $email, $cookie + ['expires' => time() + 30 * 86400]);
                } else {
                    setcookie(REMEMBER_COOKIE, '', $cookie + ['expires' => time() - 3600]);
                }

                rate_limit_clear('login_email', $email);
                db()->prepare('DELETE FROM rate_limits WHERE id = ?')->execute([$ipAttempt]);
                session_regenerate_id(true);
                $_SESSION['user_id']       = (int) $user['id'];
                $_SESSION['auth_time']     = time();
                $_SESSION['password_fingerprint'] = hash('sha256', $hash);
                $_SESSION['last_activity'] = time();
                unset($_SESSION['csrf_token'], $_SESSION['last_seen_write']);
                security_log('login_success');
                header('Location: /');
                exit;
            }

            $error = 'Email atau kata sandi salah.';
            security_log('login_failed', ['email' => $email]);

            $retryAfter = rate_limit_retry_after('login_email', $email, LOGIN_EMAIL_WINDOW, LOGIN_EMAIL_MAX);
        }
    }
}

$flashes = $_SESSION['flash'] ?? [];
unset($_SESSION['flash']);

auth_layout_start('Masuk');
?>
<div class="auth-intro">
    <h1 class="auth-title">Selamat datang kembali</h1>
    <p class="auth-subtitle">Masuk untuk mengelola tiket dan mendapatkan bantuan IT.</p>
</div>

<?php foreach ($flashes as $flashMessage): ?>
    <div class="alert alert-<?= e($flashMessage['type']) ?>" role="status"><?= e($flashMessage['message']) ?></div>
<?php endforeach; ?>

<?php if ($error !== null && $retryAfter === 0): ?>
    <div class="alert alert-error" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<form method="POST" action="/auth/login.php" class="form" novalidate>
    <?= csrf_field() ?>

    <div class="field">
        <label class="label" for="email">Email perusahaan</label>
        <input class="input" type="email" id="email" name="email" placeholder="nama@perusahaan.co.id"
               autocomplete="email" maxlength="255" value="<?= e($email) ?>" required>
    </div>

    <div class="field">
        <label class="label" for="password">Kata sandi</label>
        <?= password_input('password', 'password', 'current-password', '••••••••••••', ['required' => true]) ?>
    </div>

    <div class="auth-options">
        <label class="check-row check-row-inline">
            <input class="checkbox" type="checkbox" name="remember" value="1"<?= $remember ? ' checked' : '' ?>>
            Ingat email saya
        </label>
        <a href="/auth/forgot-password.php">Lupa kata sandi?</a>
    </div>

    <?php if ($retryAfter > 0): ?>
        <div class="message message-amber" role="alert">
            <?= icon('info-amber-18') ?>
            <div class="message-body">
                <p class="message-title">Terlalu banyak percobaan masuk</p>
                <p class="message-text">
                    Untuk melindungi akun Anda, coba lagi dalam
                    <span data-countdown="<?= e($retryAfter) ?>"><?= e(sprintf('%02d:%02d', intdiv($retryAfter, 60), $retryAfter % 60)) ?></span>
                    menit atau gunakan pemulihan kata sandi.
                </p>
            </div>
        </div>
        <button type="submit" class="btn auth-submit is-locked" disabled data-unlock-after="<?= e($retryAfter) ?>" data-unlock-label="Masuk">
            <?= icon('clock-3-gray-18') ?>
            <span>Masuk · tunggu <span data-countdown="<?= e($retryAfter) ?>"><?= e(sprintf('%02d:%02d', intdiv($retryAfter, 60), $retryAfter % 60)) ?></span></span>
        </button>
    <?php else: ?>
        <button type="submit" class="btn btn-primary auth-submit">Masuk</button>
    <?php endif; ?>

    <p class="auth-switch">Belum memiliki akun? <a href="/auth/register.php">Daftar sekarang</a></p>
    <p class="auth-note"><?= icon('lock-keyhole-gray-14') ?> Gunakan akun perusahaan untuk mengakses layanan.</p>
</form>
<?php auth_layout_end(); ?>
