<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/auth-layout.php';

if (current_user() !== null) {
    header('Location: /');
    exit;
}

header('Cache-Control: no-store');

function find_reset_request(string $token): ?array
{
    if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
        return null;
    }

    $stmt = db()->prepare(
        'SELECT pr.user_id, u.name, u.email
         FROM password_resets pr
         JOIN users u ON u.id = pr.user_id
         WHERE pr.token_hash = ? AND pr.expires_at > NOW() AND u.is_active = 1'
    );
    $stmt->execute([hash('sha256', $token)]);
    $row = $stmt->fetch();

    return $row ?: null;
}

$tokenInput = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['token'] ?? '') : ($_GET['token'] ?? '');
$token      = trim($tokenInput);
$reset      = find_reset_request($token);
$errors     = [];

if ($reset !== null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $password        = $_POST['password'] ?? '';
    $passwordConfirm = $_POST['password_confirm'] ?? '';

    if (($passwordError = password_policy_error($password, $reset['name'], $reset['email'])) !== null) {
        $errors['password'] = $passwordError;
    } elseif (!hash_equals($password, $passwordConfirm)) {
        $errors['password_confirm'] = 'Konfirmasi kata sandi tidak sama.';
    }

    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();

        $consume = $pdo->prepare(
            'DELETE pr FROM password_resets pr
             JOIN users u ON u.id = pr.user_id
             WHERE pr.token_hash = ? AND pr.expires_at > NOW() AND u.is_active = 1'
        );
        $consume->execute([hash('sha256', $token)]);

        if ($consume->rowCount() !== 1) {
            $pdo->rollBack();
            $reset = null;
        } else {
            $pdo->prepare('UPDATE users SET password_hash = ?, password_changed_at = NOW() WHERE id = ?')
                ->execute([password_hash($password, PASSWORD_DEFAULT), $reset['user_id']]);
            $pdo->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([$reset['user_id']]);
            $pdo->commit();

            rate_limit_clear('login_email', $reset['email']);
            security_log('password_reset', ['target_id' => (int) $reset['user_id']]);

            $_SESSION['flash'][] = ['type' => 'success', 'message' => 'Kata sandi berhasil diatur. Silakan masuk.'];
            header('Location: /auth/login.php');
            exit;
        }
    }
}

auth_layout_start('Atur ulang kata sandi');
?>
<span class="auth-symbol"><?= icon('key-round-blue-26') ?></span>

<?php if ($reset === null): ?>
    <div class="auth-intro">
        <h1 class="auth-title">Tautan kedaluwarsa</h1>
        <p class="auth-subtitle">Tautan pemulihan ini tidak valid atau sudah kedaluwarsa. Minta tautan baru untuk melanjutkan.</p>
    </div>
    <a class="btn btn-primary auth-submit" href="/auth/forgot-password.php">Minta tautan baru</a>
<?php else: ?>
    <div class="auth-intro">
        <h1 class="auth-title">Atur kata sandi baru</h1>
        <p class="auth-subtitle">Buat kata sandi baru untuk <?= e($reset['email']) ?>.</p>
    </div>

    <form method="POST" action="/auth/reset-password.php" class="form" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>">

        <div class="field">
            <label class="label" for="password">Kata sandi baru</label>
            <?= password_input('password', 'password', 'new-password', '••••••••••••', ['required' => true, 'minlength' => '12', 'data-strength' => 'strength']) ?>
            <?php if (isset($errors['password'])): ?><p class="field-error"><?= e($errors['password']) ?></p><?php endif; ?>
        </div>

        <div class="strength" id="strength" data-score="0" aria-live="polite">
            <div class="strength-bar" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
            <p class="strength-label">Kekuatan kata sandi</p>
            <p class="hint">Minimal 12 karakter, gabungkan huruf besar, huruf kecil, angka, dan simbol. Hindari nama atau tanggal lahir.</p>
        </div>

        <div class="field">
            <label class="label" for="password_confirm">Konfirmasi kata sandi</label>
            <?= password_input('password_confirm', 'password_confirm', 'new-password', '••••••••••••', ['required' => true]) ?>
            <?php if (isset($errors['password_confirm'])): ?><p class="field-error"><?= e($errors['password_confirm']) ?></p><?php endif; ?>
        </div>

        <button type="submit" class="btn btn-primary auth-submit">Simpan kata sandi</button>
    </form>
<?php endif; ?>

<p class="auth-back"><a href="/auth/login.php"><?= icon('arrow-left-blue-16') ?>Kembali ke halaman masuk</a></p>
<?php auth_layout_end(); ?>
