<?php

declare(strict_types=1);

$layoutUser = current_user();
$pageTitle  = $pageTitle ?? APP_NAME;
$activeNav  = $activeNav ?? '';
$crumb      = $crumb ?? $pageTitle;

$countSql = "SELECT COUNT(*) FROM tickets WHERE status IN ('open', 'in_progress', 'waiting')";
$layoutStaff = in_array($layoutUser['role'], ['admin', 'technician'], true);
if ($layoutStaff) {
    $navTicketCount = (int) db()->query($countSql)->fetchColumn();
} else {
    $stmt = db()->prepare($countSql . ' AND user_id = ?');
    $stmt->execute([$layoutUser['id']]);
    $navTicketCount = (int) $stmt->fetchColumn();
}

$menu = [
    'RINGKASAN' => [
        ['dashboard', '/', 'Dasbor', 'layout-dashboard'],
    ],
    'OPERASIONAL' => [
        ['tickets', '/tickets/', 'Daftar tiket', 'tickets'],
        ['create', '/tickets/create.php', 'Buat tiket', 'circle-plus'],
    ],
];
if ($layoutUser['role'] === 'admin') {
    $menu['ADMINISTRASI'] = [
        ['categories', '/admin/categories.php', 'Kategori', 'folder'],
        ['users', '/admin/users.php', 'Pengguna', 'users'],
    ];
}
$layoutFlashes = $_SESSION['flash'] ?? [];
unset($_SESSION['flash']);

$menu['AKUN'] = [
    ['profile', '/profile/', 'Profil saya', 'user-round'],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>
    <link rel="icon" href="data:,">
    <link rel="stylesheet" href="/assets/css/app.css">
    <script src="/assets/js/app.js" defer></script>
</head>
<body>
<div class="shell">
    <aside class="sidebar" id="sidebar">
        <a class="brand" href="/">
            <span class="brand-mark"><?= icon('headset-white-22') ?></span>
            <span class="brand-name"><?= e(APP_NAME) ?></span>
        </a>

        <nav class="menu" aria-label="Menu utama">
            <?php foreach ($menu as $section => $items): ?>
                <div class="menu-group">
                    <p class="menu-label"><?= e($section) ?></p>
                    <?php foreach ($items as [$key, $href, $label, $iconName]): ?>
                        <?php $active = $activeNav === $key; ?>
                        <a class="menu-item<?= $active ? ' is-active' : '' ?>" href="<?= e($href) ?>"<?= $active ? ' aria-current="page"' : '' ?>>
                            <?= icon($iconName . ($active ? '-blue-18' : '-gray-18')) ?>
                            <span><?= e($label) ?></span>
                            <?php if ($key === 'tickets' && $navTicketCount > 0): ?>
                                <span class="menu-count"><?= e($navTicketCount) ?></span>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </nav>

        <div class="help-card">
            <?= icon('life-buoy-blue-18') ?>
            <p class="help-title">Butuh bantuan?</p>
            <p class="help-text">Tim IT siap membantu Anda.</p>
            <a class="help-link" href="/tickets/create.php#panduan">Panduan layanan →</a>
        </div>

        <form method="POST" action="/auth/logout.php">
            <?= csrf_field() ?>
            <button type="submit" class="logout-button"><?= icon('log-out-gray-18') ?><span>Keluar dari akun</span></button>
        </form>
    </aside>

    <div class="app-area">
        <header class="topbar">
            <button type="button" class="menu-toggle" data-toggle-sidebar aria-controls="sidebar" aria-label="Buka menu">
                <span></span><span></span><span></span>
            </button>
            <div class="crumbs">
                <span class="crumbs-root">Ruang kerja</span>
                <?= icon('chevron-right-gray-14') ?>
                <span class="crumbs-current"><?= e($crumb) ?></span>
            </div>
            <div class="account">
                <a class="bell" href="/#aktivitas" aria-label="Aktivitas terbaru"><?= icon('bell-gray-18') ?></a>
                <span class="account-divider" aria-hidden="true"></span>
                <details class="account-menu">
                    <summary>
                        <?= avatar_html($layoutUser['photo'], $layoutUser['name'], 36) ?>
                        <span class="account-text">
                            <span class="account-name"><?= e($layoutUser['name']) ?></span>
                            <span class="account-role"><?= e((USER_ROLES[$layoutUser['role']] ?? $layoutUser['role'])) ?></span>
                        </span>
                        <?= icon('chevron-down-gray-14') ?>
                    </summary>
                    <div class="dropdown">
                        <a href="/profile/">Profil saya</a>
                        <a href="/profile/photo.php">Ubah foto profil</a>
                        <a href="/profile/password.php">Ubah kata sandi</a>
                        <form method="POST" action="/auth/logout.php">
                            <?= csrf_field() ?>
                            <button type="submit">Keluar dari akun</button>
                        </form>
                    </div>
                </details>
            </div>
        </header>

        <main class="page">
            <?php foreach ($layoutFlashes as $flashMessage): ?>
                <div class="alert alert-<?= e($flashMessage['type']) ?>" role="status"><?= e($flashMessage['message']) ?></div>
            <?php endforeach; ?>
