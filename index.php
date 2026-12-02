<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = current_user();
if ($user === null) {
    $_SESSION['flash'][] = ['type' => 'warning', 'message' => 'Silakan masuk untuk melanjutkan.'];
    header('Location: /auth/login.php');
    exit;
}
$staff = in_array($user['role'], ['admin', 'technician'], true);

$scope       = $staff ? '1 = 1' : 't.user_id = ?';
$scopeParams = $staff ? [] : [$user['id']];

$query = static function (string $sql, array $params = []) use ($scopeParams): PDOStatement {
    $stmt = db()->prepare($sql);
    $stmt->execute([...$scopeParams, ...$params]);

    return $stmt;
};

$counts = array_fill_keys(array_keys(TICKET_STATUSES), 0);
foreach ($query("SELECT t.status, COUNT(*) AS total FROM tickets t WHERE {$scope} GROUP BY t.status")->fetchAll() as $row) {
    $counts[$row['status']] = (int) $row['total'];
}
$unassigned = (int) $query("SELECT COUNT(*) FROM tickets t WHERE {$scope} AND t.status = 'open' AND t.assigned_to IS NULL")->fetchColumn();
$doneThisMonth = (int) $query(
    "SELECT COUNT(*) FROM tickets t WHERE {$scope} AND t.resolved_at >= DATE_FORMAT(NOW(), '%Y-%m-01')"
)->fetchColumn();
$doneLastMonth = (int) $query(
    "SELECT COUNT(*) FROM tickets t WHERE {$scope}
     AND t.resolved_at >= DATE_FORMAT(NOW() - INTERVAL 1 MONTH, '%Y-%m-01')
     AND t.resolved_at < DATE_FORMAT(NOW(), '%Y-%m-01')"
)->fetchColumn();

if ($doneLastMonth > 0) {
    $change    = (int) round(($doneThisMonth - $doneLastMonth) / $doneLastMonth * 100);
    $doneNote  = ($change >= 0 ? '↑ ' : '↓ ') . abs($change) . '% dari bulan lalu';
    $doneClass = $change >= 0 ? 'is-green' : 'is-amber';
} else {
    $doneNote  = 'Belum ada data bulan lalu';
    $doneClass = 'is-green';
}

$cards = [
    ['Tiket terbuka', $counts['open'], 'tickets-blue-18',
        $staff ? ($unassigned > 0 ? $unassigned . ' perlu ditinjau' : 'Semua sudah ditugaskan') : 'Menunggu ditinjau tim IT', ''],
    ['Sedang diproses', $counts['in_progress'], 'loader-circle-blue-18', 'Ditangani oleh tim IT', ''],
    ['Menunggu respons', $counts['waiting'], 'clock-3-amber-18', 'Perlu balasan pengguna', 'is-amber'],
    ['Selesai bulan ini', $doneThisMonth, 'circle-check-green-18', $doneNote, $doneClass],
];

$days = [];
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-{$i} day"));
    $days[$date] = ['in' => 0, 'done' => 0, 'label' => DAYS_SHORT[(int) date('N', strtotime($date))]];
}
$firstDay = array_key_first($days);
foreach ($query("SELECT DATE(t.created_at) AS d, COUNT(*) AS n FROM tickets t WHERE {$scope} AND t.created_at >= ? GROUP BY d", [$firstDay])->fetchAll() as $row) {
    if (isset($days[$row['d']])) {
        $days[$row['d']]['in'] = (int) $row['n'];
    }
}
foreach ($query("SELECT DATE(t.resolved_at) AS d, COUNT(*) AS n FROM tickets t WHERE {$scope} AND t.resolved_at >= ? GROUP BY d", [$firstDay])->fetchAll() as $row) {
    if (isset($days[$row['d']])) {
        $days[$row['d']]['done'] = (int) $row['n'];
    }
}
$maxBar = max(1, ...array_values(array_map(static fn ($d) => max($d['in'], $d['done']), $days)));
$firstTs = strtotime($firstDay);
$rangeLabel = date('n', $firstTs) === date('n')
    ? date('j', $firstTs) . '–' . date('j') . ' ' . MONTHS_SHORT[(int) date('n')] . ' ' . date('Y')
    : date('j', $firstTs) . ' ' . MONTHS_SHORT[(int) date('n', $firstTs)] . ' – ' . date('j') . ' ' . MONTHS_SHORT[(int) date('n')] . ' ' . date('Y');

