<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = current_user();
if ($user === null) {
    $_SESSION['flash'][] = ['type' => 'warning', 'message' => 'Silakan masuk untuk melanjutkan.'];
    header('Location: /auth/login.php');
    exit;
}

[$whereSql, $params] = ticket_filter_sql(ticket_filters_from_query());

$stmt = db()->prepare(
    'SELECT t.*, c.name AS category_name, u.name AS owner_name, u.email AS owner_email, u.department AS owner_department,
            a.name AS assignee_name
     FROM tickets t
     JOIN categories c ON c.id = t.category_id
     JOIN users u ON u.id = t.user_id
     LEFT JOIN users a ON a.id = t.assigned_to' . $whereSql . '
     ORDER BY t.id DESC
     LIMIT 5000'
);
$stmt->execute($params);

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="tiket-' . date('Ymd-His') . '.csv"');
header('Cache-Control: private, no-store');

$csvSafe = static function ($value): string {
    $value = (string) $value;

    return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $value : $value;
};

$out = fopen('php://output', 'wb');
fwrite($out, "\xEF\xBB\xBF");

$columns = ['Nomor', 'Judul', 'Kategori', 'Status', 'Prioritas', 'Pemilik', 'Email pemilik', 'Departemen',
            'Ditangani oleh', 'Dibuat', 'Diperbarui', 'Target penyelesaian', 'Selesai'];
fputcsv($out, $columns, ',', '"', '');

while ($row = $stmt->fetch()) {
    fputcsv($out, array_map($csvSafe, [
        ticket_number($row),
        $row['title'],
        $row['category_name'],
        TICKET_STATUSES[$row['status']] ?? $row['status'],
        TICKET_PRIORITIES[$row['priority']] ?? $row['priority'],
        $row['owner_name'],
        $row['owner_email'],
        $row['owner_department'],
        $row['assignee_name'] ?? '',
        format_datetime($row['created_at']),
        format_datetime($row['updated_at']),
        format_datetime($row['due_at']),
        $row['resolved_at'] ? format_datetime($row['resolved_at']) : '',
    ]), ',', '"', '');
}
fclose($out);
