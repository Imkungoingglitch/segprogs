<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

start_secure_session();

header('Cache-Control: no-store');

$error = '';
$success = false;
$email = '';

// CSRF Protection
if (empty($_SESSION['forgot_csrf'])) {
    $_SESSION['forgot_csrf'] = bin2hex(random_bytes(32));
}

// Cooldown 60 detik
$cooldown = max(
    0,
    60 - (time() - ($_SESSION['last_reset_request'] ?? 0))
);

// Process forgot password
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = is_string($_POST['email'] ?? null)
        ? trim($_POST['email'])
        : '';

    $csrf = is_string($_POST['csrf_token'] ?? null)
        ? $_POST['csrf_token']
        : '';

    if (!hash_equals($_SESSION['forgot_csrf'], $csrf)) {

        $error = 'Permintaan tidak valid. Silakan coba lagi.';

    } elseif ($cooldown > 0) {

        $error = 'Tunggu sebelum mengirim permintaan kembali.';

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = 'Format email tidak valid.';

    } else {

        $_SESSION['last_reset_request'] = time();
        $cooldown = 60;

        try {

            // Find registered user
            $stmt = $pdo->prepare("
                SELECT id, email
                FROM users
                WHERE email = ?
                AND is_active = 1
                LIMIT 1
            ");

            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user) {

                // Generate secure reset token
                $token = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $token);

                $pdo->beginTransaction();

                // Invalidate previous tokens
                $stmt = $pdo->prepare("
                    UPDATE password_resets
                    SET used = 1
                    WHERE user_id = ?
                    AND used = 0
                ");

                $stmt->execute([$user['id']]);

                // Store hashed token
                $stmt = $pdo->prepare("
                    INSERT INTO password_resets
                    (user_id, token_hash, expires_at, used)
                    VALUES (
                        ?,
                        ?,
                        DATE_ADD(NOW(), INTERVAL 15 MINUTE),
                        0
                    )
                ");

                $stmt->execute([
                    $user['id'],
                    $tokenHash
                ]);

                $pdo->commit();

                // Generate reset link
                $resetLink =
                    'http://localhost/auth/reset-password.php?token='
                    . urlencode($token);

                // Mailpit SMTP configuration
                ini_set('SMTP', '127.0.0.1');
                ini_set('smtp_port', '1025');
                ini_set(
                    'sendmail_from',
                    'support@bantuit.local'
                );

                // Email content
                $subject = 'Reset Password - BantuIT';

                $message = "Halo,\n\n";

                $message .=
                    "Kami menerima permintaan reset password "
                    . "akun BantuIT Anda.\n\n";

                $message .=
                    "Silakan buka tautan berikut untuk "
                    . "mengatur ulang kata sandi:\n\n";

                $message .= $resetLink . "\n\n";

                $message .=
                    "Tautan ini berlaku selama 15 menit "
                    . "dan hanya dapat digunakan satu kali.\n\n";

                $message .=
                    "Jika Anda tidak meminta reset password, "
                    . "abaikan email ini.\n\n";

                $message .= "Salam,\nTim BantuIT";

                $headers =
                    "From: support@bantuit.local\r\n";

                $headers .=
                    "MIME-Version: 1.0\r\n";

                $headers .=
                    "Content-Type: text/plain; charset=UTF-8\r\n";

                // Send email to Mailpit
                if (!mail(
                    $user['email'],
                    $subject,
                    $message,
                    $headers
                )) {
                    error_log(
                        'Gagal mengirim email reset password.'
                    );
                }
            }

            // Generic response to prevent user enumeration
            $success = true;

        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($e->getMessage());

            $error =
                'Permintaan gagal diproses. Silakan coba lagi.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Forgot Password | BantuIT</title>

    <link rel="stylesheet"
          href="../assets/css/auth.css">

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap"
          rel="stylesheet">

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
            display: flex;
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
            line-height: 1.8;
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
            display: flex;
            justify-content: flex-start;
            font-size: 12px;
            color: #718096;
        }

        .auth-form {
            width: 100%;
            max-width: 640px;
            margin: auto;
            padding: 40px 0;
        }

        .forgot-icon {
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

        .btn-primary {
            width: 100%;
            background: #2563eb;
            color: white;
            border: none;
            border-radius: 8px;
            padding: 15px;
            font-family: inherit;
            font-weight: 600;
            margin-top: 22px;
            cursor: pointer;
        }

        .btn-primary:hover:not(:disabled) {
            background: #1d4ed8;
        }

        .btn-primary:disabled {
            background: #e2e8f0;
            color: #64748b;
            cursor: not-allowed;
        }

        .recovery-message {
            display: block;
            background: #e7f5ee;
            color: #087f5b;
            padding: 18px;
            border-radius: 8px;
            margin-top: 22px;
            font-size: 13px;
        }

        .recovery-message strong {
            display: block;
        }

        .recovery-message p {
            color: #64748b;
            font-size: 12px;
            line-height: 1.7;
            margin: 8px 0 0;
        }

        .alert-error {
            background: #feecec;
            color: #b91c1c;
            padding: 14px;
            border-radius: 8px;
            font-size: 13px;
            margin-bottom: 20px;
        }

        .recovery-help {
            margin-top: 25px;
            font-size: 13px;
        }

        .recovery-help p {
            color: #718096;
            line-height: 1.7;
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

        .back-login a:hover {
            text-decoration: underline;
        }

        .portal-footer {
            display: flex;
            justify-content: flex-start;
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

    <!-- Left Section -->

    <aside class="auth-left">

        <div class="brand">

            <div class="brand-icon">

                <svg width="24" height="24"
                     viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="2"
                     stroke-linecap="round"
                     stroke-linejoin="round">

                    <path d="M3 14v-3a9 9 0 0 1 18 0v3"/>
                    <rect x="3" y="12" width="4" height="7" rx="2"/>
                    <rect x="17" y="12" width="4" height="7" rx="2"/>
                    <path d="M21 17v2a3 3 0 0 1-3 3h-4"/>

                </svg>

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

            <strong>
                Setiap kendala, ada solusinya.
            </strong>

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

    <!-- Right Section -->

    <main class="auth-right">

        <div class="portal-header">
            <span>PORTAL HELPDESK</span>
        </div>

        <div class="auth-form forgot-form">

            <div class="forgot-icon">

                <svg width="26" height="26"
                     viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.8"
                     stroke-linecap="round"
                     stroke-linejoin="round">

                    <path d="M21 7a6 6 0 0 1-8 5.7L5 21H2v-4l8-8A6 6 0 1 1 21 7Z"/>
                    <circle cx="16" cy="6" r="1"/>

                </svg>

            </div>

            <div class="form-header">

                <h2>Lupa kata sandi?</h2>

                <p>
                    Masukkan email perusahaan Anda.
                    Kami akan mengirimkan petunjuk
                    untuk mengatur ulang kata sandi.
                </p>

            </div>

            <!-- Error Message -->

            <?php if ($error): ?>

                <div class="alert-error">

                    <?= htmlspecialchars(
                        $error,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>

                </div>

            <?php endif; ?>

            <!-- Forgot Password Form -->

            <form method="POST">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= htmlspecialchars(
                           $_SESSION['forgot_csrf'],
                           ENT_QUOTES,
                           'UTF-8'
                       ) ?>">

                <div class="form-group">

                    <label for="email">
                        Email perusahaan
                    </label>

                    <input type="email"
                           id="email"
                           name="email"
                           class="form-control"
                           placeholder="nama@perusahaan.co.id"
                           autocomplete="email"
                           value="<?= htmlspecialchars(
                               $email,
                               ENT_QUOTES,
                               'UTF-8'
                           ) ?>"
                           required>

                </div>

                <button type="submit"
                        class="btn-primary"
                        id="submitButton"
                        <?= $cooldown > 0 ? 'disabled' : '' ?>>

                    Kirim tautan pemulihan

                </button>

            </form>

            <!-- Success Message -->

            <?php if ($success): ?>

                <div class="recovery-message">

                    <strong>
                        ✓ Permintaan pemulihan diterima
                    </strong>

                    <p>
                        Jika email tersebut terdaftar,
                        petunjuk pemulihan akan dikirim.
                        Periksa kotak masuk dan folder
                        spam Anda.
                    </p>

                </div>

            <?php endif; ?>

            <!-- Recovery Information -->

            <div class="recovery-help">

                <strong>Belum menerima email?</strong>

                <p>
                    Tunggu beberapa menit sebelum mencoba lagi.
                    <span id="countdown"></span>
                </p>

            </div>

            <div class="back-login">

                <a href="login.php">
                    ← Kembali ke halaman masuk
                </a>

            </div>

        </div>

        <footer class="portal-footer">

            <span>© 2026 BantuIT</span>

        </footer>

    </main>

</div>

<!-- Cooldown Timer -->

<script>

    const endTime =
        Date.now() + <?= (int) $cooldown ?> * 1000;

    const button =
        document.getElementById('submitButton');

    const countdown =
        document.getElementById('countdown');

    function updateCountdown() {

        const remaining = Math.max(
            0,
            Math.ceil((endTime - Date.now()) / 1000)
        );

        if (remaining > 0) {

            const minutes = String(
                Math.floor(remaining / 60)
            ).padStart(2, '0');

            const seconds = String(
                remaining % 60
            ).padStart(2, '0');

            button.disabled = true;

            button.textContent =
                'Kirim ulang dalam '
                + minutes + ':' + seconds;

            countdown.textContent =
                'Anda dapat mengirim ulang dalam '
                + minutes + ':' + seconds + '.';

        } else {

            button.disabled = false;

            button.textContent =
                'Kirim tautan pemulihan';

            countdown.textContent = '';
        }
    }

    updateCountdown();

    setInterval(updateCountdown, 1000);

</script>

</body>
</html>