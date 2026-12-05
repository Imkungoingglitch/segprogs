
<?php
/**
 * IT Helpdesk - Manage Users
 *
 * Admin authorization, role management,
 * account activation, and CSRF protection
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

start_secure_session();
require_role(['admin']);

$currentUserId = (int) $_SESSION['user_id'];

// Verify current account authorization
$stmt = $pdo->prepare(
    "SELECT role, is_active FROM users WHERE id = ?"
);

$stmt->execute([$currentUserId]);
$admin = $stmt->fetch();

if (!$admin || $admin['role'] !== 'admin' || !$admin['is_active']) {
    http_response_code(403);
    exit('Akses ditolak.');
}

$error = '';
$success = $_SESSION['user_success'] ?? '';
unset($_SESSION['user_success']);

function escape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Process user update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? null;

    if (!is_string($token) || !validate_csrf_token($token)) {
        http_response_code(403);
        exit('Permintaan tidak valid.');
    }

    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $role = $_POST['role'] ?? '';
    $status = $_POST['is_active'] ?? '';

    $allowedRoles = ['user', 'it_staff', 'admin'];

    try {

        if (!$id || $id < 1) {
            throw new RuntimeException('ID pengguna tidak valid.');
        }

        if (!in_array($role, $allowedRoles, true)) {
            throw new RuntimeException('Role tidak valid.');
        }

        if (!in_array($status, ['0', '1'], true)) {
            throw new RuntimeException('Status tidak valid.');
        }

        $isActive = (int) $status;

        // Prevent admin from disabling or demoting own account
        if ($id === $currentUserId) {

            if ($role !== 'admin' || $isActive !== 1) {
                throw new RuntimeException(
                    'Admin tidak dapat mengubah role atau menonaktifkan akun sendiri.'
                );
            }
        }

        $stmt = $pdo->prepare(
            "SELECT id FROM users WHERE id = ?"
        );

        $stmt->execute([$id]);

        if (!$stmt->fetch()) {
            throw new RuntimeException('Pengguna tidak ditemukan.');
        }

        // Update role and account status
        $stmt = $pdo->prepare(
            "UPDATE users
             SET role = ?, is_active = ?
             WHERE id = ?"
        );

        $stmt->execute([
            $role,
            $isActive,
            $id
        ]);

        $_SESSION['user_success'] =
            'Data pengguna berhasil diperbarui.';

        header('Location: users.php');
        exit;

    } catch (PDOException $e) {

        error_log($e->getMessage());
        $error = 'Gagal memperbarui data pengguna.';

    } catch (RuntimeException $e) {

        $error = $e->getMessage();
    }
}

// Get all users
$stmt = $pdo->query(
    "SELECT id, name, email, role, department,
            position, is_active, created_at
     FROM users
     ORDER BY id DESC"
);

$users = $stmt->fetchAll();

$csrfToken = generate_csrf_token();
?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Manage Users - HelpDesk+</title>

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
            max-width: 1250px;
            margin: 40px auto;
            padding: 20px;
        }

        .card {
            background: white;
            border-radius: 12px;
            padding: 25px;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th, td {
            text-align: left;
            padding: 16px;
            border-bottom: 1px solid #e6eaf0;
        }

        th {
            background: #f5f7fa;
            color: #64748b;
        }

        select {
            padding: 9px;
            border: 1px solid #dbe1eb;
            border-radius: 6px;
            background: white;
            color: #1d2b4e;
        }

        button {
            background: #40549b;
            color: white;
            padding: 10px 15px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
        }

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

        .user-form {
            display: flex;
            gap: 8px;
            align-items: center;
            flex-wrap: wrap;
        }

        small {
            color: #64748b;
        }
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

    <h1>Manage Users</h1>

    <p>Kelola role dan status akun pengguna HelpDesk+.</p>

    <?php if ($success): ?>
        <div class="success"><?= escape($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error"><?= escape($error) ?></div>
    <?php endif; ?>

    <div class="card">

        <h2>User List (<?= count($users) ?>)</h2>

        <table>

            <thead>
                <tr>
                    <th>ID</th>
                    <th>Name & Email</th>
                    <th>Department</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Manage User</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($users as $user): ?>

                    <tr>

                        <td><?= (int) $user['id'] ?></td>

                        <td>
                            <strong><?= escape($user['name']) ?></strong>

                            <br>

                            <small><?= escape($user['email']) ?></small>
                        </td>

                        <td>
                            <?= escape($user['department'] ?? '-') ?>
                        </td>

                        <td>
                            <?= escape(ucfirst($user['role'])) ?>
                        </td>

                        <td class="<?= $user['is_active'] ? 'active' : 'inactive' ?>">
                            <?= $user['is_active'] ? 'Active' : 'Inactive' ?>
                        </td>

                        <td>

                            <?php if ((int) $user['id'] === $currentUserId): ?>

                                <small>Current Account</small>

                            <?php else: ?>

                                <form method="POST"
                                      action="users.php"
                                      class="user-form"
                                      onsubmit="return confirm('Simpan perubahan pengguna ini?');">

                                    <input type="hidden" name="csrf_token"
                                           value="<?= escape($csrfToken) ?>">

                                    <input type="hidden" name="id"
                                           value="<?= (int) $user['id'] ?>">

                                    <select name="role" required>

                                        <option value="user"
                                            <?= $user['role'] === 'user' ? 'selected' : '' ?>>
                                            User
                                        </option>

                                        <option value="it_staff"
                                            <?= $user['role'] === 'it_staff' ? 'selected' : '' ?>>
                                            IT Staff
                                        </option>

                                        <option value="admin"
                                            <?= $user['role'] === 'admin' ? 'selected' : '' ?>>
                                            Admin
                                        </option>

                                    </select>

                                    <select name="is_active" required>

                                        <option value="1"
                                            <?= $user['is_active'] ? 'selected' : '' ?>>
                                            Active
                                        </option>

                                        <option value="0"
                                            <?= !$user['is_active'] ? 'selected' : '' ?>>
                                            Inactive
                                        </option>

                                    </select>

                                    <button type="submit">
                                        Save
                                    </button>

                                </form>

                            <?php endif; ?>

                        </td>

                    </tr>

                <?php endforeach; ?>

            </tbody>

        </table>

    </div>

</main>

</body>

</html>
