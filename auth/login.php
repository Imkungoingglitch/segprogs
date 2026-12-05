<?php
/**
 * BantuIT - Login
 */

require_once __DIR__ . '/../includes/auth.php';

start_secure_session();

require_once __DIR__ . '/../config/database.php';

$error = '';
$email = $_COOKIE['remember_email'] ?? '';
$rememberEmail = isset($_COOKIE['remember_email']);
$ipAddress = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
$remainingTime = 0;

$success = $_SESSION['success'] ?? '';
unset($_SESSION['success']);

$csrfToken = generate_csrf_token();

function loginEscape($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

// Check login rate limit
function getRemainingTime($pdo, $email, $ipAddress) {

    $stmt = $pdo->prepare("
        SELECT GREATEST(
            0,
            TIMESTAMPDIFF(
                SECOND,
                NOW(),
                DATE_ADD(attempted_at, INTERVAL 5 MINUTE)
            )
        ) AS remaining_time
        FROM login_attempts
        WHERE attempted_at >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)
        AND (email = :email OR ip_address = :ip)
        ORDER BY attempted_at DESC
        LIMIT 1 OFFSET 4
    ");

    $stmt->execute([
        ':email' => $email,
        ':ip' => $ipAddress
    ]);

    return (int) $stmt->fetchColumn();
}

try {

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';
        $rememberEmail = isset($_POST['remember_email']);
        $submittedToken = $_POST['csrf_token'] ?? '';

        if (!validate_csrf_token($submittedToken)) {

            $error = 'Permintaan tidak valid. Silakan coba lagi.';

        } elseif (
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen($email) > 150 ||
            $password === ''
        ) {

            $error = 'Email atau kata sandi tidak valid.';

        } else {

            $remainingTime = getRemainingTime(
                $pdo,
                $email,
                $ipAddress
            );

            if ($remainingTime === 0) {

                $stmt = $pdo->prepare("
                    SELECT id, name, email,
                           password_hash, role, is_active
                    FROM users
                    WHERE email = ?
                    LIMIT 1
                ");

                $stmt->execute([$email]);

                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                if (
                    !$user ||
                    !password_verify(
                        $password,
                        $user['password_hash']
                    ) ||
                    (int) $user['is_active'] !== 1
                ) {

                    $stmt = $pdo->prepare("
                        INSERT INTO login_attempts
                        (email, ip_address)
                        VALUES (?, ?)
                    ");

                    $stmt->execute([
                        $email,
                        $ipAddress
                    ]);

                    $remainingTime = getRemainingTime(
                        $pdo,
                        $email,
                        $ipAddress
                    );

                    if ($remainingTime === 0) {
                        $error = 'Email atau kata sandi salah.';
                    }

                } else {

                    // Clear previous failed attempts
                    $stmt = $pdo->prepare("
                        DELETE FROM login_attempts
                        WHERE email = ? AND ip_address = ?
                    ");

                    $stmt->execute([
                        $email,
                        $ipAddress
                    ]);

                    // Regenerate session ID
                    session_regenerate_id(true);

                    $_SESSION['user_id'] = (int) $user['id'];
                    $_SESSION['name'] = $user['name'];
                    $_SESSION['email'] = $user['email'];
                    $_SESSION['role'] = $user['role'];

                    unset($_SESSION['csrf_token']);

                    // Remember email
                    $cookieOptions = [
                        'expires' => $rememberEmail
                            ? time() + (30 * 24 * 60 * 60)
                            : time() - 3600,
                        'path' => '/',
                        'secure' => (
                            isset($_SERVER['HTTPS']) &&
                            $_SERVER['HTTPS'] !== 'off'
                        ),
                        'httponly' => true,
                        'samesite' => 'Lax'
                    ];

                    setcookie(
                        'remember_email',
                        $rememberEmail ? $email : '',
                        $cookieOptions
                    );

                    // Redirect based on role
                    switch ($user['role']) {

                        case 'admin':
                            header('Location: /admin/users.php');
                            exit;

                        case 'it_staff':
                        case 'user':
                            header('Location: /tickets/index.php');
                            exit;

                        default:
                            $_SESSION = [];
                            session_destroy();

                            header('Location: /auth/login.php');
                            exit;
                    }
                }
            }
        }

    } else {

        $remainingTime = getRemainingTime(
            $pdo,
            $email,
            $ipAddress
        );
    }

} catch (PDOException $e) {

    error_log($e->getMessage());

    $error = 'Terjadi kesalahan sistem. Silakan coba lagi.';
}
?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Masuk | BantuIT</title>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap"
          rel="stylesheet">

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Inter, Arial, sans-serif;
            background: #ffffff;
            color: #172b4d;
        }

        a {
            color: #2563ff;
            text-decoration: none;
        }

        a:hover {
            text-decoration: underline;
        }

        .auth-container {
            display: flex;
            min-height: 100vh;
        }

        /* LEFT PANEL */

        .auth-left {
            width: 41.67%;
            background: #122b53;
            color: white;
            padding: 56px;
            display: flex;
            flex-direction: column;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 22px;
            font-weight: 700;
            margin-bottom: 56px;
        }

        .brand-icon {
            width: 36px;
            height: 36px;
            background: rgba(255,255,255,0.12);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        svg {
            width: 21px;
            height: 21px;
            fill: none;
            stroke: currentColor;
            stroke-width: 1.8;
            stroke-linecap: round;
            stroke-linejoin: round;
        }

        .service-label {
            align-self: flex-start;
            background: #edf3ff;
            color: #2563ff;
            font-size: 12px;
            font-weight: 600;
            padding: 6px 9px;
            border-radius: 6px;
        }

        .auth-heading {
            font-size: clamp(30px, 2.9vw, 43px);
            line-height: 1.45;
            font-weight: 600;
            margin: 24px 0;
            letter-spacing: -0.8px;
        }

        .auth-description {
            color: #b6c7e0;
            font-size: 16px;
            line-height: 1.6;
            margin: 0;
        }

        .feature-card {
            margin-top: 55px;
            background: rgba(255,255,255,0.045);
            border: 1px solid rgba(255,255,255,0.14);
            border-radius: 20px;
            padding: 27px;
        }

        .feature-card-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 22px;
        }

        .feature-card-heading svg {
            color: #91b8ff;
        }

        .feature-item {
            display: flex;
            align-items: center;
            gap: 16px;
            margin-bottom: 20px;
        }

        .feature-item:last-child {
            margin-bottom: 0;
        }

        .feature-icon {
            width: 44px;
            height: 44px;
            flex-shrink: 0;
            border-radius: 12px;
            background: rgba(255,255,255,0.09);
            color: #a7c5ff;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .feature-title {
            font-size: 14px;
            font-weight: 500;
            margin-bottom: 6px;
        }

        .feature-description {
            font-size: 12px;
            color: #b6c7e0;
            line-height: 1.5;
        }

        .support-info {
            margin-top: 55px;
            font-size: 12px;
            line-height: 2;
            color: #b6c7e0;
        }

        /* RIGHT PANEL */

        .auth-right {
            width: 58.33%;
            padding: 64px clamp(35px, 7vw, 100px) 40px;
            display: flex;
            flex-direction: column;
        }

        .portal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 12px;
            color: #64748b;
            gap: 15px;
        }

        .auth-form {
            width: 100%;
            max-width: 640px;
            margin: auto;
            padding: 60px 0;
        }

        .form-header {
            margin-bottom: 25px;
        }

        .form-header h1 {
            font-size: 30px;
            font-weight: 400;
            letter-spacing: -0.6px;
            margin: 0 0 12px;
        }

        .form-header p {
            font-size: 14px;
            color: #64748b;
            line-height: 1.6;
            margin: 0;
        }

        .form-group {
            margin-bottom: 24px;
        }

        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 9px;
        }

        .form-control {
            width: 100%;
            height: 44px;
            padding: 0 13px;
            border: 1px solid #dce4ef;
            border-radius: 8px;
            background: #fff;
            font-family: inherit;
            font-size: 14px;
            color: #172b4d;
            outline: none;
        }

        .form-control:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37,99,235,0.08);
        }

        .password-wrapper {
            position: relative;
        }

        .password-wrapper input {
            padding-right: 45px;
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
            display: flex;
            align-items: center;
            padding: 0;
        }

        .form-options {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            font-size: 13px;
            margin-bottom: 24px;
        }

        .checkbox-label {
            display: flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
        }

        .checkbox-label input {
            width: 16px;
            height: 16px;
            margin: 0;
            accent-color: #2563eb;
        }

        .btn-primary {
            width: 100%;
            height: 46px;
            border: none;
            border-radius: 8px;
            background: #2563eb;
            color: white;
            font-family: inherit;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-primary:hover:not(:disabled) {
            background: #1d4ed8;
        }

        .btn-primary:disabled {
            background: #e2e8f0;
            color: #64748b;
            cursor: not-allowed;
        }

        .btn-primary svg {
            width: 18px;
            height: 18px;
        }

        .form-footer {
            margin-top: 25px;
            text-align: center;
            font-size: 13px;
            color: #64748b;
        }

        .form-footer a {
            font-weight: 600;
            margin-left: 3px;
        }

        .security-note {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            color: #64748b;
            font-size: 12px;
            margin-top: 25px;
        }

        .security-note svg {
            width: 15px;
            height: 15px;
        }

        .page-footer {
            display: flex;
            justify-content: space-between;
            color: #94a3b8;
            font-size: 11px;
            gap: 12px;
        }

        .page-footer span:last-child {
            color: #64748b;
        }

        /* ALERTS */

        .alert-error,
        .alert-success {
            padding: 14px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 13px;
            line-height: 1.6;
        }

        .alert-error {
            background: #fef2f2;
            color: #b91c1c;
        }

        .alert-success {
            background: #e7f5ee;
            color: #087f5b;
        }

        .alert-warning {
            display: flex;
            gap: 12px;
            padding: 17px;
            background: #fdf3df;
            border-radius: 8px;
            margin-bottom: 22px;
            color: #b56b00;
        }

        .alert-warning svg {
            width: 18px;
            height: 18px;
            flex-shrink: 0;
        }

        .warning-title {
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 6px;
        }

        .warning-description {
            font-size: 12px;
            color: #64748b;
            line-height: 1.6;
        }

        [hidden] {
            display: none !important;
        }

        /* RESPONSIVE */

        @media (max-width: 1000px) {

            .auth-left {
                padding: 35px;
            }

            .auth-right {
                padding: 40px;
            }
        }

        @media (max-width: 760px) {

            .auth-container {
                flex-direction: column;
            }

            .auth-left,
            .auth-right {
                width: 100%;
            }

            .auth-left {
                padding: 28px;
            }

            .brand {
                margin-bottom: 20px;
            }

            .auth-heading {
                font-size: 28px;
                margin: 15px 0;
            }

            .feature-card,
            .support-info {
                display: none;
            }

            .auth-right {
                min-height: 650px;
                padding: 28px;
            }

            .auth-form {
                padding: 40px 0;
            }
        }

    </style>

</head>

<body>

<div class="auth-container">

    <!-- LEFT PANEL -->

    <aside class="auth-left">

        <div class="brand">

            <div class="brand-icon">

                <svg viewBox="0 0 24 24">
                    <path d="M3 14v-2a9 9 0 0 1 18 0v6"/>
                    <rect x="3" y="12" width="5" height="8" rx="2"/>
                    <rect x="16" y="12" width="5" height="8" rx="2"/>
                    <path d="M21 18v1a3 3 0 0 1-3 3h-4"/>
                </svg>

            </div>

            <span>BantuIT</span>

        </div>

        <div class="service-label">
            ● LAYANAN IT INTERNAL
        </div>

        <h2 class="auth-heading">
            Dukungan yang tepat.<br>
            Kerja lebih lancar.
        </h2>

        <p class="auth-description">
            Satu tempat untuk melaporkan kendala,
            mengikuti progres, dan terhubung
            dengan tim IT Anda.
        </p>

        <div class="feature-card">

            <div class="feature-card-heading">

                <span>Setiap kendala, ada solusinya.</span>

                <svg viewBox="0 0 24 24">
                    <path d="m12 3 2.5 6.5L21 12l-6.5 2.5L12 21l-2.5-6.5L3 12l6.5-2.5Z"/>
                    <path d="M20 2v4M18 4h4"/>
                </svg>

            </div>

            <div class="feature-item">

                <div class="feature-icon">

                    <svg viewBox="0 0 24 24">
                        <circle cx="12" cy="12" r="10"/>
                        <path d="M12 8v8M8 12h8"/>
                    </svg>

                </div>

                <div>

                    <div class="feature-title">
                        Laporkan kendala
                    </div>

                    <div class="feature-description">
                        Ceritakan apa yang Anda butuhkan.
                    </div>

                </div>

            </div>

            <div class="feature-item">

                <div class="feature-icon">

                    <svg viewBox="0 0 24 24">
                        <path d="M3 3h13v11H8l-5 4z"/>
                        <path d="M19 8h3v13l-5-4h-5"/>
                    </svg>

                </div>

                <div>

                    <div class="feature-title">
                        Pantau bersama
                    </div>

                    <div class="feature-description">
                        Dapatkan pembaruan dari tim IT.
                    </div>

                </div>

            </div>

            <div class="feature-item">

                <div class="feature-icon">

                    <svg viewBox="0 0 24 24">
                        <circle cx="12" cy="12" r="10"/>
                        <path d="m8 12 3 3 5-6"/>
                    </svg>

                </div>

                <div>

                    <div class="feature-title">
                        Kembali produktif
                    </div>

                    <div class="feature-description">
                        Solusi tercatat, pekerjaan berlanjut.
                    </div>

                </div>

            </div>

        </div>

        <div class="support-info">
            Tim IT Anda, selalu terhubung.<br>
            it.support@nusantara.co.id · Ekstensi 150
        </div>

    </aside>

    <!-- RIGHT PANEL -->

    <main class="auth-right">

        <div class="portal-header">

            <span>PORTAL HELPDESK</span>

            <a href="forgot-password.php">
                Bantuan akses akun ↗
            </a>

        </div>

        <div class="auth-form">

            <div class="form-header">

                <h1>Selamat datang kembali</h1>

                <p>
                    Masuk untuk mengelola tiket
                    dan mendapatkan bantuan IT.
                </p>

            </div>

            <form method="POST" action="" id="loginForm">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= loginEscape($csrfToken) ?>"
                >

                <?php if ($success): ?>

                    <div class="alert-success" role="status">
                        <?= loginEscape($success) ?>
                    </div>

                <?php endif; ?>

                <?php if ($error): ?>

                    <div class="alert-error" role="alert">
                        <?= loginEscape($error) ?>
                    </div>

                <?php endif; ?>

                <!-- EMAIL -->

                <div class="form-group">

                    <label for="email">
                        Email perusahaan
                    </label>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        class="form-control"
                        placeholder="nama@perusahaan.co.id"
                        autocomplete="email"
                        maxlength="150"
                        value="<?= loginEscape($email) ?>"
                        required
                    >

                </div>

                <!-- PASSWORD -->

                <div class="form-group">

                    <label for="password">
                        Kata sandi
                    </label>

                    <div class="password-wrapper">

                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="form-control"
                            placeholder="••••••••••••"
                            autocomplete="current-password"
                            required
                        >

                        <button
                            type="button"
                            class="toggle-password"
                            id="passwordToggle"
                            onclick="togglePassword()"
                            aria-label="Tampilkan kata sandi"
                        >

                            <svg id="eyeIcon" viewBox="0 0 24 24">
                                <path d="m3 3 18 18"/>
                                <path d="M10.6 10.6a2 2 0 0 0 2.8 2.8"/>
                                <path d="M9.9 5.2A11 11 0 0 1 12 5c7 0 10 7 10 7a15 15 0 0 1-2 3"/>
                                <path d="M6.5 6.5C3.5 8.5 2 12 2 12s3 7 10 7a10 10 0 0 0 5.5-1.5"/>
                            </svg>

                        </button>

                    </div>

                </div>

                <div class="form-options">

                    <label class="checkbox-label">

                        <input
                            type="checkbox"
                            name="remember_email"
                            <?= $rememberEmail ? 'checked' : '' ?>
                        >

                        <span>Ingat email saya</span>

                    </label>

                    <a href="forgot-password.php">
                        Lupa kata sandi?
                    </a>

                </div>

                <!-- RATE LIMIT WARNING -->

                <div
                    class="alert-warning"
                    id="rateLimitWarning"
                    role="alert"
                    <?= $remainingTime > 0 ? '' : 'hidden' ?>
                >

                    <svg viewBox="0 0 24 24">
                        <circle cx="12" cy="12" r="10"/>
                        <path d="M12 11v5M12 7h.01"/>
                    </svg>

                    <div>

                        <div class="warning-title">
                            Terlalu banyak percobaan masuk
                        </div>

                        <div class="warning-description">

                            Untuk melindungi akun Anda,
                            coba lagi dalam

                            <span id="warningCountdown">
                                05:00
                            </span>

                            atau gunakan pemulihan kata sandi.

                        </div>

                    </div>

                </div>

                <!-- LOGIN BUTTON -->

                <button
                    type="submit"
                    class="btn-primary"
                    id="loginButton"
                    <?= $remainingTime > 0 ? 'disabled' : '' ?>
                >

                    <svg
                        id="clockIcon"
                        viewBox="0 0 24 24"
                        <?= $remainingTime > 0 ? '' : 'hidden' ?>
                    >
                        <circle cx="12" cy="12" r="10"/>
                        <path d="M12 6v6h4"/>
                    </svg>

                    <span id="loginButtonText">
                        Masuk
                    </span>

                </button>

                <div class="form-footer">

                    Belum memiliki akun?

                    <a href="register.php">
                        Daftar sekarang
                    </a>

                </div>

                <div class="security-note">

                    <svg viewBox="0 0 24 24">
                        <rect x="5" y="10" width="14" height="11" rx="2"/>
                        <path d="M8 10V7a4 4 0 0 1 8 0v3"/>
                        <path d="M12 14v3"/>
                    </svg>

                    Gunakan akun perusahaan untuk mengakses layanan.

                </div>

            </form>

        </div>

        <footer class="page-footer">

            <span>
                &copy; <?= date('Y') ?> BantuIT
            </span>

            <span>
                Privasi · Ketentuan layanan
            </span>

        </footer>

    </main>

</div>

<script>

// Show / hide password

function togglePassword() {

    const password = document.getElementById('password');
    const eyeIcon = document.getElementById('eyeIcon');
    const toggle = document.getElementById('passwordToggle');

    if (password.type === 'password') {

        password.type = 'text';

        toggle.setAttribute(
            'aria-label',
            'Sembunyikan kata sandi'
        );

        eyeIcon.innerHTML = `
            <path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7S2 12 2 12Z"/>
            <circle cx="12" cy="12" r="3"/>
        `;

    } else {

        password.type = 'password';

        toggle.setAttribute(
            'aria-label',
            'Tampilkan kata sandi'
        );

        eyeIcon.innerHTML = `
            <path d="m3 3 18 18"/>
            <path d="M10.6 10.6a2 2 0 0 0 2.8 2.8"/>
            <path d="M9.9 5.2A11 11 0 0 1 12 5c7 0 10 7 10 7a15 15 0 0 1-2 3"/>
            <path d="M6.5 6.5C3.5 8.5 2 12 2 12s3 7 10 7a10 10 0 0 0 5.5-1.5"/>
        `;
    }
}

// Login rate limit countdown

const remainingTime = <?= (int) $remainingTime ?>;

const deadline = Date.now() + remainingTime * 1000;

const loginButton = document.getElementById('loginButton');
const loginButtonText = document.getElementById('loginButtonText');
const warning = document.getElementById('rateLimitWarning');
const warningCountdown = document.getElementById('warningCountdown');
const clockIcon = document.getElementById('clockIcon');

function updateCountdown() {

    const secondsLeft = Math.max(
        0,
        Math.ceil((deadline - Date.now()) / 1000)
    );

    if (secondsLeft <= 0) {

        loginButton.disabled = false;
        loginButtonText.textContent = 'Masuk';

        warning.hidden = true;
        clockIcon.hidden = true;

        return;
    }

    const minutes = String(
        Math.floor(secondsLeft / 60)
    ).padStart(2, '0');

    const seconds = String(
        secondsLeft % 60
    ).padStart(2, '0');

    const formattedTime = `${minutes}:${seconds}`;

    warningCountdown.textContent = formattedTime;

    loginButtonText.textContent =
        `Masuk · tunggu ${formattedTime}`;

    loginButton.disabled = true;

    warning.hidden = false;
    clockIcon.hidden = false;
}

updateCountdown();

if (remainingTime > 0) {
    setInterval(updateCountdown, 1000);
}

</script>

</body>
</html>