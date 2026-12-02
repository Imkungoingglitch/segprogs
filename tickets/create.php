<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = current_user();
if ($user === null) {
    $_SESSION['flash'][] = ['type' => 'warning', 'message' => 'Silakan masuk untuk melanjutkan.'];
    header('Location: /auth/login.php');
    exit;
}

$form = ['title' => '', 'category_id' => 0, 'priority' => 'medium', 'description' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$data, $errors] = validate_ticket_input();
    $form = array_merge($form, $data, ['category_id' => $data['category_id'] ?? 0]);

    $files = uploaded_files('attachments');
    [$validFiles, $fileErrors] = validate_attachments($files);
    if ($fileErrors) {
        $errors['attachments'] = implode(' ', $fileErrors);
    } elseif ($errors && $files) {
        $errors['attachments'] = 'Pilih ulang lampiran setelah memperbaiki formulir.';
    }

    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                "INSERT INTO tickets (user_id, category_id, title, description, priority, status, due_at)
                 VALUES (?, ?, ?, ?, ?, 'open', NOW() + INTERVAL ? HOUR)"
            )->execute([$user['id'], $data['category_id'], $data['title'], $data['description'], $data['priority'],
                        PRIORITY_SLA_HOURS[$data['priority']]]);
            $ticketId = (int) $pdo->lastInsertId();

            db()->prepare('INSERT INTO ticket_events (ticket_id, user_id, type, old_value, new_value) VALUES (?, ?, ?, ?, ?)')->execute([$ticketId, $user['id'], 'created', null, null]);
            save_attachments($validFiles, $ticketId, null, $user['id']);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        $_SESSION['flash'][] = ['type' => 'success', 'message' => 'Tiket ' . ticket_number(['id' => $ticketId, 'created_at' => date('Y-m-d H:i:s')]) . ' berhasil dikirim.'];
        header('Location: ' . '/tickets/detail.php?id=' . $ticketId);
        exit;
    }
}

$categories  = db()->query('SELECT id, name, is_active FROM categories WHERE is_active = 1 ORDER BY name')->fetchAll();
$attachments = [];
$removeIds   = [];
$formAction  = '/tickets/create.php';
$submitLabel = 'Kirim tiket';
$submitIcon  = 'send-white-18';
$cancelUrl   = '/tickets/';
$footerNote  = 'Lampiran hanya terlihat oleh Anda dan tim IT.';

$pageTitle = 'Buat tiket';
$activeNav = 'create';
require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-intro">
        <h1 class="page-title">Buat tiket baru</h1>
        <p class="page-subtitle">Ceritakan kendala Anda. Tim IT akan membantu menemukan solusinya.</p>
    </div>
</section>

<div class="row">
    <?php require __DIR__ . '/../includes/ticket-form.php'; ?>

    <aside class="col col-300">
        <section class="panel">
            <h2 class="panel-title">Tiket atas nama</h2>
            <div class="person">
                <?= avatar_html($user['photo'], $user['name'], 36) ?>
                <span class="person-text">
                    <span class="person-name"><?= e($user['name']) ?></span>
                    <span class="person-meta"><?= e($user['department']) ?></span>
                </span>
            </div>
            <p class="hint">Pembaruan tiket akan dikirim ke email perusahaan Anda.</p>
        </section>

        <?php require __DIR__ . '/../includes/ticket-guide.php'; ?>
    </aside>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
