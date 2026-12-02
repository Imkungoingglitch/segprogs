<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

if (!($_SERVER['REQUEST_METHOD'] === 'POST')) {
    header('Location: /');
    exit;
}

$_SESSION = [];
session_regenerate_id(true);
$_SESSION['flash'][] = ['type' => 'success', 'message' => 'Anda telah keluar dari akun.'];
header('Location: /auth/login.php');
exit;
