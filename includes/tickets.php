<?php

declare(strict_types=1);

const TICKET_STATUSES = [
    'open'        => 'Terbuka',
    'in_progress' => 'Diproses',
    'waiting'     => 'Menunggu',
    'resolved'    => 'Selesai',
    'closed'      => 'Ditutup',
];
const STATUS_TONES = [
    'open' => 'gray', 'in_progress' => 'blue', 'waiting' => 'amber', 'resolved' => 'green', 'closed' => 'gray',
];
const ACTIVE_STATUSES = ['open', 'in_progress', 'waiting'];
const DONE_STATUSES   = ['resolved', 'closed'];

const TICKET_PRIORITIES = [
    'high'   => 'Tinggi',
    'medium' => 'Sedang',
    'low'    => 'Rendah',
];
const PRIORITY_TONES = ['high' => 'red', 'medium' => 'amber', 'low' => 'green'];
const PRIORITY_SLA_HOURS = ['high' => 8, 'medium' => 24, 'low' => 72];

const CATEGORY_ICONS = [
    'wifi'       => 'wifi-blue-18',
    'monitor'    => 'monitor-blue-18',
    'app-window' => 'app-window-blue-18',
    'key-round'  => 'key-round-blue-18',
    'ellipsis'   => 'ellipsis-blue-18',
    'folder'     => 'folder-blue-18',
];

const ATTACHMENT_TYPES = [
    'image/jpeg'      => [['jpg', 'jpeg'], 'JPG'],
    'image/png'       => [['png'], 'PNG'],
    'application/pdf' => [['pdf'], 'PDF'],
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => [['docx'], 'DOCX'],
];
const ATTACHMENT_MAX_BYTES = 10 * 1024 * 1024;
const ATTACHMENT_MAX_FILES = 5;
const ATTACHMENT_DIR       = __DIR__ . '/../storage/attachments';

function ticket_number(array $ticket): string
{
    $year = date('Y', to_timestamp($ticket['created_at'] ?? null) ?? time());

    return sprintf('HD-%s-%04d', $year, (int) $ticket['id']);
}

function status_badge(string $status): string
{
    return badge(TICKET_STATUSES[$status] ?? $status, STATUS_TONES[$status] ?? 'gray');
}

function priority_marker(string $priority): string
{
    return '<span class="priority"><span class="priority-dot priority-' . e(PRIORITY_TONES[$priority] ?? 'gray')
        . '"></span>' . e(TICKET_PRIORITIES[$priority] ?? $priority) . '</span>';
}

function priority_badge(string $priority): string
{
    return badge('Prioritas ' . mb_strtolower(TICKET_PRIORITIES[$priority] ?? $priority), PRIORITY_TONES[$priority] ?? 'gray');
}

function sla_state(array $ticket): array
{
    $due = to_timestamp($ticket['due_at'] ?? null);
    if ($due === null) {
        return ['-', 'gray'];
    }
    $done = to_timestamp($ticket['resolved_at'] ?? null);
    if ($done !== null) {
        return $done <= $due ? ['Selesai tepat waktu', 'green'] : ['Selesai melewati target', 'amber'];
    }

    return time() <= $due ? ['Dalam target layanan', 'green'] : ['Melewati target layanan', 'red'];
}

function find_accessible_ticket(int $id): ?array
{
    $user = current_user();
    if ($user === null) {
        return null;
    }

    $sql = 'SELECT t.*, c.name AS category_name, c.icon AS category_icon,
                   u.name AS owner_name, u.email AS owner_email, u.photo AS owner_photo, u.department AS owner_department,
                   a.name AS assignee_name, a.photo AS assignee_photo, a.job_title AS assignee_title, a.role AS assignee_role
            FROM tickets t
            JOIN categories c ON c.id = t.category_id
            JOIN users u ON u.id = t.user_id
            LEFT JOIN users a ON a.id = t.assigned_to
            WHERE t.id = ?';
    $params = [$id];

    if (!in_array($user['role'], ['admin', 'technician'], true)) {
        $sql .= ' AND t.user_id = ?';
        $params[] = $user['id'];
    }

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $ticket = $stmt->fetch();

    return $ticket ?: null;
}

