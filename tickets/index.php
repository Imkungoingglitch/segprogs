<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = current_user();
if ($user === null) {
    $_SESSION['flash'][] = ['type' => 'warning', 'message' => 'Silakan masuk untuk melanjutkan.'];
    header('Location: /auth/login.php');
    exit;
}
$staff = in_array($user['role'], ['admin', 'technician'], true);

const TICKETS_PER_PAGE = 10;

$filters = ticket_filters_from_query();
$page    = filter_var($_GET['page'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;

[$whereSql, $params] = ticket_filter_sql($filters);

$stmt = db()->prepare('SELECT COUNT(*) FROM tickets t JOIN users u ON u.id = t.user_id' . $whereSql);
$stmt->execute($params);
$total      = (int) $stmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / TICKETS_PER_PAGE));
$page       = min($page, $totalPages);

$stmt = db()->prepare(
    'SELECT t.id, t.title, t.status, t.priority, t.created_at, t.updated_at,
            c.name AS category_name, u.name AS owner_name, u.photo AS owner_photo
     FROM tickets t
     JOIN categories c ON c.id = t.category_id
     JOIN users u ON u.id = t.user_id' . $whereSql . '
     ORDER BY t.updated_at DESC, t.id DESC
     LIMIT ? OFFSET ?'
);
$position = 1;
foreach ([...$params, TICKETS_PER_PAGE, ($page - 1) * TICKETS_PER_PAGE] as $value) {
    $stmt->bindValue($position++, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$stmt->execute();
$tickets = $stmt->fetchAll();

$countAll  = $staff ? (int) db()->query('SELECT COUNT(*) FROM tickets')->fetchColumn() : 0;
$stmt = db()->prepare('SELECT COUNT(*) FROM tickets WHERE user_id = ?');
$stmt->execute([$user['id']]);
$countMine = (int) $stmt->fetchColumn();

$categories = db()->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
$owners = $staff
    ? db()->query('SELECT DISTINCT u.id, u.name FROM users u JOIN tickets t ON t.user_id = u.id ORDER BY u.name')->fetchAll()
    : [];

$queryParams = [
    'scope'    => $staff && $filters['scope'] === 'mine' ? 'mine' : '',
    'status'   => $filters['status'],
    'category' => $filters['category'],
    'priority' => $filters['priority'],
    'owner'    => $filters['owner'],
    'q'        => $filters['q'],
];
$hasFilter = $filters['status'] !== '' || $filters['priority'] !== '' || $filters['category'] !== null
    || $filters['owner'] !== null || $filters['q'] !== '';

$pageNumbers = static function (int $current, int $last): array {
    $pages = array_unique(array_filter(
        [1, 2, 3, $current - 1, $current, $current + 1, $last],
        static fn ($p) => $p >= 1 && $p <= $last
    ));
    sort($pages);
    $result = [];
    $prev = 0;
    foreach ($pages as $p) {
        if ($p - $prev > 1) {
            $result[] = '…';
        }
        $result[] = $p;
        $prev = $p;
    }

    return $result;
};

$pageTitle = 'Daftar tiket';
$activeNav = 'tickets';
require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-intro">
        <h1 class="page-title">Daftar tiket</h1>
        <p class="page-subtitle"><?= $staff ? 'Temukan, pantau, dan kelola semua permintaan bantuan IT.' : 'Pantau semua permintaan bantuan IT yang Anda ajukan.' ?></p>
    </div>
    <a class="btn btn-primary" href="/tickets/create.php"><?= icon('plus-white-18') ?>Buat tiket</a>
</section>

<section class="panel">
    <nav class="tabs" aria-label="Kepemilikan tiket">
        <?php if ($staff): ?>
            <a class="tab<?= $filters['scope'] === 'all' ? ' is-active' : '' ?>" href="/tickets/">Semua Tiket <small><?= e($countAll) ?></small></a>
        <?php endif; ?>
        <a class="tab<?= $filters['scope'] === 'mine' ? ' is-active' : '' ?>" href="/tickets/<?= $staff ? '?scope=mine' : '' ?>">Tiket Saya <small><?= e($countMine) ?></small></a>
    </nav>

    <form method="GET" action="/tickets/index.php" class="form" data-autosubmit>
        <?php if ($queryParams['scope'] !== ''): ?><input type="hidden" name="scope" value="mine"><?php endif; ?>
        <label class="search">
            <?= icon('search-gray-18') ?>
            <span class="visually-hidden">Cari tiket</span>
            <input type="search" name="q" value="<?= e($filters['q']) ?>" maxlength="100"
                   placeholder="<?= $staff ? 'Cari nomor tiket, judul, atau nama pemilik...' : 'Cari nomor atau judul tiket...' ?>">
        </label>

        <div class="filters">
            <div class="field">
                <label class="label" for="f-status">Status</label>
                <select class="input" id="f-status" name="status">
                    <option value="">Semua status</option>
                    <?php foreach (TICKET_STATUSES as $value => $label): ?>
                        <option value="<?= e($value) ?>"<?= $filters['status'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label class="label" for="f-category">Kategori</label>
                <select class="input" id="f-category" name="category">
                    <option value="">Semua kategori</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= e($cat['id']) ?>"<?= $filters['category'] === (int) $cat['id'] ? ' selected' : '' ?>><?= e($cat['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label class="label" for="f-priority">Prioritas</label>
                <select class="input" id="f-priority" name="priority">
                    <option value="">Semua prioritas</option>
                    <?php foreach (TICKET_PRIORITIES as $value => $label): ?>
                        <option value="<?= e($value) ?>"<?= $filters['priority'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($staff): ?>
                <div class="field">
                    <label class="label" for="f-owner">Pemilik</label>
                    <select class="input" id="f-owner" name="owner">
                        <option value="">Semua pemilik</option>
                        <?php foreach ($owners as $owner): ?>
                            <option value="<?= e($owner['id']) ?>"<?= $filters['owner'] === (int) $owner['id'] ? ' selected' : '' ?>><?= e($owner['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <noscript><button type="submit" class="btn btn-secondary">Terapkan</button></noscript>
        </div>
    </form>

    <div class="filter-summary">
        <span>Menampilkan <?= e(count($tickets)) ?> dari <?= e($total) ?> tiket</span>
        <div class="filter-options">
            <?php if ($hasFilter): ?>
                <a href="<?= e(rtrim('/tickets/?' . http_build_query(array_filter(['scope' => $queryParams['scope']])), '?')) ?>">Reset filter</a>
            <?php endif; ?>
            <a class="btn btn-secondary" href="<?= e(rtrim('/tickets/export.php?' . http_build_query(array_filter($queryParams)), '?')) ?>"><?= icon('download-gray-18') ?>Ekspor</a>
        </div>
    </div>

    <?php if (!$tickets): ?>
        <p class="empty"><?= $hasFilter ? 'Tidak ada tiket yang cocok dengan filter.' : 'Belum ada tiket.' ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>TIKET</th>
                        <th class="w-140">STATUS</th>
                        <th class="w-90">PRIORITAS</th>
                        <?php if ($staff): ?><th class="w-148">PEMILIK</th><?php endif; ?>
                        <th class="w-115">DIPERBARUI</th>
                        <th class="w-20"><span class="visually-hidden">Aksi</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tickets as $ticket): ?>
                        <tr>
                            <td>
                                <div class="cell-title">
                                    <a href="/tickets/detail.php?id=<?= e($ticket['id']) ?>"><?= e($ticket['title']) ?></a>
                                    <span class="cell-meta"><?= e(ticket_number($ticket)) ?> · <?= e($ticket['category_name']) ?></span>
                                </div>
                            </td>
                            <td><?= status_badge($ticket['status']) ?></td>
                            <td><?= priority_marker($ticket['priority']) ?></td>
                            <?php if ($staff): ?>
                                <td><span class="person"><?= avatar_html($ticket['owner_photo'], $ticket['owner_name'], 28) ?><span><?= e($ticket['owner_name']) ?></span></span></td>
                            <?php endif; ?>
                            <td class="cell-muted"><?= e(format_day_time($ticket['updated_at'])) ?></td>
                            <td><a class="row-link" href="/tickets/detail.php?id=<?= e($ticket['id']) ?>" aria-label="Buka tiket"><?= icon('chevron-right-gray-20') ?></a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="table-footer">
            <span><?= e(TICKETS_PER_PAGE) ?> tiket per halaman</span>
            <?php if ($totalPages > 1): ?>
                <nav class="pager" aria-label="Halaman">
                    <?php if ($page > 1): ?>
                        <a class="pager-arrow" href="<?= e(rtrim('/tickets/?' . http_build_query(array_filter($queryParams + ['page' => $page - 1])), '?')) ?>" aria-label="Sebelumnya"><?= icon('chevron-left-gray-16') ?></a>
                    <?php endif; ?>
                    <?php foreach ($pageNumbers($page, $totalPages) as $number): ?>
                        <?php if ($number === '…'): ?>
                            <span>…</span>
                        <?php elseif ($number === $page): ?>
                            <span class="is-current" aria-current="page"><?= e($number) ?></span>
                        <?php else: ?>
                            <a href="<?= e(rtrim('/tickets/?' . http_build_query(array_filter($queryParams + ['page' => $number])), '?')) ?>"><?= e($number) ?></a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    <?php if ($page < $totalPages): ?>
                        <a class="pager-arrow" href="<?= e(rtrim('/tickets/?' . http_build_query(array_filter($queryParams + ['page' => $page + 1])), '?')) ?>" aria-label="Berikutnya"><?= icon('chevron-right-gray-16') ?></a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
