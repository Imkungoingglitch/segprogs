<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = current_user();
if ($user === null) {
    $_SESSION['flash'][] = ['type' => 'warning', 'message' => 'Silakan masuk untuk melanjutkan.'];
    header('Location: /auth/login.php');
    exit;
}

$errors = [];
$form   = [
    'name'       => $user['name'],
    'phone'      => (string) $user['phone'],
    'department' => $user['department'],
    'job_title'  => (string) $user['job_title'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim($_POST['action'] ?? '');

    if ($action === 'profile') {
        $form = [
            'name'       => trim($_POST['name'] ?? ''),
            'phone'      => trim($_POST['phone'] ?? ''),
            'department' => trim($_POST['department'] ?? ''),
            'job_title'  => trim($_POST['job_title'] ?? ''),
        ];
        if (!(mb_strlen($form['name']) >= 2 && mb_strlen($form['name']) <= 100)) {
            $errors['name'] = 'Nama harus 2–100 karakter.';
        }
        if (!($form['phone'] === '' || preg_match('/^\+?[0-9 ()-]{8,20}$/', $form['phone']) === 1)) {
            $errors['phone'] = 'Nomor telepon tidak valid.';
        }
        if (!in_array($form['department'], DEPARTMENTS, true)) {
            $errors['department'] = 'Pilih departemen.';
        }
        if (mb_strlen($form['job_title'], 'UTF-8') > 100) {
            $errors['job_title'] = 'Jabatan maksimal 100 karakter.';
        }

        if (!$errors) {
            db()->prepare('UPDATE users SET name = ?, phone = ?, department = ?, job_title = ? WHERE id = ?')
                ->execute([$form['name'], $form['phone'] ?: null, $form['department'], $form['job_title'] ?: null, $user['id']]);
            $_SESSION['flash'][] = ['type' => 'success', 'message' => 'Informasi pribadi disimpan.'];
            header('Location: /profile/');
            exit;
        }
    } elseif ($action === 'notifications') {
        db()->prepare('UPDATE users SET notify_status = ?, notify_reply = ? WHERE id = ?')
            ->execute([($_POST['notify_status'] ?? '') === '1' ? 1 : 0, ($_POST['notify_reply'] ?? '') === '1' ? 1 : 0, $user['id']]);
        $_SESSION['flash'][] = ['type' => 'success', 'message' => 'Preferensi pemberitahuan disimpan.'];
        header('Location: /profile/');
        exit;
    } else {
        abort(400);
    }
}

$stmt = db()->prepare(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(status IN ('open', 'in_progress', 'waiting')), 0) AS active,
            COALESCE(SUM(status IN ('resolved', 'closed')), 0) AS done
     FROM tickets WHERE user_id = ?"
);
$stmt->execute([$user['id']]);
$ticketCounts = $stmt->fetch();

$fieldError = static fn (string $key): string => isset($errors[$key]) ? '<p class="field-error">' . e($errors[$key]) . '</p>' : '';

$pageTitle = 'Profil saya';
$activeNav = 'profile';
require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-intro">
        <h1 class="page-title">Profil saya</h1>
        <p class="page-subtitle">Kelola informasi akun dan preferensi pemberitahuan Anda.</p>
    </div>
</section>

