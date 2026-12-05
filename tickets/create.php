
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

// Check login
if (!isset($_SESSION['user_id'])) {
    header('Location: ../auth/login.php');
    exit;
}

$error = '';
$title = '';
$description = '';
$categoryId = '';
$priority = 'Medium';

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Get active categories
$stmt = $pdo->query(
    "SELECT id, name FROM categories WHERE is_active = 1 ORDER BY name ASC"
);
$categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Process form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $categoryId = $_POST['category_id'] ?? '';
    $priority = $_POST['priority'] ?? 'Medium';
    $csrfToken = $_POST['csrf_token'] ?? '';

    // Validate CSRF
    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $error = 'Permintaan tidak valid. Silakan coba lagi.';
    }

    // Validate title
    elseif (empty($title) || strlen($title) > 180) {
        $error = 'Judul tiket harus diisi (maksimal 180 karakter).';
    }

    // Validate description
    elseif (empty($description)) {
        $error = 'Deskripsi masalah harus diisi.';
    }

    // Validate category
    elseif (!filter_var($categoryId, FILTER_VALIDATE_INT) || $categoryId < 1) {
        $error = 'Silakan pilih kategori masalah.';
    }

    // Validate priority
    elseif (!in_array($priority, ['Low', 'Medium', 'High'], true)) {
        $error = 'Prioritas tidak valid.';
    }

    else {
        try {
            // Check category exists
            $stmt = $pdo->prepare(
                "SELECT id FROM categories
                 WHERE id = ? AND is_active = 1"
            );
            $stmt->execute([$categoryId]);

            if (!$stmt->fetch()) {
                $error = 'Kategori tidak ditemukan.';
            } else {

                // Generate unique ticket code
                $ticketCode = 'HD-' . date('Ymd') . '-' .
                    strtoupper(bin2hex(random_bytes(4)));

                // Insert ticket
                $stmt = $pdo->prepare(
                    "INSERT INTO tickets
                    (ticket_code, user_id, category_id, title,
                     description, priority, status)
                    VALUES (?, ?, ?, ?, ?, ?, 'Open')"
                );

                $stmt->execute([
                    $ticketCode,
                    $_SESSION['user_id'],
                    $categoryId,
                    $title,
                    $description,
                    $priority
                ]);

                unset($_SESSION['csrf_token']);

                // Redirect to ticket list
                header('Location: index.php?success=created');
                exit;
            }

        } catch (PDOException $e) {
            error_log($e->getMessage());
            $error = 'Gagal membuat tiket. Silakan coba lagi.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Create Ticket | HelpDesk+</title>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap"
          rel="stylesheet">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: 'Inter', sans-serif;
            background: #f4f6fb;
            color: #1d2e50;
        }

        .navbar {
            background: #1c2e52;
            color: white;
            padding: 25px 6%;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .navbar h2 {
            margin: 0;
        }

        .navbar a {
            color: white;
            text-decoration: none;
            margin-left: 25px;
            font-size: 14px;
        }

        .container {
            max-width: 850px;
            margin: 55px auto;
            padding: 0 20px;
        }

        .page-header {
            margin-bottom: 25px;
        }

        .page-header h1 {
            margin-bottom: 8px;
        }

        .page-header p {
            color: #75839b;
        }

        .form-card {
            background: white;
            padding: 35px;
            border-radius: 15px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.04);
        }

        .form-group {
            margin-bottom: 22px;
        }

        label {
            display: block;
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 9px;
        }

        input, select, textarea {
            width: 100%;
            padding: 13px 15px;
            border: 1px solid #dfe5ef;
            border-radius: 8px;
            font-family: inherit;
            font-size: 14px;
            outline: none;
        }

        input:focus, select:focus, textarea:focus {
            border-color: #3659a5;
        }

        textarea {
            min-height: 150px;
            resize: vertical;
        }

        .btn-primary {
            width: 100%;
            padding: 15px;
            border: none;
            border-radius: 8px;
            background: #3659a5;
            color: white;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
        }

        .btn-primary:hover {
            background: #294987;
        }

        .btn-back {
            display: inline-block;
            margin-bottom: 20px;
            color: #3659a5;
            text-decoration: none;
            font-size: 14px;
        }

        .alert-error {
            background: #ffeded;
            color: #b91c1c;
            padding: 14px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 13px;
        }

        @media (max-width: 600px) {
            .form-card {
                padding: 22px;
            }
        }
    </style>
</head>

<body>

<nav class="navbar">
    <h2>HelpDesk+</h2>

    <div>
        <a href="index.php">Tickets</a>
        <a href="../profile/index.php">Profile</a>
        <a href="../auth/logout.php">Logout</a>
    </div>
</nav>

<div class="container">

    <a href="index.php" class="btn-back">
        &larr; Back to My Tickets
    </a>

    <div class="page-header">
        <h1>Create New Ticket</h1>
        <p>Laporkan masalah IT yang sedang kamu alami.</p>
    </div>

    <div class="form-card">

        <?php if (!empty($error)): ?>
            <div class="alert-error">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form method="POST">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

            <div class="form-group">
                <label for="title">Judul Masalah</label>

                <input type="text"
                       id="title"
                       name="title"
                       placeholder="Contoh: Tidak bisa mengakses WiFi"
                       maxlength="180"
                       value="<?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?>"
                       required>
            </div>

            <div class="form-group">
                <label for="category_id">Kategori</label>

                <select id="category_id" name="category_id" required>
                    <option value="">Pilih kategori masalah</option>

                    <?php foreach ($categories as $category): ?>
                        <option value="<?= (int)$category['id'] ?>"
                            <?= (string)$categoryId === (string)$category['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($category['name'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div class="form-group">
                <label for="priority">Prioritas</label>

                <select id="priority" name="priority" required>
                    <option value="Low" <?= $priority === 'Low' ? 'selected' : '' ?>>
                        Low
                    </option>

                    <option value="Medium" <?= $priority === 'Medium' ? 'selected' : '' ?>>
                        Medium
                    </option>

                    <option value="High" <?= $priority === 'High' ? 'selected' : '' ?>>
                        High
                    </option>
                </select>
            </div>

            <div class="form-group">
                <label for="description">Deskripsi Masalah</label>

                <textarea id="description"
                          name="description"
                          placeholder="Jelaskan masalah yang kamu alami secara detail..."
                          required><?= htmlspecialchars($description, ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>

            <button type="submit" class="btn-primary">
                Submit Ticket
            </button>

        </form>

    </div>

</div>

</body>
</html>
