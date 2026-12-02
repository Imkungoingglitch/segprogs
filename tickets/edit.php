<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = current_user();
if ($user === null) {
    $_SESSION['flash'][] = ['type' => 'warning', 'message' => 'Silakan masuk untuk melanjutkan.'];
    header('Location: /auth/login.php');
    exit;
}

$id     = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
$ticket = $id !== null ? find_accessible_ticket($id) : null;

if ($ticket === null) {
    abort(404, 'Tiket tidak ditemukan', 'Tiket ini tidak ada atau Anda tidak memiliki akses.');
}
$staff   = in_array($user['role'], ['admin', 'technician'], true);
$isOwner = (int) $ticket['user_id'] === $user['id'];
if (!$staff && !($isOwner && in_array($ticket['status'], ACTIVE_STATUSES, true))) {
    abort(403, 'Tiket tidak dapat diedit', 'Tiket yang sudah selesai atau ditutup hanya dapat diubah oleh tim IT.');
}

$ticketId    = (int) $ticket['id'];
$stmt = db()->prepare(
    'SELECT id, original_name, size_bytes FROM attachments WHERE ticket_id = ? AND message_id IS NULL ORDER BY id'
);
$stmt->execute([$ticketId]);
$attachments = $stmt->fetchAll();
$removeIds   = [];
$errors      = [];
$form = [
    'title'       => $ticket['title'],
    'category_id' => (int) $ticket['category_id'],
    'priority'    => $ticket['priority'],
    'description' => $ticket['description'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$data, $errors] = validate_ticket_input((int) $ticket['category_id']);
    $form = array_merge($form, $data, ['category_id' => $data['category_id'] ?? 0]);

    $existingIds = array_map(static fn ($a) => (int) $a['id'], $attachments);
    $removeInput = filter_var($_POST['remove_attachments'] ?? [], FILTER_VALIDATE_INT,
        ['flags' => FILTER_REQUIRE_ARRAY, 'options' => ['min_range' => 1]]);
    $removeIds   = array_values(array_intersect(array_filter((array) $removeInput), $existingIds));

    $files = uploaded_files('attachments');
    [$validFiles, $fileErrors] = validate_attachments($files, count($attachments) - count($removeIds));
    if ($fileErrors) {
        $errors['attachments'] = implode(' ', $fileErrors);
    } elseif ($errors && $files) {
        $errors['attachments'] = 'Pilih ulang lampiran setelah memperbaiki formulir.';
    }

    if (!$errors) {
        $labels  = ['title' => 'judul', 'category_id' => 'kategori', 'priority' => 'prioritas', 'description' => 'deskripsi'];
        $changed = [];
        foreach ($labels as $field => $label) {
            if ((string) $data[$field] !== (string) $ticket[$field]) {
                $changed[] = $label;
            }
        }
        if ($removeIds || $validFiles) {
            $changed[] = 'lampiran';
        }

        if (!$changed) {
            $_SESSION['flash'][] = ['type' => 'info', 'message' => 'Tidak ada perubahan yang disimpan.'];
            header('Location: ' . '/tickets/detail.php?id=' . $ticketId);
            exit;
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'UPDATE tickets SET title = ?, category_id = ?, priority = ?, description = ?,
                        due_at = created_at + INTERVAL ? HOUR, updated_at = NOW()
                 WHERE id = ?'
            )->execute([$data['title'], $data['category_id'], $data['priority'], $data['description'],
                        PRIORITY_SLA_HOURS[$data['priority']], $ticketId]);

            save_attachments($validFiles, $ticketId, null, $user['id']);
            db()->prepare('INSERT INTO ticket_events (ticket_id, user_id, type, old_value, new_value) VALUES (?, ?, ?, ?, ?)')->execute([$ticketId, $user['id'], 'edited', null, mb_substr(implode(', ', $changed), 0, 100)]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        delete_attachments($ticketId, $removeIds);

        $_SESSION['flash'][] = ['type' => 'success', 'message' => 'Perubahan tiket ' . ticket_number($ticket) . ' berhasil disimpan.'];
        header('Location: ' . '/tickets/detail.php?id=' . $ticketId);
        exit;
    }
}

$stmt = db()->prepare('SELECT id, name, is_active FROM categories WHERE is_active = 1 OR id = ? ORDER BY name');
$stmt->execute([$ticket['category_id']]);
$categories  = $stmt->fetchAll();
$formAction  = '/tickets/edit.php?id=' . $ticketId;
$submitLabel = 'Simpan perubahan';
$submitIcon  = 'check-white-18';
$cancelUrl   = '/tickets/detail.php?id=' . $ticketId;
$footerNote  = 'Terakhir diperbarui ' . format_datetime($ticket['updated_at']);

$pageTitle = 'Edit tiket';
$crumb     = 'Edit ' . ticket_number($ticket);
$activeNav = 'tickets';
require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-intro">
        <h1 class="page-title">Edit tiket</h1>
        <p class="page-subtitle">Perbarui informasi <?= e(ticket_number($ticket)) ?> agar tim IT dapat menangani kendala dengan tepat.</p>
    </div>
</section>

<div class="row">
    <?php require __DIR__ . '/../includes/ticket-form.php'; ?>

    <aside class="col col-300">
        <section class="panel">
            <h2 class="panel-title">Tiket yang diedit</h2>
            <a class="meta-strong" href="/tickets/detail.php?id=<?= e($ticketId) ?>"><?= e(ticket_number($ticket)) ?></a>
            <?= status_badge($ticket['status']) ?>
            <hr class="divider">
            <p class="meta-label">Pemilik tiket</p>
            <div class="person">
                <?= avatar_html($ticket['owner_photo'], $ticket['owner_name'], 36) ?>
                <span class="person-name"><?= e($ticket['owner_name']) ?></span>
            </div>
            <p class="meta-label">Dibuat <?= e(format_datetime($ticket['created_at'])) ?> WIB</p>
        </section>

        <?php require __DIR__ . '/../includes/ticket-guide.php'; ?>

        <?= message_box('blue', 'Perubahan tercatat', 'Perubahan informasi tiket akan ditambahkan ke riwayat.') ?>
    </aside>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
