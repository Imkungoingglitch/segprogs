<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/auth-layout.php';

if (current_user() !== null) {
    header('Location: /');
    exit;
}

const REGISTER_WINDOW_SECONDS = 3600;
const REGISTER_MAX_PER_IP     = 10;

$errors = [];
$name       = '';
$department = '';
$email      = '';
$agree      = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $department = trim($_POST['department'] ?? '');
    $email = mb_strtolower(trim($_POST['email'] ?? ''));
    $agree = ($_POST['agree'] ?? '') === '1';
    $password = $_POST['password'] ?? '';
    $passwordConfirm = $_POST['password_confirm'] ?? '';

    if (rate_limit_attempt('register_ip', $_SERVER['REMOTE_ADDR'], REGISTER_WINDOW_SECONDS, REGISTER_MAX_PER_IP) === null) {
        $errors['form'] = 'Terlalu banyak percobaan pendaftaran dari jaringan Anda. Coba lagi nanti.';
        security_log('register_blocked', ['email' => $email]);
    }
    if (!(mb_strlen($name) >= 2 && mb_strlen($name) <= 100)) {
        $errors['name'] = 'Nama harus 2–100 karakter.';
    }
    if (!in_array($department, DEPARTMENTS, true)) {
        $errors['department'] = 'Pilih departemen.';
    }
    if (!(filter_var($email, FILTER_VALIDATE_EMAIL) !== false && strlen($email) <= 255)) {
        $errors['email'] = 'Masukkan alamat email yang valid.';
    }
    if (($passwordError = password_policy_error($password, $name, $email)) !== null) {
        $errors['password'] = $passwordError;
    } elseif (!hash_equals($password, $passwordConfirm)) {
        $errors['password_confirm'] = 'Konfirmasi kata sandi tidak sama.';
    }
    if (!$agree) {
        $errors['agree'] = 'Anda harus menyetujui ketentuan layanan.';
    }

    if (!$errors) {
        $stmt = db()->prepare('SELECT 1 FROM users WHERE email = ?');
        $stmt->execute([$email]);

        if ($stmt->fetchColumn()) {
            $errors['email'] = 'Email ini sudah terdaftar.';
            security_log('register_existing_email', ['email' => $email]);
        } else {
            try {
                db()->prepare(
                    "INSERT INTO users (name, email, password_hash, role, department, password_changed_at)
                     VALUES (?, ?, ?, 'user', ?, NOW())"
                )->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $department]);
                security_log('register', ['new_user_id' => (int) db()->lastInsertId(), 'email' => $email]);

                $_SESSION['flash'][] = ['type' => 'success', 'message' => 'Akun berhasil dibuat. Silakan masuk.'];
                header('Location: /auth/login.php');
                exit;
            } catch (PDOException $e) {
                if ($e->getCode() !== '23000') {
                    throw $e;
                }
                $errors['email'] = 'Email ini sudah terdaftar.';
            }
        }
    }
}

$fieldError = static fn (string $key): string => isset($errors[$key]) ? '<p class="field-error">' . e($errors[$key]) . '</p>' : '';

auth_layout_start('Daftar');
?>
<div class="auth-intro">
    <h1 class="auth-title">Buat akun Anda</h1>
    <p class="auth-subtitle">Daftar dengan email perusahaan untuk mulai menggunakan <?= e(APP_NAME) ?>.</p>
</div>

<?php if (isset($errors['form'])): ?>
    <div class="alert alert-error" role="alert"><?= e($errors['form']) ?></div>
<?php endif; ?>

<form method="POST" action="/auth/register.php" class="form" novalidate>
    <?= csrf_field() ?>

    <div class="form-grid">
        <div class="field">
            <label class="label" for="name">Nama lengkap</label>
            <input class="input" type="text" id="name" name="name" autocomplete="name" maxlength="100"
                   placeholder="Nama lengkap" value="<?= e($name) ?>" required>
            <?= $fieldError('name') ?>
        </div>
        <div class="field">
            <label class="label" for="department">Departemen</label>
            <select class="input" id="department" name="department" required>
                <option value="">Pilih departemen</option>
                <?php foreach (DEPARTMENTS as $option): ?>
                    <option value="<?= e($option) ?>"<?= $department === $option ? ' selected' : '' ?>><?= e($option) ?></option>
                <?php endforeach; ?>
            </select>
            <?= $fieldError('department') ?>
        </div>
    </div>

    <div class="field">
        <label class="label" for="email">Email perusahaan</label>
        <input class="input" type="email" id="email" name="email" autocomplete="email" maxlength="255"
               placeholder="nama@perusahaan.co.id" value="<?= e($email) ?>" required>
        <?= $fieldError('email') ?>
    </div>

    <div class="field">
        <label class="label" for="password">Kata sandi</label>
        <?= password_input('password', 'password', 'new-password', '••••••••••••', ['required' => true, 'minlength' => '12', 'data-strength' => 'strength']) ?>
        <?= $fieldError('password') ?>
    </div>

    <div class="strength" id="strength" data-score="0" aria-live="polite">
        <div class="strength-bar" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
        <p class="strength-label">Kekuatan kata sandi</p>
        <p class="hint">Minimal 12 karakter, gabungkan huruf besar, huruf kecil, angka, dan simbol. Hindari nama atau tanggal lahir.</p>
    </div>

    <div class="field">
        <label class="label" for="password_confirm">Konfirmasi kata sandi</label>
        <?= password_input('password_confirm', 'password_confirm', 'new-password', '••••••••••••', ['required' => true]) ?>
        <?= $fieldError('password_confirm') ?>
    </div>

    <div class="field">
        <label class="check-row">
            <input class="checkbox checkbox-lg" type="checkbox" name="agree" value="1"<?= $agree ? ' checked' : '' ?> required>
            <span>Saya menyetujui Ketentuan layanan dan Kebijakan privasi <?= e(APP_NAME) ?>.</span>
        </label>
        <?= $fieldError('agree') ?>
    </div>

    <button type="submit" class="btn btn-primary auth-submit">Buat akun</button>

    <p class="auth-switch">Sudah memiliki akun? <a href="/auth/login.php">Masuk</a></p>
</form>
<?php auth_layout_end(); ?>