$perf = $query(
    "SELECT COUNT(*) AS resolved,
            SUM(t.resolved_at <= t.due_at) AS on_time,
            AVG(TIMESTAMPDIFF(SECOND, t.created_at, t.resolved_at)) AS avg_resolution
     FROM tickets t WHERE {$scope} AND t.resolved_at >= NOW() - INTERVAL 30 DAY"
)->fetch();
$avgResponse = $query(
    "SELECT AVG(TIMESTAMPDIFF(SECOND, t.created_at, t.first_response_at)) FROM tickets t
     WHERE {$scope} AND t.first_response_at IS NOT NULL AND t.created_at >= NOW() - INTERVAL 30 DAY"
)->fetchColumn();
$resolvedCount = (int) $perf['resolved'];
$onTimePct     = $resolvedCount > 0 ? (int) round((int) $perf['on_time'] / $resolvedCount * 100) : null;

$recent = $query(
    "SELECT t.id, t.title, t.status, t.priority, t.created_at, t.updated_at, c.name AS category_name
     FROM tickets t JOIN categories c ON c.id = t.category_id
     WHERE {$scope} ORDER BY t.updated_at DESC, t.id DESC LIMIT 4"
)->fetchAll();

$activities = $query(
    "SELECT ev.type, ev.new_value, ev.created_at, ev.ticket_id, t.title AS ticket_title, t.created_at AS ticket_created_at,
            a.name AS actor_name, a.photo AS actor_photo
     FROM ticket_events ev
     JOIN tickets t ON t.id = ev.ticket_id
     LEFT JOIN users a ON a.id = ev.user_id
     WHERE {$scope}
     ORDER BY ev.created_at DESC, ev.id DESC LIMIT 4"
)->fetchAll();

$hour      = (int) date('G');
$hello     = match (true) {
    $hour < 11 => 'Selamat pagi',
    $hour < 15 => 'Selamat siang',
    $hour < 18 => 'Selamat sore',
    default    => 'Selamat malam',
} . ', ' . explode(' ', trim($user['name']))[0];
$pageTitle = 'Dasbor';
$crumb     = $hello;
$activeNav = 'dashboard';
require __DIR__ . '/includes/header.php';
?>

<section class="page-header">
    <div class="page-intro">
        <h1 class="page-title"><?= e($hello) ?></h1>
        <p class="page-subtitle">Berikut ringkasan layanan IT Anda hari ini, <?= e(format_date_long(date('Y-m-d'))) ?>.</p>
    </div>
    <a class="btn btn-primary" href="/tickets/create.php"><?= icon('plus-white-18') ?>Buat tiket</a>
</section>

<section class="metrics" aria-label="Ringkasan tiket">
    <?php foreach ($cards as [$label, $value, $cardIcon, $note, $noteClass]): ?>
        <div class="panel stat">
            <div class="stat-head"><span><?= e($label) ?></span><?= icon($cardIcon) ?></div>
            <p class="stat-value"><?= e($value) ?></p>
            <p class="stat-note <?= e($noteClass) ?>"><?= e($note) ?></p>
        </div>
    <?php endforeach; ?>
</section>