function validate_ticket_input(?int $currentCategoryId = null): array
{
    $data = [
        'title' => trim($_POST['title'] ?? ''),
        'category_id' => filter_var($_POST['category_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null,
        'priority' => trim($_POST['priority'] ?? ''),
        'description' => trim($_POST['description'] ?? ''),
    ];
    $errors = [];

    if (!(mb_strlen($data['title']) >= 5 && mb_strlen($data['title']) <= 150)) {
        $errors['title'] = 'Judul harus 5–150 karakter.';
    }
    $stmt = db()->prepare('SELECT 1 FROM categories WHERE id = ? AND is_active = 1');
    $stmt->execute([$data['category_id']]);
    $categoryOk = $data['category_id'] !== null && ($stmt->fetchColumn() || $data['category_id'] === $currentCategoryId);
    if (!$categoryOk) {
        $errors['category_id'] = 'Pilih kategori yang valid.';
    }
    if (!array_key_exists($data['priority'], TICKET_PRIORITIES)) {
        $errors['priority'] = 'Pilih prioritas yang valid.';
    }
    if (!(mb_strlen($data['description']) >= 10 && mb_strlen($data['description']) <= 5000)) {
        $errors['description'] = 'Deskripsi harus 10–5000 karakter.';
    }

    return [$data, $errors];
}

function change_ticket_status(array $ticket, string $status, int $actorId): void
{
    if (!array_key_exists($status, TICKET_STATUSES) || $status === $ticket['status']) {
        return;
    }

    $resolvedSql = in_array($status, DONE_STATUSES, true) ? 'COALESCE(resolved_at, NOW())' : 'NULL';
    db()->prepare("UPDATE tickets SET status = ?, resolved_at = {$resolvedSql} WHERE id = ?")
        ->execute([$status, $ticket['id']]);

    if ($status === 'in_progress' && $ticket['assigned_to'] === null && in_array(current_user()['role'], ['admin', 'technician'], true)) {
        assign_ticket($ticket, $actorId, $actorId);
    }

    db()->prepare('INSERT INTO ticket_events (ticket_id, user_id, type, old_value, new_value) VALUES (?, ?, ?, ?, ?)')->execute([(int) $ticket['id'], $actorId, 'status', $ticket['status'], $status]);

    if ((int) $ticket['user_id'] !== $actorId) {
        send_notification((int) $ticket['user_id'], 'notify_status',
            'Status ' . ticket_number($ticket) . ' berubah menjadi ' . TICKET_STATUSES[$status]);
    }
}

function assign_ticket(array $ticket, ?int $assigneeId, int $actorId): void
{
    db()->prepare('UPDATE tickets SET assigned_to = ? WHERE id = ?')->execute([$assigneeId, $ticket['id']]);

    $name = null;
    if ($assigneeId !== null) {
        $stmt = db()->prepare('SELECT name FROM users WHERE id = ?');
        $stmt->execute([$assigneeId]);
        $name = (string) $stmt->fetchColumn();
    }
    db()->prepare('INSERT INTO ticket_events (ticket_id, user_id, type, old_value, new_value) VALUES (?, ?, ?, ?, ?)')->execute([(int) $ticket['id'], $actorId, 'assigned', $ticket['assignee_name'] ?? null, $name]);
}

function describe_event(array $event): string
{
    $actor = $event['actor_name'] ?? 'Sistem';

    return match ($event['type']) {
        'created'  => 'Tiket dibuat oleh ' . $actor,
        'status'   => $actor . ' mengubah status menjadi',
        'assigned' => $event['new_value'] === null
            ? $actor . ' melepas penugasan tiket'
            : ($event['new_value'] === $actor ? $actor . ' mengambil alih tiket' : $actor . ' menugaskan tiket ke ' . $event['new_value']),
        'edited'   => $actor . ' memperbarui ' . ($event['new_value'] ?: 'informasi tiket'),
        default    => $actor . ' membalas tiket',
    };
}

function describe_activity(array $event): string
{
    $number = ticket_number(['id' => $event['ticket_id'], 'created_at' => $event['ticket_created_at']]);

    return match ($event['type']) {
        'created' => 'Membuat tiket ' . mb_strimwidth($event['ticket_title'], 0, 40, '…', 'UTF-8'),
        'status' => match ($event['new_value']) {
            'in_progress' => 'Memproses ' . $number,
            'waiting' => 'Menunggu respons pada ' . $number,
            'resolved' => 'Menyelesaikan ' . $number,
            'closed' => 'Menutup ' . $number,
            default => 'Membuka kembali ' . $number,
        },
        'assigned' => 'Mengatur penugasan ' . $number,
        'edited' => 'Memperbarui ' . $number,
        default => 'Membalas ' . $number,
    };
}

function ticket_filters_from_query(): array
{
    $staff  = in_array(current_user()['role'], ['admin', 'technician'], true);
    $status = trim($_GET['status'] ?? '');
    $prio   = trim($_GET['priority'] ?? '');

    return [
        'scope' => $staff && ($_GET['scope'] ?? '') === 'mine' ? 'mine' : ($staff ? 'all' : 'mine'),
        'status' => array_key_exists($status, TICKET_STATUSES) ? $status : '',
        'priority' => array_key_exists($prio, TICKET_PRIORITIES) ? $prio : '',
        'category' => filter_var($_GET['category'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null,
        'owner' => $staff ? (filter_var($_GET['owner'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null) : null,
        'q' => mb_substr(trim($_GET['q'] ?? ''), 0, 100),
    ];
}

function ticket_filter_sql(array $filters): array
{
    $user = current_user();
    $where = [];
    $params = [];

    if (!in_array($user['role'], ['admin', 'technician'], true) || $filters['scope'] === 'mine') {
        $where[] = 't.user_id = ?';
        $params[] = $user['id'];
    }
    foreach (['status' => 't.status', 'priority' => 't.priority'] as $key => $column) {
        if ($filters[$key] !== '') {
            $where[] = "{$column} = ?";
            $params[] = $filters[$key];
        }
    }
    if ($filters['category'] !== null) {
        $where[] = 't.category_id = ?';
        $params[] = $filters['category'];
    }
    if ($filters['owner'] !== null) {
        $where[] = 't.user_id = ?';
        $params[] = $filters['owner'];
    }
    if ($filters['q'] !== '') {
        $search = ['t.title LIKE ?', 'u.name LIKE ?'];
        $params[] = '%' . addcslashes($filters['q'], '%_\\') . '%';
        $params[] = '%' . addcslashes($filters['q'], '%_\\') . '%';
        if (preg_match('/^(?:HD-\d{4}-)?#?0*(\d{1,9})$/i', $filters['q'], $m) === 1 && (int) $m[1] > 0) {
            $search[] = 't.id = ?';
            $params[] = (int) $m[1];
        }
        $where[] = '(' . implode(' OR ', $search) . ')';
    }

    return [$where ? ' WHERE ' . implode(' AND ', $where) : '', $params];
}

function uploaded_files(string $field): array
{
    $raw = $_FILES[$field] ?? null;
    if (!is_array($raw) || !isset($raw['error'])) {
        return [];
    }
    if (!is_array($raw['error'])) {
        $raw = array_map(static fn ($v) => [$v], $raw);
    }

    $files = [];
    foreach ($raw['error'] as $i => $error) {
        if (is_array($error) || $error === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $files[] = [
            'name'  => (string) ($raw['name'][$i] ?? ''),
            'tmp_name' => (string) ($raw['tmp_name'][$i] ?? ''),
            'size' => (int) ($raw['size'][$i] ?? 0),
            'error' => (int) $error,
        ];
    }

    return $files;
}

function validate_attachment(array $file): array
{
    $label = '"' . mb_strimwidth($file['name'], 0, 60, '…', 'UTF-8') . '"';

    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
        return [null, $label . ' melebihi 10 MB.'];
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return [null, $label . ' gagal diunggah.'];
    }
    if ($file['size'] <= 0 || $file['size'] > ATTACHMENT_MAX_BYTES) {
        return [null, $label . ' melebihi 10 MB.'];
    }

    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

    if ($ext === 'docx' && in_array($mime, ['application/zip', 'application/octet-stream'], true) && is_docx($file['tmp_name'])) {
        $mime = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
    }

    if (!isset(ATTACHMENT_TYPES[$mime])) {
        return [null, $label . ' bukan JPG, PNG, PDF, atau DOCX.'];
    }
    if (!in_array($ext, ATTACHMENT_TYPES[$mime][0], true)) {
        return [null, $label . ': ekstensi berkas tidak sesuai dengan isinya.'];
    }

    return [$mime, null];
}

function is_docx(string $path): bool
{
    $head = (string) file_get_contents($path, false, null, 0, 4);
    if ($head !== "PK\x03\x04") {
        return false;
    }
    $content = (string) file_get_contents($path, false, null, 0, 2 * 1024 * 1024);

    return str_contains($content, '[Content_Types].xml') && str_contains($content, 'word/document.xml');
}

function clean_filename(string $name): string
{
    $name = basename(str_replace('\\', '/', $name));
    $name = preg_replace('/[\x00-\x1F\x7F]+/u', '', $name) ?? '';
    $name = trim($name);

    return $name === '' ? 'lampiran' : mb_substr($name, 0, 200, 'UTF-8');
}

function validate_attachments(array $files, int $existingCount = 0): array
{
    if (!$files) {
        return [[], []];
    }
    if (count($files) + $existingCount > ATTACHMENT_MAX_FILES) {
        return [[], ['Maksimal ' . ATTACHMENT_MAX_FILES . ' lampiran.']];
    }

    $valid  = [];
    $errors = [];
    foreach ($files as $file) {
        [$mime, $error] = validate_attachment($file);
        if ($error !== null) {
            $errors[] = $error;
        } else {
            $valid[] = $file + ['mime' => $mime];
        }
    }

    return $errors ? [[], $errors] : [$valid, []];
}

function save_attachments(array $valid, int $ticketId, ?int $messageId, int $userId): void
{
    $insert = db()->prepare(
        'INSERT INTO attachments (ticket_id, message_id, user_id, original_name, stored_name, mime_type, size_bytes)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $saved = [];
    try {
        foreach ($valid as $file) {
            $stored = bin2hex(random_bytes(16));
            if (!move_uploaded_file($file['tmp_name'], ATTACHMENT_DIR . '/' . $stored)) {
                throw new RuntimeException('Failed to move uploaded attachment');
            }
            $saved[] = $stored;
            $insert->execute([$ticketId, $messageId, $userId, clean_filename($file['name']), $stored, $file['mime'], $file['size']]);
        }
    } catch (Throwable $e) {
        array_map('delete_attachment_file', $saved);
        throw $e;
    }
}

function delete_attachments(int $ticketId, array $ids): int
{
    if (!$ids) {
        return 0;
    }
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = db()->prepare("SELECT id, stored_name FROM attachments WHERE ticket_id = ? AND id IN ({$placeholders})");
    $stmt->execute([$ticketId, ...$ids]);
    $rows = $stmt->fetchAll();

    foreach ($rows as $row) {
        db()->prepare('DELETE FROM attachments WHERE id = ?')->execute([$row['id']]);
        delete_attachment_file($row['stored_name']);
    }

    return count($rows);
}

function delete_attachment_file(string $stored): void
{
    if (preg_match('/^[a-f0-9]{32}$/', $stored) === 1 && is_file(ATTACHMENT_DIR . '/' . $stored)) {
        unlink(ATTACHMENT_DIR . '/' . $stored);
    }
}

