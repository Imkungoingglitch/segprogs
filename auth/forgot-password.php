<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/auth-layout.php';

if (current_user() !== null) {
    header('Location: /');
    exit;
}

header('Cache-Control: no-store');

const RESET_TOKEN_TTL_MINUTES = 30;
const RESEND_COOLDOWN         = 60;
const FORGOT_WINDOW_SECONDS   = 900;
const FORGOT_MAX_PER_IP       = 5;
const FORGOT_MAX_PER_EMAIL    = 3;

$error    = null;
$email    = '';
$sentAt   = (int) ($_SESSION['forgot_sent_at'] ?? 0);
$cooldown = max(0, RESEND_COOLDOWN - (time() - $sentAt));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = mb_strtolower(trim($_POST['email'] ?? ''));
    $ip    = $_SERVER['REMOTE_ADDR'];

    if (!(filter_var($email, FILTER_VALIDATE_EMAIL) !== false && strlen($email) <= 255)) {
        $error = 'Masukkan alamat email yang valid.';
    } elseif ($cooldown > 0) {
    } elseif (
        rate_limit_attempt('forgot_ip', $ip, FORGOT_WINDOW_SECONDS, FORGOT_MAX_PER_IP) === null
        || rate_limit_attempt('forgot_email', $email, FORGOT_WINDOW_SECONDS, FORGOT_MAX_PER_EMAIL) === null
    ) {
        $error = 'Terlalu banyak permintaan pemulihan. Coba lagi dalam 15 menit.';
        security_log('password_reset_blocked', ['email' => $email]);
    } else {
        $stmt = db()->prepare('SELECT id FROM users WHERE email = ? AND is_active = 1');
        $stmt->execute([$email]);
        $userId = $stmt->fetchColumn();

        if ($userId !== false) {
            create_password_token((int) $userId, RESET_TOKEN_TTL_MINUTES, 'Password reset link');
        }
        security_log('password_reset_requested', ['email' => $email, 'account_exists' => $userId !== false]);

        $_SESSION['forgot_sent_at'] = time();
        $cooldown = RESEND_COOLDOWN;
    }
}

$sent = $cooldown > 0;

auth_layout_start('Lupa kata sandi');
?>
<span class="auth-symbol"><?= icon('key-round-blue-26') ?></span>

<div class="auth-intro">
    <h1 class="auth-title">Lupa kata sandi?</h1>
    <p class="auth-subtitle">Masukkan email perusahaan Anda. Kami akan mengirimkan petunjuk untuk mengatur ulang kata sandi.</p>
</div>

<?php if ($error !== null): ?>
    <div class="alert alert-error" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<form method="POST" action="/auth/forgot-password.php" class="form" novalidate>
    <?= csrf_field() ?>

    <div class="field">
        <label class="label" for="email">Email perusahaan</label>
        <input class="input" type="email" id="email" name="email" autocomplete="email" maxlength="255"
               placeholder="nama@perusahaan.co.id" value="<?= e($email) ?>" required>
    </div>

    <button type="submit" class="btn btn-primary auth-submit"<?= $sent ? ' disabled data-unlock-after="' . e($cooldown) . '" data-unlock-label="Kirim ulang tautan"' : '' ?>>
        <?= $sent ? 'Tautan terkirim' : 'Kirim tautan pemulihan' ?>
    </button>

    <?php if ($sent): ?>
        <?= message_box('green', 'Permintaan pemulihan diterima',
            'Jika email tersebut terdaftar, petunjuk pemulihan akan dikirim. Periksa kotak masuk dan folder spam Anda.') ?>

        <div class="auth-help">
            <p>Belum menerima email?</p>
            <p>Tunggu beberapa menit sebelum mencoba lagi. Anda dapat mengirim ulang permintaan dalam
                <span data-countdown="<?= e($cooldown) ?>"><?= e(sprintf('%02d:%02d', intdiv($cooldown, 60), $cooldown % 60)) ?></span>.</p>
        </div>
    <?php endif; ?>

    <p class="auth-back"><a href="/auth/login.php"><?= icon('arrow-left-blue-16') ?>Kembali ke halaman masuk</a></p>
</form>
<?php auth_layout_end(); ?>
