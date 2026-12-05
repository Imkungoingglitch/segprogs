
<?php
/**
 * HelpDesk+ - My Tickets / All Tickets
 */

ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

start_secure_session();
require_login();

$userId = (int) $_SESSION['user_id'];
$role = $_SESSION['role'] ?? 'user';

$isStaff = in_array($role, ['admin', 'it_staff'], true);

$error = '';
$tickets = [];

try {
    $sql = "
        SELECT
            t.id,
            t.ticket_code,
            t.title,
            t.priority,
            t.status,
            t.created_at,
            c.name AS category_name,
            u.name AS user_name,
            assigned.name AS assigned_name
        FROM tickets t
        LEFT JOIN categories c ON t.category_id = c.id
        LEFT JOIN users u ON t.user_id = u.id
        LEFT JOIN users assigned ON t.assigned_to = assigned.id
    ";

    if ($isStaff) {
        $sql .= " ORDER BY t.created_at DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute();
    } else {
        $sql .= " WHERE t.user_id = ? ORDER BY t.created_at DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$userId]);
    }

    $tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log($e->getMessage());
    $error = 'Gagal mengambil data tiket.';
}

function e($value) {
    return htmlspecialchars((string) ($value ?? '-'), ENT_QUOTES, 'UTF-8');
}

function statusClass($status) {
    return match ($status) {
        'Open' => 'open',
        'In Progress' => 'progress',
        'Waiting' => 'waiting',
        'Resolved' => 'resolved',
        default => 'default'
    };
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Tickets | HelpDesk+</title>

    <link rel="stylesheet" href="../assets/css/auth.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #f5f7fb;
            font-family: Inter, Arial, sans-serif;
            color: #192b4d;
        }

        .topbar {
            background: #1b2e55;
            color: white;
            padding: 20px 6%;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .brand {
            font-size: 25px;
            font-weight: 600;
        }

        .topbar a {
            color: white;
            text-decoration: none;
            margin-left: 20px;
        }

        .container {
            max-width: 1200px;
            margin: 45px auto;
            padding: 0 25px;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 30px;
        }

        .page-header h1 {
            margin: 0 0 8px;
            font-size: 28px;
        }

        .page-header p {
            color: #718096;
            margin: 0;
        }

        .btn-create {
            background: #3458a5;
            color: white;
            padding: 12px 20px;
            border-radius: 8px;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
        }

        .ticket-card {
            background: white;
            border-radius: 12px;
            padding: 25px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.04);
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 750px;
        }

        th, td {
            padding: 16px 12px;
            text-align: left;
            border-bottom: 1px solid #edf0f5;
            font-size: 13px;
        }

        th {
            color: #718096;
            font-weight: 600;
            background: #fafbfe;
        }

        td {
            color: #344563;
        }

        .ticket-code {
            color: #3458a5;
            font-weight: 600;
        }

        .badge {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }

        .open {
            background: #e8f0ff;
            color: #3458a5;
        }

        .progress {
            background: #fff2d8;
            color: #a66b00;
        }

        .waiting {
            background: #f0eaff;
            color: #7043a5;
        }

        .resolved {
            background: #e2f7eb;
            color: #16834b;
        }

        .default {
            background: #edf0f5;
            color: #555;
        }

        .priority {
            font-weight: 600;
        }

        .high {
            color: #d64545;
        }

        .medium {
            color: #bd8500;
        }

        .low {
            color: #16834b;
        }

        .view-link {
            color: #3458a5;
            text-decoration: none;
            font-weight: 600;
        }

        .empty-state {
            text-align: center;
            padding: 45px 15px;
            color: #718096;
        }

        .alert-error {
            background: #ffeded;
            color: #b91c1c;
            padding: 14px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        @media (max-width: 650px) {
            .page-header {
                align-items: flex-start;
                flex-direction: column;
            }
        }
    </style>
</head>

<body>

<header class="topbar">
    <div class="brand">🎧 HelpDesk+</div>

    <nav>
        <a href="index.php">Tickets</a>
        <a href="../profile/index.php">Profile</a>
        <a href="../auth/logout.php">Logout</a>
    </nav>
</header>

<main class="container">

    <div class="page-header">
        <div>
            <h1><?= $isStaff ? 'All Tickets' : 'My Tickets' ?></h1>
            <p>
                <?= $isStaff
                    ? 'Kelola dan pantau semua laporan pengguna.'
                    : 'Pantau laporan dan status tiket bantuan IT kamu.' ?>
            </p>
        </div>

        <a href="create.php" class="btn-create">
            + Create Ticket
        </a>
    </div>

    <?php if ($error): ?>
        <div class="alert-error">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <section class="ticket-card">

        <?php if (empty($tickets)): ?>

            <div class="empty-state">
                <h3>Belum ada tiket</h3>
                <p>
                    Tiket yang kamu buat akan muncul di halaman ini.
                </p>
            </div>

        <?php else: ?>

            <table>
                <thead>
                    <tr>
                        <th>Ticket ID</th>
                        <?php if ($isStaff): ?>
                            <th>Requester</th>
                        <?php endif; ?>
                        <th>Title</th>
                        <th>Category</th>
                        <th>Priority</th>
                        <th>Status</th>
                        <th>Created</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($tickets as $ticket): ?>

                        <tr>
                            <td class="ticket-code">
                                <?= e($ticket['ticket_code']) ?>
                            </td>

                            <?php if ($isStaff): ?>
                                <td>
                                    <?= e($ticket['user_name']) ?>
                                </td>
                            <?php endif; ?>

                            <td>
                                <?= e($ticket['title']) ?>
                            </td>

                            <td>
                                <?= e($ticket['category_name']) ?>
                            </td>

                            <td>
                                <span class="priority <?= strtolower(e($ticket['priority'])) ?>">
                                    <?= e($ticket['priority']) ?>
                                </span>
                            </td>

                            <td>
                                <span class="badge <?= statusClass($ticket['status']) ?>">
                                    <?= e($ticket['status']) ?>
                                </span>
                            </td>

                            <td>
                                <?= e(date('d M Y', strtotime($ticket['created_at']))) ?>
                            </td>

                            <td>
                                <a
                                    href="detail.php?id=<?= (int) $ticket['id'] ?>"
                                    class="view-link"
                                >
                                    View
                                </a>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                </tbody>
            </table>

        <?php endif; ?>

    </section>

</main>

</body>
</html>
