<?php
/**
 * BantuIT - Reset Password
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

start_secure_session();

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

$error = '';
$success = false;
$validToken = false;

$token = $_GET['token'] ?? $_POST['token'] ?? '';

if (empty($_SESSION['reset_csrf'])) {
    $_SESSION['reset_csrf'] = bin2hex(random_bytes(32));
}

try {

    if (
        is_string($token) &&
        preg_match('/^[a-f0-9]{64}$/D', $token)
    ) {

        $tokenHash = hash('sha256', $token);

        $stmt = $pdo->prepare("
            SELECT pr.id, pr.user_id
            FROM password_resets pr
            JOIN users u ON pr.user_id = u.id
            WHERE pr.token_hash = ?
            AND pr.used = 0
            AND pr.expires_at > NOW()
            AND u.is_active = 1
            LIMIT 1
        ");

        $stmt->execute([$tokenHash]);

        $reset = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($reset) {
            $validToken = true;
        }
    }

    if (!$validToken) {
        $error = 'Tautan pemulihan tidak valid atau sudah kedaluwarsa.';
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $validToken) {

        $csrf = $_POST['csrf_token'] ?? '';
        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if (
            !is_string($csrf) ||
            !hash_equals($_SESSION['reset_csrf'], $csrf)
        ) {

            $error = 'Permintaan tidak valid. Silakan coba lagi.';

        } elseif (
            !is_string($password) ||
            !is_string($confirmPassword)
        ) {

            $error = 'Input kata sandi tidak valid.';

        } elseif (
            strlen($password) < 12 ||
            strlen($password) > 72
        ) {

            $error = 'Kata sandi harus terdiri dari 12–72 byte.';

        } elseif (
            !preg_match('/[A-Z]/', $password) ||
            !preg_match('/[a-z]/', $password) ||
            !preg_match('/[0-9]/', $password) ||
            !preg_match('/[^a-zA-Z0-9\s]/', $password)
        ) {

            $error = 'Gunakan huruf besar, huruf kecil, angka, dan simbol.';

        } elseif ($password !== $confirmPassword) {

            $error = 'Konfirmasi kata sandi tidak sesuai.';

        } else {

            $passwordHash = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            $pdo->beginTransaction();

            // Kunci dan periksa akun pengguna.
            $stmt = $pdo->prepare("
                SELECT id FROM users
                WHERE id = ? AND is_active = 1
                FOR UPDATE
            ");

            $stmt->execute([$reset['user_id']]);

            if (!$stmt->fetch()) {
                throw new RuntimeException('Account unavailable');
            }

            // Tandai token sebagai telah digunakan.
            $stmt = $pdo->prepare("
                UPDATE password_resets
                SET used = 1
                WHERE id = ?
                AND token_hash = ?
                AND used = 0
                AND expires_at > NOW()
            ");

            $stmt->execute([
                $reset['id'],
                $tokenHash
            ]);

            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('Invalid reset token');
            }

            // Perbarui kata sandi pengguna.
            $stmt = $pdo->prepare("
                UPDATE users
                SET password_hash = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $passwordHash,
                $reset['user_id']
            ]);

            // Nonaktifkan token pemulihan lainnya.
            $stmt = $pdo->prepare("
                UPDATE password_resets
                SET used = 1
                WHERE user_id = ?
                AND used = 0
            ");

            $stmt->execute([$reset['user_id']]);

            $pdo->commit();

            unset($_SESSION['reset_csrf']);

            $success = true;
            $validToken = false;
            $error = '';
        }
    }

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    $error = 'Gagal mengatur ulang kata sandi. Silakan coba lagi.';
}

function escapeReset($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Reset Password | BantuIT</title>

    <link rel="stylesheet" href="../assets/css/auth.css">

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Inter, Arial, sans-serif;
            color: #192b4d;
        }

        .auth-container {
            display: flex;
            min-height: 100vh;
        }

        .auth-left {
            width: 42%;
            background: #122b53;
            color: white;
            padding: 55px;
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 23px;
            font-weight: 700;
        }

        .brand-icon {
            background: rgba(255,255,255,.12);
            padding: 9px;
            border-radius: 12px;
        }

        .service-label {
            background: #edf3ff;
            color: #2563eb;
            font-size: 12px;
            font-weight: 600;
            padding: 7px 10px;
            border-radius: 5px;
            align-self: flex-start;
            margin-top: 55px;
        }

        .auth-heading {
            font-size: 40px;
            line-height: 1.5;
            margin: 25px 0;
        }

        .auth-description {
            color: #b6c7e0;
            line-height: 1.7;
            font-size: 15px;
        }

        .feature-card {
            margin-top: 40px;
            padding: 27px;
            border: 1px solid rgba(255,255,255,.15);
            background: rgba(255,255,255,.05);
            border-radius: 20px;
        }

        .feature-item {
            display: flex;
            align-items: center;
            gap: 16px;
            margin-top: 22px;
        }

        .feature-icon {
            width: 44px;
            height: 44px;
            background: rgba(255,255,255,.1);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #a5c5ff;
            font-size: 23px;
            flex-shrink: 0;
        }

        .feature-item p {
            font-size: 12px;
            color: #b6c7e0;
            margin: 6px 0 0;
        }

        .support-info {
            margin-top: 55px;
            font-size: 12px;
            color: #b6c7e0;
        }

        .auth-right {
            width: 58%;
            padding: 55px 7%;
            display: flex;
            flex-direction: column;
            background: white;
        }

        .portal-header {
            font-size: 12px;
            color: #718096;
        }

        .auth-form {
            width: 100%;
            max-width: 640px;
            margin: auto;
        }

        .reset-icon {
            display: inline-flex;
            padding: 15px;
            background: #eaf0ff;
            color: #2563eb;
            border-radius: 15px;
            margin-bottom: 20px;
        }

        .form-header h2 {
            font-size: 30px;
            font-weight: 500;
            margin: 0 0 15px;
        }

        .form-header p {
            font-size: 14px;
            color: #718096;
            line-height: 1.6;
            margin-bottom: 28px;
        }

        .form-group {
            margin-bottom: 22px;
        }

        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 10px;
        }

        .form-control {
            width: 100%;
            height: 46px;
            border: 1px solid #dce3ee;
            border-radius: 8px;
            padding: 12px;
            font-family: inherit;
            color: #192b4d;
        }

        .form-control:focus {
            outline: 2px solid #a9c4ff;
        }

        .password-wrapper {
            position: relative;
        }

        .password-wrapper input {
            padding-right: 65px;
        }

        .toggle-password {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            border: none;
            background: transparent;
            color: #64748b;
            cursor: pointer;
            font-size: 12px;
        }

        .password-hint {
            color: #718096;
            font-size: 12px;
            line-height: 1.7;
            margin-top: 10px;
        }

        .btn-primary {
            display: block;
            width: 100%;
            background: #2563eb;
            color: white;
            border: none;
            border-radius: 8px;
            padding: 15px;
            font-weight: 600;
            margin-top: 22px;
            cursor: pointer;
            text-align: center;
            text-decoration: none;
        }

        .alert-error {
            background: #feecec;
            color: #b91c1c;
            padding: 16px;
            border-radius: 8px;
            font-size: 13px;
            margin-bottom: 20px;
        }

        .alert-success {
            background: #e7f5ee;
            color: #087f5b;
            padding: 18px;
            border-radius: 8px;
            font-size: 14px;
        }

        .alert-success p {
            line-height: 1.7;
            margin-bottom: 0;
        }

        .back-login {
            text-align: center;
            margin-top: 25px;
        }

        .back-login a {
            color: #2563eb;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
        }

        .portal-footer {
            color: #94a3b8;
            font-size: 11px;
            margin-top: 40px;
        }

        @media (max-width: 800px) {

            .auth-left {
                display: none;
            }

            .auth-right {
                width: 100%;
                min-height: 100vh;
                padding: 30px;
            }
        }

    </style>

</head>

<body>

<div class="auth-container">

    <aside class="auth-left">

        <div class="brand">

            <div class="brand-icon">
                🎧
            </div>

            <span>BantuIT</span>

        </div>

        <div class="service-label">
            ● LAYANAN IT INTERNAL
        </div>

        <h1 class="auth-heading">
            Dukungan yang tepat.<br>
            Kerja lebih lancar.
        </h1>

        <p class="auth-description">
            Satu tempat untuk melaporkan kendala,
            mengikuti progres, dan terhubung
            dengan tim IT Anda.
        </p>

        <div class="feature-card">

            <strong>Setiap kendala, ada solusinya.</strong>

            <div class="feature-item">

                <div class="feature-icon">⊕</div>

                <div>
                    <strong>Laporkan kendala</strong>
                    <p>Ceritakan apa yang Anda butuhkan.</p>
                </div>

            </div>

            <div class="feature-item">

                <div class="feature-icon">☏</div>

                <div>
                    <strong>Pantau bersama</strong>
                    <p>Dapatkan pembaruan dari tim IT.</p>
                </div>

            </div>

            <div class="feature-item">

                <div class="feature-icon">✓</div>

                <div>
                    <strong>Kembali produktif</strong>
                    <p>Solusi tercatat, pekerjaan berlanjut.</p>
                </div>

            </div>

        </div>

        <div class="support-info">
            Tim IT Anda, selalu terhubung.
        </div>

    </aside>

    <main class="auth-right">

        <div class="portal-header">
            PORTAL HELPDESK
        </div>

        <div class="auth-form">

            <div class="reset-icon">

                <svg width="28" height="28"
                     viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.8"
                     stroke-linecap="round"
                     stroke-linejoin="round">

                    <rect x="3" y="11"
                          width="18" height="11" rx="2"/>

                    <path d="M7 11V7a5 5 0 0 1 10 0v4"/>

                </svg>

            </div>

            <div class="form-header">

                <h2>Atur ulang kata sandi</h2>

                <p>
                    Buat kata sandi baru untuk
                    mengamankan akun BantuIT Anda.
                </p>

            </div>

            <?php if ($error): ?>

                <div class="alert-error">
                    <?= escapeReset($error) ?>
                </div>

            <?php endif; ?>

            <?php if ($success): ?>

                <div class="alert-success">

                    <strong>
                        ✓ Kata sandi berhasil diperbarui
                    </strong>

                    <p>
                        Anda sekarang dapat masuk
                        menggunakan kata sandi baru.
                    </p>

                </div>

                <a href="login.php" class="btn-primary">
                    Masuk sekarang
                </a>

            <?php elseif ($validToken): ?>

                <form method="POST"
                      action="reset-password.php">

                    <input type="hidden"
                           name="token"
                           value="<?= escapeReset($token) ?>">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= escapeReset($_SESSION['reset_csrf']) ?>">

                    <div class="form-group">

                        <label for="password">
                            Kata sandi baru
                        </label>

                        <div class="password-wrapper">

                            <input type="password"
                                   id="password"
                                   name="password"
                                   class="form-control"
                                   autocomplete="new-password"
                                   minlength="12"
                                   required>

                            <button type="button"
                                    class="toggle-password"
                                    onclick="togglePassword('password', this)">
                                Lihat
                            </button>

                        </div>

                        <p class="password-hint">
                            Minimal 12 karakter.
                            Gunakan kombinasi huruf besar,
                            huruf kecil, angka, dan simbol.
                        </p>

                    </div>

                    <div class="form-group">

                        <label for="confirm_password">
                            Konfirmasi kata sandi baru
                        </label>

                        <div class="password-wrapper">

                            <input type="password"
                                   id="confirm_password"
                                   name="confirm_password"
                                   class="form-control"
                                   autocomplete="new-password"
                                   required>

                            <button type="button"
                                    class="toggle-password"
                                    onclick="togglePassword('confirm_password', this)">
                                Lihat
                            </button>

                        </div>

                    </div>

                    <button type="submit" class="btn-primary">
                        Simpan kata sandi baru
                    </button>

                </form>

            <?php else: ?>

                <a href="forgot-password.php"
                   class="btn-primary">

                    Minta tautan pemulihan baru

                </a>

            <?php endif; ?>

            <div class="back-login">

                <a href="login.php">
                    ← Kembali ke halaman masuk
                </a>

            </div>

        </div>

        <footer class="portal-footer">
            © 2026 BantuIT
        </footer>

    </main>

</div>

<script>

function togglePassword(id, button) {

    const input = document.getElementById(id);

    if (input.type === 'password') {

        input.type = 'text';
        button.textContent = 'Sembunyi';

    } else {

        input.type = 'password';
        button.textContent = 'Lihat';

    }
}

</script>

</body>
</html>