<div class="row">
    <aside class="col col-310">
        <section class="panel">
            <div class="profile-identity">
                <?= avatar_html($user['photo'], $user['name'], 100) ?>
                <p class="profile-name"><?= e($user['name']) ?></p>
                <p class="profile-email"><?= e($user['email']) ?></p>
                <?= badge((USER_ROLES[$user['role']] ?? $user['role']), 'blue') ?>
                <a class="btn btn-secondary" href="/profile/photo.php"><?= icon('camera-gray-18') ?>Ubah foto profil</a>
            </div>
            <hr class="divider">
            <dl class="meta-list">
                <div class="meta-row"><dt>ID karyawan</dt><dd><?= e(sprintf('NS-%04d', $user['id'])) ?></dd></div>
                <div class="meta-row"><dt>Departemen</dt><dd><?= e($user['department']) ?></dd></div>
                <div class="meta-row"><dt>Bergabung</dt><dd><?= e(format_date_long($user['created_at'])) ?></dd></div>
                <div class="meta-row"><dt>Status akun</dt><dd>Aktif</dd></div>
            </dl>
        </section>

        <section class="panel">
            <h2 class="panel-title">Tiket saya</h2>
            <div class="counts">
                <div class="count"><strong><?= e($ticketCounts['total']) ?></strong><span>Total</span></div>
                <div class="count"><strong><?= e($ticketCounts['active']) ?></strong><span>Aktif</span></div>
                <div class="count"><strong><?= e($ticketCounts['done']) ?></strong><span>Selesai</span></div>
            </div>
            <a class="help-link" href="/tickets/<?= in_array($user['role'], ['admin', 'technician'], true) ? '?scope=mine' : '' ?>">Lihat tiket saya →</a>
        </section>
    </aside>

    <div class="stack grow">
        <form method="POST" action="/profile/index.php" class="panel" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="profile">
            <div class="panel-head">
                <h2 class="panel-title">Informasi pribadi</h2>
                <p class="panel-subtitle">Pastikan informasi kontak Anda selalu diperbarui.</p>
            </div>

            <div class="form-grid">
                <div class="field">
                    <label class="label" for="name">Nama lengkap</label>
                    <input class="input" type="text" id="name" name="name" maxlength="100" autocomplete="name" value="<?= e($form['name']) ?>" required>
                    <?= $fieldError('name') ?>
                </div>
                <div class="field">
                    <label class="label" for="phone">Nomor telepon</label>
                    <input class="input" type="tel" id="phone" name="phone" maxlength="20" autocomplete="tel" placeholder="0812 3456 7890" value="<?= e($form['phone']) ?>">
                    <?= $fieldError('phone') ?>
                </div>
            </div>

            <div class="field">
                <label class="label" for="email">Email perusahaan</label>
                <input class="input" type="email" id="email" value="<?= e($user['email']) ?>" disabled>
                <p class="hint">Hubungi administrator untuk mengubah email perusahaan.</p>
            </div>

            <div class="form-grid">
                <div class="field">
                    <label class="label" for="department">Departemen</label>
                    <select class="input" id="department" name="department">
                        <?php foreach (DEPARTMENTS as $department): ?>
                            <option value="<?= e($department) ?>"<?= $form['department'] === $department ? ' selected' : '' ?>><?= e($department) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $fieldError('department') ?>
                </div>
                <div class="field">
                    <label class="label" for="job_title">Jabatan</label>
                    <input class="input" type="text" id="job_title" name="job_title" maxlength="100" autocomplete="organization-title" value="<?= e($form['job_title']) ?>">
                    <?= $fieldError('job_title') ?>
                </div>
            </div>

            <hr class="divider">
            <div class="form-footer">
                <p class="form-note">Terakhir diperbarui <?= e(format_date_short($user['updated_at'])) ?></p>
                <button type="submit" class="btn btn-primary"><?= icon('check-white-18') ?>Simpan perubahan</button>
            </div>
        </form>

        <form method="POST" action="/profile/index.php" class="panel" data-autosubmit>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="notifications">
            <h2 class="panel-title">Preferensi pemberitahuan</h2>
            <?php
            $prefs = [
                ['notify_status', 'Pembaruan tiket', 'Email saat status tiket Anda berubah.'],
                ['notify_reply', 'Balasan baru', 'Email saat ada balasan baru pada tiket Anda.'],
            ];
            foreach ($prefs as [$key, $title, $text]): ?>
                <div class="setting-row">
                    <div>
                        <p class="setting-title" id="<?= e($key) ?>-label"><?= e($title) ?></p>
                        <p class="setting-text"><?= e($text) ?></p>
                    </div>
                    <span class="switch">
                        <input type="checkbox" name="<?= e($key) ?>" value="1" aria-labelledby="<?= e($key) ?>-label"<?= (int) $user[$key] === 1 ? ' checked' : '' ?>>
                        <span></span>
                    </span>
                </div>
            <?php endforeach; ?>
            <noscript><button type="submit" class="btn btn-secondary">Simpan preferensi</button></noscript>
        </form>

        <section class="panel">
            <div class="security-row">
                <?= icon('lock-keyhole-blue-24') ?>
                <div class="security-text">
                    <p class="security-title">Keamanan akun</p>
                    <p class="setting-text">
                        <?= $user['password_changed_at'] ? 'Kata sandi terakhir diubah ' . e(format_date_long($user['password_changed_at'])) . '.' : 'Kata sandi belum pernah diubah.' ?>
                    </p>
                </div>
                <a class="btn btn-secondary" href="/profile/password.php">Ubah kata sandi</a>
            </div>
        </section>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
