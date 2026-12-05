
<?php
/**
 * IT Helpdesk - Manage Categories
 *
 * Admin authorization, CRUD, and CSRF protection
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

start_secure_session();
require_role(['admin']);

// Verify current account authorization
$stmt = $pdo->prepare(
    "SELECT role, is_active FROM users WHERE id = ?"
);
$stmt->execute([$_SESSION['user_id']]);
$admin = $stmt->fetch();

if (!$admin || $admin['role'] !== 'admin' || !$admin['is_active']) {
    http_response_code(403);
    exit('Akses ditolak.');
}

$error = '';
$success = $_SESSION['category_success'] ?? '';
unset($_SESSION['category_success']);

function escape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Process category actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? null;

    if (!is_string($token) || !validate_csrf_token($token)) {
        http_response_code(403);
        exit('Permintaan tidak valid.');
    }

    $action = $_POST['action'] ?? '';
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

    try {

        // Create or update category
        if ($action === 'create' || $action === 'update') {

            $name = trim($_POST['name'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $isActive = isset($_POST['is_active']) ? 1 : 0;

            if ($name === '') {
                throw new RuntimeException('Nama kategori wajib diisi.');
            }

            if (mb_strlen($name) > 100 || mb_strlen($description) > 255) {
                throw new RuntimeException('Data melebihi batas karakter.');
            }

            if ($action === 'create') {

                $stmt = $pdo->prepare(
                    "INSERT INTO categories
                    (name, description, is_active)
                    VALUES (?, ?, ?)"
                );

                $stmt->execute([
                    $name,
                    $description,
                    $isActive
                ]);

                $_SESSION['category_success'] =
                    'Kategori berhasil ditambahkan.';

            } else {

                if (!$id || $id < 1) {
                    throw new RuntimeException('ID kategori tidak valid.');
                }

                $stmt = $pdo->prepare(
                    "UPDATE categories
                    SET name = ?, description = ?, is_active = ?
                    WHERE id = ?"
                );

                $stmt->execute([
                    $name,
                    $description,
                    $isActive,
                    $id
                ]);

                $_SESSION['category_success'] =
                    'Kategori berhasil diperbarui.';
            }

        // Delete category
        } elseif ($action === 'delete') {

            if (!$id || $id < 1) {
                throw new RuntimeException('ID kategori tidak valid.');
            }

            $stmt = $pdo->prepare(
                "DELETE FROM categories
                 WHERE id = ?
                 AND NOT EXISTS (
                     SELECT 1 FROM tickets
                     WHERE category_id = ?
                 )"
            );

            $stmt->execute([$id, $id]);

            if ($stmt->rowCount() === 0) {
                throw new RuntimeException(
                    'Kategori tidak ditemukan atau masih digunakan tiket.'
                );
            }

            $_SESSION['category_success'] =
                'Kategori berhasil dihapus.';

        } else {
            throw new RuntimeException('Action tidak valid.');
        }

        header('Location: categories.php');
        exit;

    } catch (PDOException $e) {

        error_log($e->getMessage());

        $error = 'Operasi gagal. Pastikan nama kategori tidak duplikat.';

    } catch (RuntimeException $e) {

        $error = $e->getMessage();
    }
}

// Read all categories
$stmt = $pdo->query(
    "SELECT id, name, description, is_active
     FROM categories
     ORDER BY id DESC"
);

$categories = $stmt->fetchAll();

// Get category for editing
$editCategory = null;
$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);

if ($editId && $editId > 0) {

    $stmt = $pdo->prepare(
        "SELECT * FROM categories WHERE id = ?"
    );

    $stmt->execute([$editId]);
    $editCategory = $stmt->fetch();
}

$csrfToken = generate_csrf_token();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Manage Categories - HelpDesk+</title>

    <style>
        * { box-sizing: border-box; }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f2f5f9;
            color: #1d2b4e;
        }

        nav {
            background: #1d2b4e;
            color: white;
            padding: 24px 7%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }

        nav a {
            color: white;
            text-decoration: none;
            margin-left: 20px;
        }

        main {
            max-width: 1150px;
            margin: 40px auto;
            padding: 20px;
        }

        .card {
            background: white;
            border-radius: 12px;
            padding: 25px;
            margin-bottom: 25px;
            overflow-x: auto;
        }

        label {
            display: block;
            font-weight: bold;
            margin-bottom: 8px;
        }

        input[type=text], textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #dbe1eb;
            border-radius: 7px;
            margin-bottom: 18px;
            font-family: inherit;
        }

        button, .btn {
            background: #40549b;
            color: white;
            padding: 10px 16px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
        }

        .danger { background: #dc3545; }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th, td {
            padding: 15px;
            border-bottom: 1px solid #e6eaf0;
            text-align: left;
        }

        th { background: #f5f7fa; }

        .success {
            background: #e5f5e9;
            color: #23743c;
            padding: 15px;
            border-radius: 7px;
            margin-bottom: 20px;
        }

        .error {
            background: #fdeaea;
            color: #b52c2c;
            padding: 15px;
            border-radius: 7px;
            margin-bottom: 20px;
        }

        .active { color: #238443; }
        .inactive { color: #dc3545; }
    </style>
</head>

<body>

<nav>
    <strong>🎧 HelpDesk+</strong>

    <div>
        <a href="/tickets/index.php">Tickets</a>
        <a href="/admin/categories.php">Categories</a>
        <a href="/admin/users.php">Users</a>
        <a href="/profile/index.php">Profile</a>
    </div>
</nav>

<main>

    <h1>Manage Categories</h1>
    <p>Kelola kategori laporan bantuan IT.</p>

    <?php if ($success): ?>
        <div class="success"><?= escape($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error"><?= escape($error) ?></div>
    <?php endif; ?>

    <div class="card">

        <h2>
            <?= $editCategory ? 'Edit Category' : 'Add Category' ?>
        </h2>

        <form method="POST" action="categories.php">

            <input type="hidden" name="csrf_token"
                   value="<?= escape($csrfToken) ?>">

            <input type="hidden" name="action"
                   value="<?= $editCategory ? 'update' : 'create' ?>">

            <?php if ($editCategory): ?>
                <input type="hidden" name="id"
                       value="<?= (int) $editCategory['id'] ?>">
            <?php endif; ?>

            <label>Nama Kategori</label>

            <input type="text" name="name" maxlength="100"
                   value="<?= escape($editCategory['name'] ?? '') ?>"
                   required>

            <label>Deskripsi</label>

            <textarea name="description"
                      maxlength="255"
                      rows="3"><?= escape($editCategory['description'] ?? '') ?></textarea>

            <label>
                <input type="checkbox" name="is_active"
                    <?= ($editCategory['is_active'] ?? 1) ? 'checked' : '' ?>>
                Active
            </label>

            <br>

            <button type="submit">
                <?= $editCategory ? 'Save Changes' : 'Add Category' ?>
            </button>

            <?php if ($editCategory): ?>
                <a class="btn" href="categories.php">Cancel</a>
            <?php endif; ?>

        </form>

    </div>

    <div class="card">

        <h2>Category List</h2>

        <table>

            <thead>
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Description</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($categories as $category): ?>

                    <tr>

                        <td><?= (int) $category['id'] ?></td>

                        <td><?= escape($category['name']) ?></td>

                        <td><?= escape($category['description']) ?></td>

                        <td class="<?= $category['is_active'] ? 'active' : 'inactive' ?>">
                            <?= $category['is_active'] ? 'Active' : 'Inactive' ?>
                        </td>

                        <td>

                            <a class="btn"
                               href="?edit=<?= (int) $category['id'] ?>">
                                Edit
                            </a>

                            <form method="POST"
                                  action="categories.php"
                                  style="display:inline"
                                  onsubmit="return confirm('Hapus kategori ini?');">

                                <input type="hidden" name="csrf_token"
                                       value="<?= escape($csrfToken) ?>">

                                <input type="hidden" name="action"
                                       value="delete">

                                <input type="hidden" name="id"
                                       value="<?= (int) $category['id'] ?>">

                                <button type="submit" class="danger">
                                    Delete
                                </button>

                            </form>

                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$categories): ?>
                    <tr>
                        <td colspan="5">Belum ada kategori.</td>
                    </tr>
                <?php endif; ?>

            </tbody>

        </table>

    </div>

</main>

</body>
</html>
