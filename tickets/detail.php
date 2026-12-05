<?php
/**
 * BantuIT - Ticket Detail
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

start_secure_session();
require_login();

// Generate CSRF token for ticket deletion
if (empty($_SESSION['ticket_delete_csrf'])) {
    $_SESSION['ticket_delete_csrf'] = bin2hex(random_bytes(32));
}

$userId = (int) $_SESSION['user_id'];
$role = $_SESSION['role'] ?? 'user';

$isStaff = in_array($role, ['admin', 'it_staff'], true);

$ticketId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$ticketId || $ticketId < 1) {
    header('Location: index.php');
    exit;
}

$error = '';
$ticket = null;

try {
    $sql = "
        SELECT
            t.id,
            t.user_id,
            t.ticket_code,
            t.title,
            t.description,
            t.priority,
            t.status,
            t.created_at,
            t.updated_at,
            c.name AS category_name,
            u.name AS user_name,
            u.email AS user_email,
            assigned.name AS assigned_name
        FROM tickets t
        LEFT JOIN categories c ON t.category_id = c.id
        LEFT JOIN users u ON t.user_id = u.id
        LEFT JOIN users assigned ON t.assigned_to = assigned.id
        WHERE t.id = ?
    ";

    if (!$isStaff) {
        $sql .= " AND t.user_id = ?";
    }

    $stmt = $pdo->prepare($sql);

    if ($isStaff) {
        $stmt->execute([$ticketId]);
    } else {
        $stmt->execute([$ticketId, $userId]);
    }

    $ticket = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$ticket) {
        http_response_code(404);
        $error = 'Tiket tidak ditemukan atau kamu tidak memiliki akses.';
    }

} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    $error = 'Gagal mengambil detail tiket.';
}

function e($value) {
    return htmlspecialchars(
        (string) ($value ?? '-'),
        ENT_QUOTES,
        'UTF-8'
    );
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

function priorityClass($priority) {
    return match (strtolower((string) $priority)) {
        'high' => 'high',
        'medium' => 'medium',
        'low' => 'low',
        default => 'default'
    };
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Ticket Detail | HelpDesk+</title>

    <link rel="stylesheet" href="../assets/css/auth.css">

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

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
            max-width: 950px;
            margin: 45px auto;
            padding: 0 25px;
        }

        .back-link {
            display: inline-block;
            color: #3458a5;
            text-decoration: none;
            margin-bottom: 25px;
            font-size: 14px;
        }

        .page-header {
            margin-bottom: 25px;
        }

        .page-header h1 {
            margin-bottom: 8px;
            font-size: 28px;
        }

        .page-header p {
            color: #718096;
        }

        .ticket-card {
            background: white;
            border-radius: 12px;
            padding: 30px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.04);
        }

        .ticket-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            padding-bottom: 22px;
            border-bottom: 1px solid #edf0f5;
        }

        .ticket-code {
            color: #3458a5;
            font-weight: 700;
            font-size: 14px;
        }

        .ticket-heading h2 {
            font-size: 21px;
            margin: 10px 0 0;
        }

        .ticket-actions {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .btn-edit {
            background: #3458a5;
            color: white;
            padding: 9px 16px;
            border-radius: 7px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            transition: background 0.2s;
        }

        .btn-edit:hover {
            background: #263f7a;
        }

        /* Delete Ticket Button */

        .delete-form {
            margin: 0;
            display: inline-flex;
        }

        .btn-delete {
            background: #dc3545;
            color: white;
            padding: 9px 16px;
            border: none;
            border-radius: 7px;
            font-family: inherit;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s;
        }

        .btn-delete:hover {
            background: #b91c1c;
        }

        .badge {
            display: inline-block;
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 12px;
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

        .high {
            color: #d64545;
        }

        .medium {
            color: #bd8500;
        }

        .low {
            color: #16834b;
        }

        .details-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 25px;
            padding: 25px 0;
        }

        .detail-item label {
            display: block;
            color: #718096;
            font-size: 13px;
            margin-bottom: 8px;
        }

        .detail-item p {
            margin: 0;
            font-weight: 600;
            font-size: 14px;
            overflow-wrap: anywhere;
        }

        .description {
            border-top: 1px solid #edf0f5;
            padding-top: 25px;
        }

        .description h3 {
            font-size: 16px;
            margin-bottom: 12px;
        }

        .description p {
            color: #4a5568;
            line-height: 1.7;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .alert-error {
            background: #ffeded;
            color: #b91c1c;
            padding: 16px;
            border-radius: 8px;
        }

        @media (max-width: 600px) {
            .details-grid {
                grid-template-columns: 1fr;
            }

            .topbar {
                padding: 18px 5%;
            }

            .ticket-card {
                padding: 20px;
            }

            .ticket-heading {
                align-items: flex-start;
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

    <a href="index.php" class="back-link">
        ← Back to My Tickets
    </a>

    <div class="page-header">
        <h1>Ticket Detail</h1>
        <p>Informasi lengkap mengenai laporan bantuan IT.</p>
    </div>

    <?php if ($error): ?>

        <div class="alert-error">
            <?= e($error) ?>
        </div>

    <?php elseif ($ticket): ?>

        <section class="ticket-card">

            <div class="ticket-heading">

                <div>
                    <div class="ticket-code">
                        <?= e($ticket['ticket_code']) ?>
                    </div>

                    <h2><?= e($ticket['title']) ?></h2>
                </div>

                <div class="ticket-actions">

                    <?php if (
                        $role === 'admin' ||
                        (int) $ticket['user_id'] === $userId
                    ): ?>

                        <!-- Edit Ticket -->

                        <a
                            href="edit.php?id=<?= (int) $ticket['id'] ?>"
                            class="btn-edit"
                        >
                            Edit Ticket
                        </a>

                        <!-- Delete Ticket -->

                        <form
                            action="delete.php"
                            method="POST"
                            class="delete-form"
                            onsubmit="return confirm('Apakah kamu yakin ingin menghapus tiket ini? Tiket yang sudah dihapus tidak dapat dikembalikan.');"
                        >

                            <input
                                type="hidden"
                                name="id"
                                value="<?= (int) $ticket['id'] ?>"
                            >

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e($_SESSION['ticket_delete_csrf']) ?>"
                            >

                            <button
                                type="submit"
                                class="btn-delete"
                            >
                                Delete Ticket
                            </button>

                        </form>

                    <?php endif; ?>

                    <span class="badge <?= statusClass($ticket['status']) ?>">
                        <?= e($ticket['status']) ?>
                    </span>

                </div>

            </div>

            <div class="details-grid">

                <div class="detail-item">
                    <label>Requester</label>
                    <p><?= e($ticket['user_name']) ?></p>
                </div>

                <div class="detail-item">
                    <label>Email</label>
                    <p><?= e($ticket['user_email']) ?></p>
                </div>

                <div class="detail-item">
                    <label>Category</label>
                    <p><?= e($ticket['category_name']) ?></p>
                </div>

                <div class="detail-item">
                    <label>Priority</label>

                    <p class="<?= priorityClass($ticket['priority']) ?>">
                        <?= e($ticket['priority']) ?>
                    </p>
                </div>

                <div class="detail-item">
                    <label>Assigned To</label>
                    <p><?= e($ticket['assigned_name'] ?? 'Not Assigned') ?></p>
                </div>

                <div class="detail-item">
                    <label>Created At</label>

                    <p>
                        <?= e(date('d M Y H:i', strtotime($ticket['created_at']))) ?>
                    </p>
                </div>

                <div class="detail-item">
                    <label>Last Updated</label>

                    <p>
                        <?= e(date('d M Y H:i', strtotime($ticket['updated_at']))) ?>
                    </p>
                </div>

            </div>

            <div class="description">
                <h3>Problem Description</h3>

                <p><?= e($ticket['description']) ?></p>
            </div>

        </section>

    <?php endif; ?>

</main>

</body>
</html>