<?php

declare(strict_types=1);

function auth_layout_start(string $title): void
{
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="referrer" content="no-referrer">
    <title><?= e($title) ?> | <?= e(APP_NAME) ?></title>
    <link rel="icon" href="data:,">
    <link rel="stylesheet" href="/assets/css/app.css">
    <link rel="stylesheet" href="/assets/css/auth.css">
    <script src="/assets/js/app.js" defer></script>
</head>
<body class="auth">
    <aside class="auth-story">
        <div class="auth-brand">
            <span class="auth-brand-mark"><?= icon('headset-white-22') ?></span>
            <span class="auth-brand-name"><?= e(APP_NAME) ?></span>
        </div>

        <div class="auth-promise">
            <span class="badge badge-blue"><span class="badge-dot"></span>LAYANAN IT INTERNAL</span>
            <h1 class="auth-headline">Dukungan yang tepat. Kerja lebih lancar.</h1>
            <p class="auth-lead">Satu tempat untuk melaporkan kendala, mengikuti progres, dan terhubung dengan tim IT Anda.</p>
        </div>

        <div class="auth-flow">
            <div class="auth-flow-head">
                <p>Setiap kendala, ada solusinya.</p>
                <?= icon('sparkles-8fb5ff-18') ?>
            </div>
            <?php
            $steps = [
                ['circle-plus-a7c5ff-23', 'Laporkan kendala', 'Ceritakan apa yang Anda butuhkan.'],
                ['messages-square-a7c5ff-23', 'Pantau bersama', 'Dapatkan pembaruan dari tim IT.'],
                ['circle-check-a7c5ff-23', 'Kembali produktif', 'Solusi tercatat, pekerjaan berlanjut.'],
            ];
            foreach ($steps as [$stepIcon, $stepTitle, $stepText]): ?>
                <div class="auth-step">
                    <span class="auth-step-icon"><?= icon($stepIcon) ?></span>
                    <span class="auth-step-text">
                        <span class="auth-step-title"><?= e($stepTitle) ?></span>
                        <span class="auth-step-desc"><?= e($stepText) ?></span>
                    </span>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="auth-contact">
            <p>Tim IT Anda, selalu terhubung.</p>
            <p><?= e(SUPPORT_EMAIL) ?> · <?= e(SUPPORT_PHONE) ?></p>
        </div>
    </aside>

    <div class="auth-area">
        <div class="auth-nav">
            <span>PORTAL HELPDESK</span>
            <a href="mailto:<?= e(SUPPORT_EMAIL) ?>">Bantuan akses akun ↗</a>
        </div>
        <main class="auth-form">
    <?php
}

function auth_layout_end(): void
{
    ?>
        </main>
        <div class="auth-footer">
            <span class="footer-copy">© <?= e(date('Y')) ?> <?= e(APP_NAME) ?></span>
            <span>Privasi · Ketentuan layanan</span>
        </div>
    </div>
</body>
</html>
    <?php
}
