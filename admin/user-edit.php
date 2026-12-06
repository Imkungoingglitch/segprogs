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

const INVITE_TTL_MINUTES = 24 * 60;

$id     = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
$target = null;
if ($id !== null) {
    $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([$id]);
    $target = $stmt->fetch() ?: null;
    if ($target === null) {
        abort(404, 'Pengguna tidak ditemukan');
    }
}
$isSelf = $target !== null && (int) $target['id'] === $admin['id'];

$form = [
    'name'       => $target['name'] ?? '',
    'email'      => $target['email'] ?? '',
    'department' => $target['department'] ?? '',
    'job_title'  => $target['job_title'] ?? '',
    'phone'      => $target['phone'] ?? '',
    'role'       => $target['role'] ?? 'user',
    'is_active'  => (string) ($target['is_active'] ?? '1'),
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = [
        'name'       => trim($_POST['name'] ?? ''),
        'email'      => mb_strtolower(trim($_POST['email'] ?? '')),
        'department' => trim($_POST['department'] ?? ''),
        'job_title'  => trim($_POST['job_title'] ?? ''),
        'phone'      => trim($_POST['phone'] ?? ''),
        'role'       => $isSelf ? $target['role'] : trim($_POST['role'] ?? ''),
        'is_active'  => $isSelf ? '1' : (($_POST['is_active'] ?? '1') === '0' ? '0' : '1'),
    ];

    if (!(mb_strlen($form['name']) >= 2 && mb_strlen($form['name']) <= 100)) {
        $errors['name'] = 'Nama harus 2–100 karakter.';
    }
    if (!(filter_var($form['email'], FILTER_VALIDATE_EMAIL) !== false && strlen($form['email']) <= 255)) {
        $errors['email'] = 'Masukkan alamat email yang valid.';
    }
    if (!in_array($form['department'], DEPARTMENTS, true)) {
        $errors['department'] = 'Pilih departemen.';
    }
    if (mb_strlen($form['job_title'], 'UTF-8') > 100) {
        $errors['job_title'] = 'Jabatan maksimal 100 karakter.';
    }
    if (!($form['phone'] === '' || preg_match('/^\+?[0-9 ()-]{8,20}$/', $form['phone']) === 1)) {
        $errors['phone'] = 'Nomor telepon tidak valid.';
    }
    if (!array_key_exists($form['role'], USER_ROLES)) {
        $errors['role'] = 'Pilih peran yang valid.';
    }

    if (!$errors) {
        try {
            $values = [$form['name'], $form['email'], $form['department'], $form['job_title'] ?: null,
                       $form['phone'] ?: null, $form['role'], (int) $form['is_active']];
            if ($target === null) {
                db()->prepare(
                    'INSERT INTO users (name, email, department, job_title, phone, role, is_active, password_hash)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([...$values, password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT)]);
                $newId = (int) db()->lastInsertId();
                create_password_token($newId, INVITE_TTL_MINUTES, 'Account invitation link');
                security_log('user_created', ['target_id' => $newId, 'email' => $form['email'], 'role' => $form['role']]);
                $_SESSION['flash'][] = ['type' => 'success', 'message' => 'Pengguna ' . $form['name'] . ' ditambahkan. Tautan untuk mengatur kata sandi telah dikirim (berlaku 24 jam).'];
            } else {
                db()->prepare(
                    'UPDATE users SET name = ?, email = ?, department = ?, job_title = ?, phone = ?, role = ?, is_active = ? WHERE id = ?'
                )->execute([...$values, $target['id']]);
                security_log('user_updated', [
                    'target_id' => (int) $target['id'],
                    'role'      => [$target['role'], $form['role']],
                    'is_active' => [(int) $target['is_active'], (int) $form['is_active']],
                    'email'     => [$target['email'], $form['email']],
                ]);
                if ((int) $form['is_active'] === 0 || $form['email'] !== $target['email']) {
                    db()->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([$target['id']]);
                }
                $_SESSION['flash'][] = ['type' => 'success', 'message' => 'Data ' . $form['name'] . ' disimpan.'];
            }
            header('Location: /admin/users.php');
            exit;
        } catch (PDOException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }
            $errors['email'] = 'Email ini sudah dipakai akun lain.';
        }
    }
}

$fieldError = static fn (string $key): string => isset($errors[$key]) ? '<p class="field-error">' . e($errors[$key]) . '</p>' : '';

$pageTitle = $target ? 'Edit pengguna' : 'Tambah pengguna';
$crumb     = $pageTitle;
$activeNav = 'users';
require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-intro">
        <p class="eyebrow">ADMINISTRASI</p>
        <h1 class="page-title"><?= e($pageTitle) ?></h1>
        <p class="page-subtitle"><?= $target ? 'Perbarui data, peran, dan status akun ' . e($target['name']) . '.' : 'Pengguna baru akan menerima tautan untuk mengatur kata sandinya sendiri.' ?></p>
    </div>
