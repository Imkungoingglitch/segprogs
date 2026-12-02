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

$ticketId = (int) $ticket['id'];
$self     = '/tickets/detail.php?id=' . $ticketId;
$errors   = [];
$reply    = '';

$staff      = in_array($user['role'], ['admin', 'technician'], true);
$isOwner    = (int) $ticket['user_id'] === $user['id'];
$isActive   = in_array($ticket['status'], ACTIVE_STATUSES, true);
$canEdit    = $staff || ($isOwner && $isActive);
$canDelete  = $user['role'] === 'admin' || ($isOwner && $ticket['status'] === 'open');
$canReply   = $ticket['status'] !== 'closed' && ($staff || $isOwner);
$canResolve = $isActive && ($staff || $isOwner);
$canReopen  = ($ticket['status'] === 'resolved' && ($staff || $isOwner)) || ($ticket['status'] === 'closed' && $staff);
$staffList  = $staff
    ? db()->query("SELECT id, name, job_title, role FROM users WHERE role IN ('admin', 'technician') AND is_active = 1 ORDER BY name")->fetchAll()
    : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim($_POST['action'] ?? '');

    switch ($action) {
        case 'reply':
            if (!$canReply) {
                abort(403);
            }
            $reply = trim($_POST['body'] ?? '');
            if (!(mb_strlen($reply) >= 1 && mb_strlen($reply) <= 5000)) {
                $errors['body'] = 'Balasan harus 1–5000 karakter.';
            }
            [$validFiles, $fileErrors] = validate_attachments(uploaded_files('reply_attachments'));
            if ($fileErrors) {
                $errors['reply_attachments'] = implode(' ', $fileErrors);
            }
            if ($errors) {
                break;
            }

            $pdo = db();
            $pdo->beginTransaction();
            try {
                $pdo->prepare('INSERT INTO ticket_messages (ticket_id, user_id, body) VALUES (?, ?, ?)')
                    ->execute([$ticketId, $user['id'], $reply]);
                $messageId = (int) $pdo->lastInsertId();
                save_attachments($validFiles, $ticketId, $messageId, $user['id']);
                db()->prepare('INSERT INTO ticket_events (ticket_id, user_id, type, old_value, new_value) VALUES (?, ?, ?, ?, ?)')->execute([$ticketId, $user['id'], 'reply', null, null]);

                if ($staff && !$isOwner) {
                    $pdo->prepare('UPDATE tickets SET first_response_at = COALESCE(first_response_at, NOW()), updated_at = NOW() WHERE id = ?')
                        ->execute([$ticketId]);
                } else {
                    $pdo->prepare('UPDATE tickets SET updated_at = NOW() WHERE id = ?')->execute([$ticketId]);
                }
                if ($isOwner && $ticket['status'] === 'waiting') {
                    change_ticket_status($ticket, 'in_progress', $user['id']);
                }
                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }

            $notifyId = $isOwner ? ($ticket['assigned_to'] !== null ? (int) $ticket['assigned_to'] : null) : (int) $ticket['user_id'];
            if ($notifyId !== null && $notifyId !== $user['id']) {
                send_notification($notifyId, 'notify_reply', 'Balasan baru pada ' . ticket_number($ticket));
            }
            $_SESSION['flash'][] = ['type' => 'success', 'message' => 'Balasan terkirim.'];
            header('Location: ' . $self . '#percakapan');
            exit;

        case 'status':
            if (!$staff) {
                abort(403);
            }
            $status = trim($_POST['status'] ?? '');
            if (!array_key_exists($status, TICKET_STATUSES)) {
                abort(400);
            }
            change_ticket_status($ticket, $status, $user['id']);
            $_SESSION['flash'][] = ['type' => 'success', 'message' => 'Status diperbarui menjadi ' . TICKET_STATUSES[$status] . '.'];
            header('Location: ' . $self);
            exit;

        case 'assign':
            if (!$staff) {
                abort(403);
            }
            $assigneeId = filter_var($_POST['assigned_to'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
            $staffIds   = array_map(static fn ($s) => (int) $s['id'], $staffList);
            if ($assigneeId !== null && !in_array($assigneeId, $staffIds, true)) {
                abort(400);
            }
            if ($assigneeId !== ($ticket['assigned_to'] !== null ? (int) $ticket['assigned_to'] : null)) {
                assign_ticket($ticket, $assigneeId, $user['id']);
                if ($assigneeId !== null && $assigneeId !== $user['id']) {
                    send_notification($assigneeId, 'notify_status', ticket_number($ticket) . ' ditugaskan kepada Anda');
                }
            }
            $_SESSION['flash'][] = ['type' => 'success', 'message' => $assigneeId === null ? 'Penugasan tiket dilepas.' : 'Penanggung jawab tiket diperbarui.'];
            header('Location: ' . $self);
            exit;

        case 'resolve':
            if (!$canResolve) {
                abort(403);
            }
            change_ticket_status($ticket, 'resolved', $user['id']);
            $_SESSION['flash'][] = ['type' => 'success', 'message' => 'Tiket ditandai selesai.'];
            header('Location: ' . $self);
            exit;

        case 'reopen':
            if (!$canReopen) {
                abort(403);
            }
            change_ticket_status($ticket, 'open', $user['id']);
            $_SESSION['flash'][] = ['type' => 'success', 'message' => 'Tiket dibuka kembali.'];
            header('Location: ' . $self);
            exit;

        default:
            abort(400);
    }
}

$stmt = db()->prepare(
    'SELECT id, message_id, original_name, mime_type, size_bytes, created_at FROM attachments WHERE ticket_id = ? ORDER BY id'
);
$stmt->execute([$ticketId]);
$allAttachments = $stmt->fetchAll();
$ticketFiles    = array_filter($allAttachments, static fn ($a) => $a['message_id'] === null);
$messageFiles   = [];
foreach ($allAttachments as $file) {
    if ($file['message_id'] !== null) {
        $messageFiles[(int) $file['message_id']][] = $file;
    }
}

$stmt = db()->prepare(
    'SELECT m.id, m.body, m.created_at, m.user_id, u.name, u.photo, u.role
     FROM ticket_messages m JOIN users u ON u.id = m.user_id
     WHERE m.ticket_id = ? ORDER BY m.created_at, m.id'
);
$stmt->execute([$ticketId]);
$messages = $stmt->fetchAll();

$stmt = db()->prepare(
    "SELECT ev.id, ev.type, ev.old_value, ev.new_value, ev.created_at, u.name AS actor_name
     FROM ticket_events ev LEFT JOIN users u ON u.id = ev.user_id
     WHERE ev.ticket_id = ? AND ev.type <> 'reply' ORDER BY ev.created_at, ev.id"
);
$stmt->execute([$ticketId]);
$events = $stmt->fetchAll();

$timeline = [];
foreach ($events as $event) {
    $timeline[] = ['kind' => 'event', 'at' => $event['created_at'], 'order' => 0, 'data' => $event];
}
foreach ($messages as $message) {
    $timeline[] = ['kind' => 'message', 'at' => $message['created_at'], 'order' => 1, 'data' => $message];
}
usort($timeline, static fn ($a, $b) => [$a['at'], $a['order']] <=> [$b['at'], $b['order']]);

[$slaLabel, $slaTone] = sla_state($ticket);

$fileRow = static function (array $file, bool $compact = false): string {
    $html = '<div class="attachment">' . icon($compact ? 'file-image-blue-18' : 'file-image-blue-24')
        . '<div class="attachment-info"><span class="attachment-name">' . e($file['original_name']) . '</span>'
        . '<span class="attachment-meta">' . e(format_bytes((int) $file['size_bytes'])) . ' · Diunggah '
        . e(format_day_time($file['created_at'])) . '</span></div>'
        . '<a class="btn btn-secondary" href="/tickets/attachment.php?id=' . e($file['id']) . '">' . icon('download-gray-18') . 'Unduh</a></div>';

    return $html;
};

$pageTitle = $ticket['title'];
$crumb     = ticket_number($ticket);
$activeNav = 'tickets';
require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-intro">
        <h1 class="page-title"><?= e($ticket['title']) ?></h1>
        <p class="page-subtitle">
            <?= e(ticket_number($ticket)) ?> · Dibuat oleh <?= e($ticket['owner_name']) ?> pada <?= e(format_datetime_long($ticket['created_at'])) ?>
        </p>
    </div>
    <?php if ($canEdit): ?>
        <a class="btn btn-secondary" href="/tickets/edit.php?id=<?= e($ticketId) ?>"><?= icon('pencil-gray-18') ?>Edit tiket</a>
    <?php endif; ?>
</section>

<div class="row">
    <div class="stack grow">
        <section class="panel">
            <h2 class="panel-title">Deskripsi kendala</h2>
            <div class="prose"><?= paragraphs($ticket['description']) ?></div>
            <?php foreach ($ticketFiles as $file): ?>
                <?= $fileRow($file) ?>
            <?php endforeach; ?>
        </section>

        <section class="panel" id="percakapan">
            <div class="panel-head-row">
                <h2 class="panel-title">Percakapan &amp; riwayat</h2>
                <span class="hint"><?= e(count($messages)) ?> pesan · <?= e(count($events)) ?> aktivitas</span>
            </div>

            <?php foreach ($timeline as $item): ?>
                <?php $row = $item['data']; ?>
                <?php if ($item['kind'] === 'event' && $row['type'] === 'created'): ?>
                    <div class="timeline-system">
                        <?= icon('activity-gray-15') ?>
                        <span><?= e(format_clock($row['created_at'])) ?> · <?= e(describe_event($row)) ?></span>
                    </div>
                <?php elseif ($item['kind'] === 'event'): ?>
                    <div class="timeline-change">
                        <?= icon('refresh-cw-gray-14') ?>
                        <span><?= e(format_clock($row['created_at'])) ?> · <?= e(describe_event($row)) ?></span>
                        <?php if ($row['type'] === 'status'): ?><?= status_badge((string) $row['new_value']) ?><?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="timeline-message">
                        <?= avatar_html($row['photo'], $row['name'], 36) ?>
                        <div class="timeline-message-body">
                            <div class="timeline-sender">
                                <span class="timeline-sender-name">
                                    <?= e($row['name']) ?>
                                    <?php if (in_array($row['role'], ['admin', 'technician'], true) && (int) $row['user_id'] !== (int) $ticket['user_id']): ?>
                                        <?= badge('Tim IT', 'blue') ?>
                                    <?php endif; ?>
                                </span>
                                <span class="timeline-time"><?= e(format_clock($row['created_at'])) ?> WIB</span>
                            </div>
                            <div class="prose prose-sm"><?= paragraphs($row['body']) ?></div>
                            <?php foreach ($messageFiles[(int) $row['id']] ?? [] as $file): ?>
                                <?= $fileRow($file, true) ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>

            <hr class="divider">

            <?php if ($canReply): ?>
                <form method="POST" action="<?= e($self) ?>#percakapan" enctype="multipart/form-data" class="form" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="reply">
                    <div class="field">
                        <label class="label" for="body">Tulis balasan</label>
                        <textarea class="input input-short" id="body" name="body" maxlength="5000" required
                                  placeholder="Tambahkan informasi atau tanggapan Anda..."><?= e($reply) ?></textarea>
                        <?php if (isset($errors['body'])): ?><p class="field-error"><?= e($errors['body']) ?></p><?php endif; ?>
                        <?php if (isset($errors['reply_attachments'])): ?><p class="field-error"><?= e($errors['reply_attachments']) ?></p><?php endif; ?>
                    </div>
                    <div class="reply-bar">
                        <label class="attach-trigger">
                            <?= icon('paperclip-gray-16') ?>
                            <span data-file-label>Lampirkan berkas</span>
                            <input type="file" name="reply_attachments[]" multiple accept=".jpg,.jpeg,.png,.pdf,.docx"
                                   data-file-summary data-max-files="<?= e(ATTACHMENT_MAX_FILES) ?>" data-max-bytes="<?= e(ATTACHMENT_MAX_BYTES) ?>">
                        </label>
                        <button type="submit" class="btn btn-primary"><?= icon('send-white-18') ?>Kirim balasan</button>
                    </div>
                </form>
            <?php else: ?>
                <p class="hint">Tiket ini sudah ditutup. Buat tiket baru jika kendala muncul kembali.</p>
            <?php endif; ?>
        </section>
    </div>

    <aside class="col col-300">
        <section class="panel">
            <h2 class="panel-title">Informasi tiket</h2>

            <?php if ($staff): ?>
                <form method="POST" action="<?= e($self) ?>" class="field" data-autosubmit>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="status">
                    <label class="label" for="status">Status</label>
                    <select class="input" id="status" name="status">
                        <?php foreach (TICKET_STATUSES as $value => $label): ?>
                            <option value="<?= e($value) ?>"<?= $ticket['status'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <noscript><button type="submit" class="btn btn-secondary">Simpan status</button></noscript>
                </form>
            <?php else: ?>
                <div class="field">
                    <span class="label">Status</span>
                    <?= status_badge($ticket['status']) ?>
                </div>
            <?php endif; ?>

            <?= priority_badge($ticket['priority']) ?>
            <hr class="divider">
            <dl class="meta-list">
                <div class="meta-row"><dt>Kategori</dt><dd><?= e($ticket['category_name']) ?></dd></div>
                <div class="meta-row"><dt>Pemilik</dt><dd><?= e($ticket['owner_name']) ?></dd></div>
                <div class="meta-row"><dt>Departemen</dt><dd><?= e($ticket['owner_department']) ?></dd></div>
                <div class="meta-row"><dt>Diperbarui</dt><dd><?= e(format_datetime($ticket['updated_at'])) ?></dd></div>
            </dl>
        </section>

        <section class="panel">
            <h2 class="panel-title">Ditangani oleh</h2>
            <?php if ($ticket['assigned_to'] !== null): ?>
                <div class="person">
                    <?= avatar_html($ticket['assignee_photo'], $ticket['assignee_name'], 36) ?>
                    <span class="person-text">
                        <span class="person-name"><?= e($ticket['assignee_name']) ?></span>
                        <span class="person-meta"><?= e($ticket['assignee_title'] ?: (USER_ROLES[(string) $ticket['assignee_role']] ?? (string) $ticket['assignee_role'])) ?></span>
                    </span>
                </div>
            <?php else: ?>
                <p class="hint">Belum ditugaskan ke tim IT.</p>
            <?php endif; ?>

            <?php if ($staff): ?>
                <form method="POST" action="<?= e($self) ?>" class="field" data-autosubmit>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="assign">
                    <label class="label" for="assigned_to">Tugaskan ke</label>
                    <select class="input" id="assigned_to" name="assigned_to">
                        <option value="">Belum ditugaskan</option>
                        <?php foreach ($staffList as $member): ?>
                            <option value="<?= e($member['id']) ?>"<?= (int) $ticket['assigned_to'] === (int) $member['id'] ? ' selected' : '' ?>>
                                <?= e($member['name']) ?> (<?= e((USER_ROLES[$member['role']] ?? $member['role'])) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <noscript><button type="submit" class="btn btn-secondary">Simpan penugasan</button></noscript>
                </form>
            <?php endif; ?>

            <hr class="divider">
            <p class="meta-label">Target penyelesaian</p>
            <p class="meta-strong"><?= e(format_datetime($ticket['due_at'])) ?> WIB</p>
            <?= badge($slaLabel, $slaTone) ?>
        </section>

        <?php if ($canResolve): ?>
            <form method="POST" action="<?= e($self) ?>" data-confirm="Tandai tiket ini sebagai selesai?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="resolve">
                <button type="submit" class="btn btn-secondary"><?= icon('circle-check-gray-18') ?>Tandai selesai</button>
            </form>
        <?php elseif ($canReopen): ?>
            <form method="POST" action="<?= e($self) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reopen">
                <button type="submit" class="btn btn-secondary"><?= icon('refresh-cw-gray-14') ?>Buka kembali tiket</button>
            </form>
        <?php endif; ?>

        <?php if ($canDelete): ?>
            <form method="POST" action="/tickets/delete.php" data-confirm="Hapus tiket <?= e(ticket_number($ticket)) ?> beserta percakapan dan lampirannya? Tindakan ini tidak dapat dibatalkan.">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= e($ticketId) ?>">
                <button type="submit" class="link-button link-danger">Hapus tiket</button>
            </form>
        <?php endif; ?>
    </aside>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
