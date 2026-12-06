<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$admin = current_user();
if ($admin === null) {
    $_SESSION['flash'][] = ['type' => 'warning', 'message' => 'Silakan masuk untuk melanjutkan.'];
    header('Location: /auth/login.php');
    exit;
}
if ($admin['role'] !== 'admin') {
    abort(403);
}

const USERS_PER_PAGE = 10;

$search = mb_substr(trim($_GET['q'] ?? ''), 0, 100);
$role   = trim($_GET['role'] ?? '');
$role   = array_key_exists($role, USER_ROLES) ? $role : '';
$status = trim($_GET['status'] ?? '');
$status = in_array($status, ['active', 'inactive'], true) ? $status : '';
$page   = filter_var($_GET['page'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
$filterQuery = ['q' => $search, 'role' => $role, 'status' => $status];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    if (($_POST['action'] ?? '') !== 'toggle_active' || $id === null) {
        abort(400);
    }

    $stmt = db()->prepare('SELECT id, name, is_active FROM users WHERE id = ?');
    $stmt->execute([$id]);
    $target = $stmt->fetch();

    if (!$target) {
        $_SESSION['flash'][] = ['type' => 'error', 'message' => 'Pengguna tidak ditemukan.'];
    } elseif ((int) $target['id'] === $admin['id']) {
        $_SESSION['flash'][] = ['type' => 'error', 'message' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.'];
    } else {
        $newStatus = (int) $target['is_active'] === 1 ? 0 : 1;
        db()->prepare('UPDATE users SET is_active = ? WHERE id = ?')->execute([$newStatus, $target['id']]);
        security_log($newStatus ? 'user_activated' : 'user_deactivated', ['target_id' => (int) $target['id']]);
        if ($newStatus === 0) {
            db()->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([$target['id']]);
        }
        $_SESSION['flash'][] = ['type' => 'success', 'message' => $target['name'] . ($newStatus ? ' telah diaktifkan.' : ' telah dinonaktifkan.')];
    }
    header('Location: ' . rtrim('/admin/users.php?' . http_build_query(array_filter($filterQuery + ['page' => $page > 1 ? $page : null])), '?'));
    exit;
}

$where  = [];
$params = [];
if ($search !== '') {
    $where[]  = '(name LIKE ? OR email LIKE ?)';
    $params[] = '%' . addcslashes($search, '%_\\') . '%';
    $params[] = '%' . addcslashes($search, '%_\\') . '%';
}
if ($role !== '') {
    $where[]  = 'role = ?';
    $params[] = $role;
}
if ($status !== '') {
    $where[]  = 'is_active = ?';
    $params[] = $status === 'active' ? 1 : 0;
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$stmt = db()->prepare('SELECT COUNT(*) FROM users' . $whereSql);
$stmt->execute($params);
$total      = (int) $stmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / USERS_PER_PAGE));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * USERS_PER_PAGE;

$stmt = db()->prepare(
    'SELECT id, name, email, role, department, photo, is_active, last_seen_at FROM users' . $whereSql
    . ' ORDER BY is_active DESC, FIELD(role, \'admin\', \'technician\', \'user\'), name LIMIT ? OFFSET ?'
);
$position = 1;
foreach ([...$params, USERS_PER_PAGE, $offset] as $value) {
    $stmt->bindValue($position++, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$stmt->execute();
$users = $stmt->fetchAll();

$roleCounts = array_fill_keys(array_keys(USER_ROLES), 0);
foreach (db()->query('SELECT role, COUNT(*) AS n FROM users GROUP BY role')->fetchAll() as $row) {
    $roleCounts[$row['role']] = (int) $row['n'];
}

$pageTitle = 'Kelola pengguna';
$crumb     = 'Pengguna';
$activeNav = 'users';
require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-intro">
        <p class="eyebrow">ADMINISTRASI</p>
        <h1 class="page-title">Kelola pengguna</h1>
        <p class="page-subtitle">Kelola akun, peran, dan akses pengguna ke layanan IT perusahaan.</p>
    </div>
    <a class="btn btn-primary" href="/admin/user-edit.php"><?= icon('user-plus-white-18') ?>Tambah pengguna</a>
</section>

<section class="metrics">
    <div class="panel metric"><div class="metric-row"><span class="metric-label">Total pengguna</span><span class="metric-value"><?= e(array_sum($roleCounts)) ?></span></div></div>
    <?php foreach (USER_ROLES as $key => $label): ?>
        <div class="panel metric"><div class="metric-row"><span class="metric-label"><?= e($label) ?></span><span class="metric-value"><?= e($roleCounts[$key]) ?></span></div></div>
    <?php endforeach; ?>
</section>

<section class="panel panel-md">
    <form method="GET" action="/admin/users.php" class="filters" data-autosubmit>
        <label class="search grow">
            <?= icon('search-gray-18') ?>
            <span class="visually-hidden">Cari pengguna</span>
            <input type="search" name="q" value="<?= e($search) ?>" maxlength="100" placeholder="Cari nama atau email pengguna...">
        </label>
        <div class="field filter-200">
            <label class="label" for="f-role">Peran</label>
            <select class="input" id="f-role" name="role">
                <option value="">Semua peran</option>
                <?php foreach (USER_ROLES as $key => $label): ?>
                    <option value="<?= e($key) ?>"<?= $role === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field filter-170">
            <label class="label" for="f-status">Status akun</label>
            <select class="input" id="f-status" name="status">
                <option value="">Semua status</option>
                <option value="active"<?= $status === 'active' ? ' selected' : '' ?>>Aktif</option>
                <option value="inactive"<?= $status === 'inactive' ? ' selected' : '' ?>>Nonaktif</option>
            </select>
        </div>
        <noscript><button type="submit" class="btn btn-secondary">Terapkan</button></noscript>
    </form>

    <?php if (!$users): ?>
        <p class="empty">Tidak ada pengguna yang cocok.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table-compact">
                <thead>
                    <tr>
                        <th>PENGGUNA</th>
                        <th class="w-185">DEPARTEMEN</th>
                        <th class="w-130">PERAN</th>
                        <th class="w-100">STATUS</th>
                        <th class="w-120">AKTIVITAS TERAKHIR</th>
                        <th class="w-54">AKSI</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $row): ?>
                        <?php $isSelf = (int) $row['id'] === $admin['id']; $active = (int) $row['is_active'] === 1; ?>
                        <tr>
                            <td>
                                <div class="person">
                                    <?= avatar_html($row['photo'], $row['name'], 36) ?>
                                    <span class="person-text">
                                        <span class="person-name"><?= e($row['name']) ?><?= $isSelf ? ' (Anda)' : '' ?></span>
                                        <span class="cell-meta"><?= e($row['email']) ?></span>
                                    </span>
                                </div>
                            </td>
                            <td><?= e($row['department']) ?></td>
                            <td class="<?= $row['role'] === 'admin' ? 'role-admin' : '' ?>"><?= e((USER_ROLES[$row['role']] ?? $row['role'])) ?></td>
                            <td><?= $active ? badge('Aktif', 'green') : badge('Nonaktif', 'gray') ?></td>
                            <td class="cell-muted"><?= e($row['last_seen_at'] ? format_day_time($row['last_seen_at']) : 'Belum pernah') ?></td>
                            <td>
                                <div class="cell-actions">
                                    <a href="/admin/user-edit.php?id=<?= e($row['id']) ?>" title="Edit pengguna" aria-label="Edit <?= e($row['name']) ?>"><?= icon('pencil-blue-16') ?></a>
                                    <?php if (!$isSelf): ?>
                                        <details class="row-menu">
                                            <summary aria-label="Aksi lain untuk <?= e($row['name']) ?>"><?= icon('ellipsis-gray-16') ?></summary>
                                            <div class="dropdown">
                                                <form method="POST" action="<?= e(rtrim('/admin/users.php?' . http_build_query(array_filter($filterQuery + ['page' => $page > 1 ? $page : null])), '?')) ?>"
                                                      data-confirm="<?= $active ? 'Nonaktifkan' : 'Aktifkan' ?> akun <?= e($row['name']) ?>?">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="toggle_active">
                                                    <input type="hidden" name="id" value="<?= e($row['id']) ?>">
                                                    <button type="submit"><?= $active ? 'Nonaktifkan akun' : 'Aktifkan akun' ?></button>
                                                </form>
                                            </div>
                                        </details>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <div class="table-footer">
        <span>Menampilkan <?= e($total === 0 ? 0 : $offset + 1) ?>–<?= e($offset + count($users)) ?> dari <?= e($total) ?> pengguna</span>
        <div class="actions">
            <?php if ($page > 1): ?>
                <a class="btn btn-secondary" href="<?= e(rtrim('/admin/users.php?' . http_build_query(array_filter($filterQuery + ['page' => $page - 1])), '?')) ?>">Sebelumnya</a>
            <?php endif; ?>
            <?php if ($page < $totalPages): ?>
                <a class="btn btn-secondary" href="<?= e(rtrim('/admin/users.php?' . http_build_query(array_filter($filterQuery + ['page' => $page + 1])), '?')) ?>">Berikutnya</a>
            <?php endif; ?>
        </div>
    </div>
</section>

<div class="metrics">
    <?= message_box('blue', 'Akses sesuai peran', 'Administrator mengelola sistem. Teknisi menangani tiket. Karyawan membuat dan memantau tiketnya.') ?>
    <?= message_box('blue', 'Nonaktifkan tanpa menghapus riwayat', 'Akun nonaktif tidak dapat masuk. Tiket dan percakapan pengguna tetap tersimpan.') ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