<div class="row">
    <section class="panel grow">
        <div class="panel-head">
            <h2 class="panel-title">Tren tiket</h2>
            <p class="panel-subtitle">Tiket masuk dan selesai dalam 7 hari terakhir</p>
        </div>
        <div class="chart-legend">
            <div class="chart-series">
                <span class="text-blue-series">● Tiket masuk</span>
                <span class="text-green">● Tiket selesai</span>
            </div>
            <span><?= e($rangeLabel) ?></span>
        </div>
        <?php
        $width = 736; $gap = 22; $group = ($width - 6 * $gap) / 7; $barW = 18; $barGap = 5; $maxH = 112;
        $barPath = static function (float $x, float $y, float $w, float $h): string {
            $r = min(4, $h, $w / 2);
            return sprintf('M%.1f %.1fV%.1fQ%.1f %.1f %.1f %.1fH%.1fQ%.1f %.1f %.1f %.1fV%.1fZ',
                $x, $y + $h, $y + $r, $x, $y, $x + $r, $y, $x + $w - $r, $x + $w, $y, $x + $w, $y + $r, $y + $h);
        };
        ?>
        <svg class="chart" viewBox="0 0 <?= $width ?> 145" role="img"
             aria-label="Grafik tiket masuk dan selesai 7 hari terakhir">
            <?php $x = 0; foreach ($days as $day): ?>
                <?php
                $cx   = $x + $group / 2;
                $hIn  = (int) round($day['in'] / $maxBar * $maxH);
                $hOut = (int) round($day['done'] / $maxBar * $maxH);
                ?>
                <g>
                    <title><?= e($day['label'] . ': ' . $day['in'] . ' masuk, ' . $day['done'] . ' selesai') ?></title>
                    <?php if ($hIn > 0): ?><path class="bar-in" d="<?= e($barPath($cx - $barW - $barGap / 2, $maxH - $hIn, $barW, $hIn)) ?>"/><?php endif; ?>
                    <?php if ($hOut > 0): ?><path class="bar-done" d="<?= e($barPath($cx + $barGap / 2, $maxH - $hOut, $barW, $hOut)) ?>"/><?php endif; ?>
                    <text class="chart-label" x="<?= e($cx) ?>" y="138" text-anchor="middle"><?= e($day['label']) ?></text>
                </g>
            <?php $x += $group + $gap; endforeach; ?>
        </svg>
    </section>

    <section class="panel col col-330">
        <h2 class="panel-title">Kinerja layanan</h2>
        <div class="field">
            <div class="kpi-row">
                <p class="kpi-value"><?= $onTimePct === null ? '–' : e($onTimePct) . '%' ?></p>
                <?php if ($onTimePct !== null): ?>
                    <?= $onTimePct >= 90 ? badge('Sesuai target', 'green') : badge('Di bawah target', 'amber') ?>
                <?php endif; ?>
            </div>
            <p class="hint">Tiket diselesaikan tepat waktu<?= $resolvedCount === 0 ? ' (belum ada tiket selesai)' : '' ?></p>
            <progress class="progress" max="100" value="<?= e($onTimePct ?? 0) ?>"><?= e($onTimePct ?? 0) ?>%</progress>
        </div>
        <div class="kpi-pair">
            <div><strong><?= e(format_duration($avgResponse !== null ? (float) $avgResponse : null)) ?></strong><span>Rata-rata respons</span></div>
            <div><strong><?= e(format_duration($perf['avg_resolution'] !== null ? (float) $perf['avg_resolution'] : null)) ?></strong><span>Rata-rata resolusi</span></div>
        </div>
    </section>
</div>

<div class="row">
    <section class="panel panel-sm grow">
        <div class="panel-head-row">
            <h2 class="panel-title">Tiket terbaru</h2>
            <a class="link-button" href="/tickets/"><strong>Lihat semua →</strong></a>
        </div>
        <?php if (!$recent): ?>
            <p class="empty">Belum ada tiket. <a href="/tickets/create.php">Buat tiket pertama Anda</a>.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>TIKET</th>
                            <th class="w-140">STATUS</th>
                            <th class="w-90">PRIORITAS</th>
                            <th class="w-115">DIPERBARUI</th>
                            <th class="w-20"><span class="visually-hidden">Aksi</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent as $ticket): ?>
                            <tr>
                                <td>
                                    <div class="cell-title">
                                        <a href="/tickets/detail.php?id=<?= e($ticket['id']) ?>"><?= e($ticket['title']) ?></a>
                                        <span class="cell-meta"><?= e(ticket_number($ticket)) ?> · <?= e($ticket['category_name']) ?></span>
                                    </div>
                                </td>
                                <td><?= status_badge($ticket['status']) ?></td>
                                <td><?= priority_marker($ticket['priority']) ?></td>
                                <td class="cell-muted"><?= e(format_day_time($ticket['updated_at'])) ?></td>
                                <td><a class="row-link" href="/tickets/detail.php?id=<?= e($ticket['id']) ?>" aria-label="Buka tiket"><?= icon('chevron-right-gray-20') ?></a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="panel col col-330" id="aktivitas">
        <h2 class="panel-title">Aktivitas terbaru</h2>
        <?php if (!$activities): ?>
            <p class="hint">Belum ada aktivitas.</p>
        <?php endif; ?>
        <?php foreach ($activities as $activity): ?>
            <div class="activity">
                <?= avatar_html($activity['actor_photo'], $activity['actor_name'] ?? 'Sistem', 32) ?>
                <div class="activity-body">
                    <p class="activity-name"><?= e($activity['actor_name'] ?? 'Sistem') ?></p>
                    <a class="activity-text" href="/tickets/detail.php?id=<?= e($activity['ticket_id']) ?>"><?= e(describe_activity($activity)) ?></a>
                    <p class="activity-time"><?= e(format_relative($activity['created_at'])) ?></p>
                </div>
            </div>
        <?php endforeach; ?>
    </section>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