</section>

<div class="row">
    <form method="POST" action="/admin/user-edit.php<?= $target ? '?id=' . e($target['id']) : '' ?>" class="panel grow" novalidate>
        <?= csrf_field() ?>
        <div class="panel-head">
            <h2 class="panel-title">Informasi akun</h2>
            <p class="panel-subtitle">Kolom bertanda * wajib diisi.</p>
        </div>

        <div class="form-grid">
            <div class="field">
                <label class="label" for="name">Nama lengkap *</label>
                <input class="input" type="text" id="name" name="name" maxlength="100" value="<?= e($form['name']) ?>" required>
                <?= $fieldError('name') ?>
            </div>
            <div class="field">
                <label class="label" for="phone">Nomor telepon</label>
                <input class="input" type="tel" id="phone" name="phone" maxlength="20" value="<?= e($form['phone']) ?>">
                <?= $fieldError('phone') ?>
            </div>
        </div>

        <div class="field">
            <label class="label" for="email">Email perusahaan *</label>
            <input class="input" type="email" id="email" name="email" maxlength="255" value="<?= e($form['email']) ?>" required>
            <?= $fieldError('email') ?>
        </div>

        <div class="form-grid">
            <div class="field">
                <label class="label" for="department">Departemen *</label>
                <select class="input" id="department" name="department" required>
                    <option value="">Pilih departemen</option>
                    <?php foreach (DEPARTMENTS as $department): ?>
                        <option value="<?= e($department) ?>"<?= $form['department'] === $department ? ' selected' : '' ?>><?= e($department) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $fieldError('department') ?>
            </div>
            <div class="field">
                <label class="label" for="job_title">Jabatan</label>
                <input class="input" type="text" id="job_title" name="job_title" maxlength="100" value="<?= e($form['job_title']) ?>">
                <?= $fieldError('job_title') ?>
            </div>
        </div>

        <div class="form-grid">
            <div class="field">
                <label class="label" for="role">Peran *</label>
                <select class="input" id="role" name="role"<?= $isSelf ? ' disabled' : '' ?>>
                    <?php foreach (USER_ROLES as $key => $label): ?>
                        <option value="<?= e($key) ?>"<?= $form['role'] === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $isSelf ? '<p class="hint">Anda tidak dapat mengubah peran Anda sendiri.</p>' : $fieldError('role') ?>
            </div>
            <div class="field">
                <label class="label" for="is_active">Status akun</label>
                <select class="input" id="is_active" name="is_active"<?= $isSelf ? ' disabled' : '' ?>>
                    <option value="1"<?= $form['is_active'] === '1' ? ' selected' : '' ?>>Aktif</option>
                    <option value="0"<?= $form['is_active'] === '0' ? ' selected' : '' ?>>Nonaktif</option>
                </select>
            </div>
        </div>

        <hr class="divider">
        <div class="form-footer">
            <p class="form-note"><?= $target ? 'Terakhir diperbarui ' . e(format_datetime($target['updated_at'])) : 'Tautan undangan berlaku 24 jam.' ?></p>
            <div class="actions">
                <a class="btn btn-secondary" href="/admin/users.php">Batal</a>
                <button type="submit" class="btn btn-primary"><?= icon('check-white-18') ?><?= $target ? 'Simpan perubahan' : 'Tambah pengguna' ?></button>
            </div>
        </div>
    </form>

    <aside class="col col-300">
        <?php if ($target): ?>
            <section class="panel">
                <div class="profile-identity">
                    <?= avatar_html($target['photo'], $target['name'], 100) ?>
                    <p class="profile-name"><?= e($target['name']) ?></p>
                    <p class="profile-email"><?= e($target['email']) ?></p>
                    <?= badge((USER_ROLES[$target['role']] ?? $target['role']), 'blue') ?>
                </div>
                <hr class="divider">
                <dl class="meta-list">
                    <div class="meta-row"><dt>ID karyawan</dt><dd><?= e(sprintf('NS-%04d', (int) $target['id'])) ?></dd></div>
                    <div class="meta-row"><dt>Bergabung</dt><dd><?= e(format_date_long($target['created_at'])) ?></dd></div>
                    <div class="meta-row"><dt>Aktivitas terakhir</dt><dd><?= e($target['last_seen_at'] ? format_datetime($target['last_seen_at']) : 'Belum pernah') ?></dd></div>
                </dl>
            </section>
        <?php endif; ?>
        <?= message_box('blue', 'Akses sesuai peran', 'Administrator mengelola sistem. Teknisi menangani tiket. Karyawan membuat dan memantau tiketnya.') ?>
    </aside>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
