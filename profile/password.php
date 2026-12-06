<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = current_user();
if ($user === null) {
    $_SESSION['flash'][] = ['type' => 'warning', 'message' => 'Silakan masuk untuk melanjutkan.'];
    header('Location: /auth/login.php');
    exit;
}

const PASSWORD_CHANGE_WINDOW = 900;
const PASSWORD_CHANGE_MAX    = 5;

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $key = (string) $user['id'];

    $attempt = rate_limit_attempt('password_change', $key, PASSWORD_CHANGE_WINDOW, PASSWORD_CHANGE_MAX);

    if ($attempt === null) {
        $errors['current_password'] = 'Terlalu banyak percobaan. Coba lagi dalam 15 menit.';
        security_log('password_change_blocked');
    } else {
        $stmt = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
        $stmt->execute([$user['id']]);
        $hash = (string) $stmt->fetchColumn();

        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword     = $_POST['new_password'] ?? '';
        $newConfirm      = $_POST['new_password_confirm'] ?? '';

        if (!password_verify($currentPassword, $hash)) {
            $errors['current_password'] = 'Kata sandi saat ini salah.';
            security_log('password_change_failed');
        } else {
            db()->prepare('DELETE FROM rate_limits WHERE id = ?')->execute([$attempt]);
        }
        if (($policyError = password_policy_error($newPassword, $user['name'], $user['email'])) !== null) {
            $errors['new_password'] = $policyError;
        } elseif (!hash_equals($newPassword, $newConfirm)) {
            $errors['new_password_confirm'] = 'Konfirmasi kata sandi tidak sama.';
        } elseif (password_verify($newPassword, $hash)) {
            $errors['new_password'] = 'Kata sandi baru harus berbeda dari kata sandi saat ini.';
        }
    }

    if (!$errors) {
        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
        db()->prepare('UPDATE users SET password_hash = ?, password_changed_at = NOW() WHERE id = ?')
            ->execute([$newHash, $user['id']]);
        db()->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([$user['id']]);
        rate_limit_clear('password_change', (string) $user['id']);
        session_regenerate_id(true);
        $_SESSION['password_fingerprint'] = hash('sha256', $newHash);
        security_log('password_changed');
        $_SESSION['flash'][] = ['type' => 'success', 'message' => 'Kata sandi berhasil diubah.'];
        header('Location: /profile/');
        exit;
    }
}

$fieldError = static fn (string $key): string => isset($errors[$key]) ? '<p class="field-error">' . e($errors[$key]) . '</p>' : '';

$pageTitle = 'Ubah kata sandi';
$activeNav = 'profile';
require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-intro">
        <h1 class="page-title">Ubah kata sandi</h1>
        <p class="page-subtitle">Gunakan kata sandi yang kuat dan tidak dipakai di layanan lain.</p>
    </div>
</section>

<div class="row">
    <form method="POST" action="/profile/password.php" class="panel grow" novalidate>
        <?= csrf_field() ?>
        <div class="panel-head">
            <h2 class="panel-title">Kata sandi</h2>
            <p class="panel-subtitle">Masukkan kata sandi saat ini untuk konfirmasi.</p>
        </div>

        <div class="field">
            <label class="label" for="current_password">Kata sandi saat ini</label>
            <?= password_input('current_password', 'current_password', 'current-password', '', ['required' => true]) ?>
            <?= $fieldError('current_password') ?>
        </div>

        <div class="form-grid">
            <div class="field">
                <label class="label" for="new_password">Kata sandi baru</label>
                <?= password_input('new_password', 'new_password', 'new-password', '', ['required' => true, 'minlength' => '12', 'data-strength' => 'strength']) ?>
                <?= $fieldError('new_password') ?>
            </div>
            <div class="field">
                <label class="label" for="new_password_confirm">Konfirmasi kata sandi baru</label>
                <?= password_input('new_password_confirm', 'new_password_confirm', 'new-password', '', ['required' => true]) ?>
                <?= $fieldError('new_password_confirm') ?>
            </div>
        </div>

        <div class="strength" id="strength" data-score="0" aria-live="polite">
            <div class="strength-bar" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
            <p class="strength-label">Kekuatan kata sandi</p>
            <p class="hint">Minimal 12 karakter, gabungkan huruf besar, huruf kecil, angka, dan simbol. Hindari nama atau tanggal lahir.</p>
        </div>

        <hr class="divider">
        <div class="form-footer">
            <p class="form-note">
                <?= $user['password_changed_at'] ? 'Terakhir diubah ' . e(format_date_long($user['password_changed_at'])) : 'Belum pernah diubah' ?>
            </p>
            <div class="actions">
                <a class="btn btn-secondary" href="/profile/">Batal</a>
                <button type="submit" class="btn btn-primary"><?= icon('check-white-18') ?>Simpan kata sandi</button>
            </div>
        </div>
    </form>

    <aside class="col col-300">
        <?= message_box('blue', 'Tips kata sandi', 'Gunakan frasa panjang yang mudah Anda ingat, misalnya gabungan beberapa kata dengan angka dan simbol. Jangan bagikan kata sandi kepada siapa pun, termasuk tim IT.') ?>
    </aside>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
