
<?php
/**
 * IT Helpdesk - Edit Ticket
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

start_secure_session();
require_login();

$userId = (int) $_SESSION['user_id'];
$role = $_SESSION['role'] ?? 'user';
$isAdmin = ($role === 'admin');

$ticketId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$ticketId) {
    http_response_code(400);
    exit('Invalid ticket ID.');
}

$error = '';
$success = '';

function e($value) {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Get ticket data
try {
    $stmt = $pdo->prepare("
        SELECT *
        FROM tickets
        WHERE id = ?
    ");
    $stmt->execute([$ticketId]);

    $ticket = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$ticket) {
        http_response_code(404);
        exit('Ticket not found.');
    }

    // Check authorization: owner or admin only
    if (!$isAdmin && (int) $ticket['user_id'] !== $userId) {
        http_response_code(403);
        exit('You are not authorized to edit this ticket.');
    }

    // Get categories
    $categoryStmt = $pdo->query("
        SELECT id, name
        FROM categories
        ORDER BY name ASC
    ");

    $categories = $categoryStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit('Failed to load ticket data.');
}

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Validate CSRF token
    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $error = 'Invalid security token. Please try again.';
    } else {

        $title = trim($_POST['title'] ?? '');
        $categoryId = filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT);
        $priority = $_POST['priority'] ?? '';
        $description = trim($_POST['description'] ?? '');

        $allowedPriorities = ['Low', 'Medium', 'High'];

        if (
            $title === '' ||
            !$categoryId ||
            $description === '' ||
            !in_array($priority, $allowedPriorities, true)
        ) {
            $error = 'Please complete all fields correctly.';
        } else {

            try {
                // Verify category exists
                $checkCategory = $pdo->prepare("
                    SELECT id FROM categories WHERE id = ?
                ");
                $checkCategory->execute([$categoryId]);

                if (!$checkCategory->fetch()) {
                    $error = 'Invalid category selected.';
                } else {

                    // Update ticket
                    $update = $pdo->prepare("
                        UPDATE tickets
                        SET title = ?,
                            category_id = ?,
                            priority = ?,
                            description = ?,
                            updated_at = CURRENT_TIMESTAMP
                        WHERE id = ?
                    ");

                    $update->execute([
                        $title,
                        $categoryId,
                        $priority,
                        $description,
                        $ticketId
                    ]);

                    // Regenerate CSRF token
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                    header("Location: detail.php?id=" . $ticketId);
                    exit;
                }

            } catch (PDOException $e) {
                error_log($e->getMessage());
                $error = 'Failed to update ticket.';
            }
        }
    }

    // Preserve submitted values
    $ticket['title'] = $title;
    $ticket['category_id'] = $categoryId;
    $ticket['priority'] = $priority;
    $ticket['description'] = $description;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Ticket | HelpDesk+</title>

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
            max-width: 850px;
            margin: 45px auto;
            padding: 0 25px;
        }

        .back-link {
            display: inline-block;
            color: #3458a5;
            text-decoration: none;
            margin-bottom: 25px;
        }

        h1 {
            margin-bottom: 8px;
        }

        .subtitle {
            color: #718096;
            margin-bottom: 25px;
        }

        .form-card {
            background: white;
            padding: 35px;
            border-radius: 12px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.04);
        }

        .form-group {
            margin-bottom: 22px;
        }

        label {
            display: block;
            margin-bottom: 9px;
            font-weight: 600;
        }

        input, select, textarea {
            width: 100%;
            padding: 13px;
            border: 1px solid #e0e5ef;
            border-radius: 8px;
            font-size: 14px;
            font-family: inherit;
        }

        textarea {
            min-height: 140px;
            resize: vertical;
        }

        .btn-primary {
            width: 100%;
            padding: 14px;
            background: #3458a5;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
        }

        .alert-error {
            background: #ffeded;
            color: #b91c1c;
            padding: 14px;
            border-radius: 8px;
            margin-bottom: 20px;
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

    <a href="detail.php?id=<?= (int) $ticketId ?>" class="back-link">
        ← Back to Ticket Detail
    </a>

    <h1>Edit Ticket</h1>
    <p class="subtitle">Perbarui informasi laporan bantuan IT kamu.</p>

    <section class="form-card">

        <?php if ($error): ?>
            <div class="alert-error">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION['csrf_token']) ?>"
            >

            <div class="form-group">
                <label for="title">Judul Masalah</label>

                <input
                    type="text"
                    id="title"
                    name="title"
                    value="<?= e($ticket['title']) ?>"
                    required
                >
            </div>

            <div class="form-group">
                <label for="category_id">Kategori</label>

                <select id="category_id" name="category_id" required>
                    <option value="">Pilih kategori</option>

                    <?php foreach ($categories as $category): ?>
                        <option
                            value="<?= (int) $category['id'] ?>"
                            <?= (int) $ticket['category_id'] === (int) $category['id'] ? 'selected' : '' ?>
                        >
                            <?= e($category['name']) ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div class="form-group">
                <label for="priority">Prioritas</label>

                <select id="priority" name="priority" required>
                    <?php foreach (['Low', 'Medium', 'High'] as $p): ?>
                        <option
                            value="<?= e($p) ?>"
                            <?= $ticket['priority'] === $p ? 'selected' : '' ?>
                        >
                            <?= e($p) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="description">Deskripsi Masalah</label>

                <textarea
                    id="description"
                    name="description"
                    required
                ><?= e($ticket['description']) ?></textarea>
            </div>

            <button type="submit" class="btn-primary">
                Save Changes
            </button>

        </form>

    </section>

</main>

</body>
</html>
