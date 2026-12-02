<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = current_user();
if ($user === null) {
    $_SESSION['flash'][] = ['type' => 'warning', 'message' => 'Silakan masuk untuk melanjutkan.'];
    header('Location: /auth/login.php');
    exit;
}
if ($user['role'] !== 'admin') {
    abort(403);
}

$search = mb_substr(trim($_GET['q'] ?? ''), 0, 100);
$editId = filter_var($_GET['edit'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
$errors = [];
$form   = ['name' => '', 'description' => '', 'is_active' => '1'];

$back = static fn (array $extra = []): string => rtrim('/admin/categories.php?' . http_build_query(array_filter(['q' => $search] + $extra)), '?');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim($_POST['action'] ?? '');
    $id     = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;

    $exists = false;
    if ($id !== null) {
        $stmt = db()->prepare('SELECT 1 FROM categories WHERE id = ?');
        $stmt->execute([$id]);
        $exists = (bool) $stmt->fetchColumn();
    }

    if ($action === 'save') {
        $form = [
            'name'        => trim($_POST['name'] ?? ''),
            'description' => trim($_POST['description'] ?? ''),
            'is_active'   => ($_POST['is_active'] ?? '') === '0' ? '0' : '1',
        ];
        if (!(mb_strlen($form['name']) >= 2 && mb_strlen($form['name']) <= 50)) {
            $errors['name'] = 'Nama kategori harus 2–50 karakter.';
        }
        if (mb_strlen($form['description'], 'UTF-8') > 255) {
            $errors['description'] = 'Deskripsi maksimal 255 karakter.';
        }
        if ($id !== null && !$exists) {
            abort(404);
        }

        if (!$errors) {
            try {
                if ($id === null) {
                    db()->prepare('INSERT INTO categories (name, description, is_active) VALUES (?, ?, ?)')
                        ->execute([$form['name'], $form['description'] ?: null, (int) $form['is_active']]);
                    $_SESSION['flash'][] = ['type' => 'success', 'message' => 'Kategori "' . $form['name'] . '" ditambahkan.'];
                } else {
                    db()->prepare('UPDATE categories SET name = ?, description = ?, is_active = ? WHERE id = ?')
                        ->execute([$form['name'], $form['description'] ?: null, (int) $form['is_active'], $id]);
                    $_SESSION['flash'][] = ['type' => 'success', 'message' => 'Kategori "' . $form['name'] . '" disimpan.'];
                }
                header('Location: ' . $back());
                exit;
            } catch (PDOException $e) {
                if ($e->getCode() !== '23000') {
                    throw $e;
                }
                $errors['name'] = 'Nama kategori sudah dipakai.';
            }
        }
        $editId = $id;
    } elseif ($action === 'toggle' && $exists) {
        db()->prepare('UPDATE categories SET is_active = 1 - is_active WHERE id = ?')->execute([$id]);
        $_SESSION['flash'][] = ['type' => 'success', 'message' => 'Status kategori diperbarui.'];
        header('Location: ' . $back());
        exit;
    } elseif ($action === 'delete' && $exists) {
        $stmt = db()->prepare('SELECT COUNT(*) FROM tickets WHERE category_id = ?');
        $stmt->execute([$id]);
        if ((int) $stmt->fetchColumn() > 0) {
            $_SESSION['flash'][] = ['type' => 'error', 'message' => 'Kategori yang sudah dipakai tiket tidak dapat dihapus. Nonaktifkan saja.'];
        } else {
            try {
                db()->prepare('DELETE FROM categories WHERE id = ?')->execute([$id]);
                $_SESSION['flash'][] = ['type' => 'success', 'message' => 'Kategori dihapus.'];
            } catch (PDOException $e) {
                if ($e->getCode() !== '23000') {
                    throw $e;
                }
                $_SESSION['flash'][] = ['type' => 'error', 'message' => 'Kategori sedang dipakai tiket dan tidak dapat dihapus.'];
            }
        }
        header('Location: ' . $back());
        exit;
    } else {
        abort(400);
    }
}

$sql = 'SELECT c.id, c.name, c.description, c.icon, c.is_active, COUNT(t.id) AS ticket_count
        FROM categories c LEFT JOIN tickets t ON t.category_id = c.id';
$params = [];
if ($search !== '') {
    $sql .= ' WHERE c.name LIKE ? OR c.description LIKE ?';
    $params = ['%' . addcslashes($search, '%_\\') . '%', '%' . addcslashes($search, '%_\\') . '%'];
}
$stmt = db()->prepare($sql . ' GROUP BY c.id, c.name, c.description, c.icon, c.is_active ORDER BY c.is_active DESC, ticket_count DESC, c.name');
$stmt->execute($params);
$categories = $stmt->fetchAll();

$stats = db()->query('SELECT SUM(is_active = 1) AS active, SUM(is_active = 0) AS inactive FROM categories')->fetch();
$totalTickets = (int) db()->query('SELECT COUNT(*) FROM tickets')->fetchColumn();

$editing = null;
if ($editId !== null) {
    $stmt = db()->prepare('SELECT c.*, (SELECT COUNT(*) FROM tickets t WHERE t.category_id = c.id) AS ticket_count FROM categories c WHERE c.id = ?');
    $stmt->execute([$editId]);
    $editing = $stmt->fetch() ?: null;
    if ($editing && !($_SERVER['REQUEST_METHOD'] === 'POST')) {
        $form = ['name' => $editing['name'], 'description' => (string) $editing['description'], 'is_active' => (string) $editing['is_active']];
    }
}

$pageTitle = 'Kelola kategori';
$crumb     = 'Kategori';
$activeNav = 'categories';
require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-intro">
        <p class="eyebrow">ADMINISTRASI</p>
        <h1 class="page-title">Kelola kategori</h1>
        <p class="page-subtitle">Atur pengelompokan tiket agar permintaan diteruskan ke tim yang tepat.</p>
    </div>
    <a class="btn btn-primary" href="<?= e($back()) ?>#editor" data-focus="name"><?= icon('plus-white-18') ?>Tambah kategori</a>
</section>

<section class="metrics">
    <div class="panel metric"><div class="metric-row"><span class="metric-label">Kategori aktif</span><span class="metric-value"><?= e((int) $stats['active']) ?></span></div></div>
    <div class="panel metric"><div class="metric-row"><span class="metric-label">Total tiket</span><span class="metric-value"><?= e($totalTickets) ?></span></div></div>
    <div class="panel metric"><div class="metric-row"><span class="metric-label">Kategori nonaktif</span><span class="metric-value"><?= e((int) $stats['inactive']) ?></span></div></div>
</section>

<div class="row">
    <section class="panel grow">
        <h2 class="panel-title">Daftar kategori</h2>
        <form method="GET" action="/admin/categories.php">
            <label class="search search-sm">
                <?= icon('search-gray-18') ?>
                <span class="visually-hidden">Cari kategori</span>
                <input type="search" name="q" value="<?= e($search) ?>" maxlength="100" placeholder="Cari nama kategori...">
            </label>
        </form>

        <?php if (!$categories): ?>
            <p class="empty">Tidak ada kategori<?= $search !== '' ? ' yang cocok' : '' ?>.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table-compact">
                    <thead>
                        <tr>
                            <th>NAMA &amp; DESKRIPSI</th>
                            <th class="w-50">TIKET</th>
                            <th class="w-80">STATUS</th>
                            <th class="w-66">AKSI</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categories as $cat): ?>
                            <?php $active = (int) $cat['is_active'] === 1; ?>
                            <tr<?= $editing && (int) $editing['id'] === (int) $cat['id'] ? ' class="is-selected"' : '' ?>>
                                <td>
                                    <div class="category-cell">
                                        <?= icon(CATEGORY_ICONS[$cat['icon']] ?? CATEGORY_ICONS['folder']) ?>
                                        <div class="cell-title">
                                            <span class="category-name"><?= e($cat['name']) ?></span>
                                            <span class="cell-meta"><?= e($cat['description'] ?: '—') ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td><?= e($cat['ticket_count']) ?></td>
                                <td><?= $active ? badge('Aktif', 'green') : badge('Nonaktif', 'gray') ?></td>
                                <td>
                                    <div class="cell-actions">
                                        <a href="<?= e($back(['edit' => $cat['id']])) ?>#editor" title="Edit kategori" aria-label="Edit <?= e($cat['name']) ?>"><?= icon('pencil-blue-16') ?></a>
                                        <form method="POST" action="<?= e($back()) ?>" data-confirm="<?= $active ? 'Nonaktifkan' : 'Aktifkan' ?> kategori &quot;<?= e($cat['name']) ?>&quot;?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="toggle">
                                            <input type="hidden" name="id" value="<?= e($cat['id']) ?>">
                                            <button type="submit" class="icon-button" title="<?= $active ? 'Arsipkan' : 'Aktifkan' ?>" aria-label="<?= $active ? 'Arsipkan' : 'Aktifkan' ?> <?= e($cat['name']) ?>"><?= icon('archive-gray-16') ?></button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <p class="hint">Menampilkan <?= e(count($categories)) ?> kategori</p>
    </section>

    <aside class="col col-320" id="editor">
        <form method="POST" action="<?= e($back($editing ? ['edit' => $editing['id']] : [])) ?>" class="panel" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <?php if ($editing): ?><input type="hidden" name="id" value="<?= e($editing['id']) ?>"><?php endif; ?>

            <div class="panel-head">
                <h2 class="panel-title"><?= $editing ? 'Edit kategori' : 'Tambah kategori' ?></h2>
                <p class="panel-subtitle"><?= $editing ? 'Kategori yang dipilih: ' . e($editing['name']) : 'Isi detail kategori baru.' ?></p>
            </div>

            <div class="field">
                <label class="label" for="name">Nama kategori *</label>
                <input class="input" type="text" id="name" name="name" maxlength="50" value="<?= e($form['name']) ?>" required>
                <?php if (isset($errors['name'])): ?><p class="field-error"><?= e($errors['name']) ?></p><?php endif; ?>
            </div>
            <div class="field">
                <label class="label" for="description">Deskripsi</label>
                <textarea class="input input-short" id="description" name="description" maxlength="255"><?= e($form['description']) ?></textarea>
                <?php if (isset($errors['description'])): ?><p class="field-error"><?= e($errors['description']) ?></p><?php endif; ?>
            </div>
            <div class="field">
                <label class="label" for="is_active">Status</label>
                <select class="input" id="is_active" name="is_active">
                    <option value="1"<?= $form['is_active'] === '1' ? ' selected' : '' ?>>Aktif</option>
                    <option value="0"<?= $form['is_active'] === '0' ? ' selected' : '' ?>>Nonaktif</option>
                </select>
            </div>
            <hr class="divider">
            <div class="actions">
                <a class="btn btn-secondary" href="<?= e($back()) ?>">Batal</a>
                <button type="submit" class="btn btn-primary"><?= icon('check-white-18') ?>Simpan</button>
            </div>
        </form>

        <?php if ($editing && (int) $editing['ticket_count'] === 0): ?>
            <form method="POST" action="<?= e($back()) ?>" data-confirm="Hapus kategori &quot;<?= e($editing['name']) ?>&quot; secara permanen?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= e($editing['id']) ?>">
                <button type="submit" class="link-button link-danger">Hapus kategori ini</button>
            </form>
        <?php endif; ?>

        <?= message_box('blue', 'Riwayat tiket tetap tersimpan', 'Nonaktifkan kategori yang tidak lagi digunakan. Tiket lama tetap mempertahankan kategorinya.') ?>
    </aside>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
