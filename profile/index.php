
<?php
/**
 * IT Helpdesk - Profile & Change Profile Photo
 *
 * TODO:
 *  - Tampilkan dan update data profil
 *  - Upload foto profil: validasi MIME, ekstensi, dan ukuran file
 *  - Rename file upload dengan nama acak
 *  - Proteksi CSRF
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

start_secure_session();
require_login();

$userId = (int) $_SESSION['user_id'];

$error = '';
$success = '';

// Generate CSRF token
if (empty($_SESSION['profile_csrf'])) {
    $_SESSION['profile_csrf'] = bin2hex(random_bytes(32));
}

// Get current user
$stmt = $pdo->prepare("
    SELECT id, name, email, phone, department,
           position, photo, role, created_at
    FROM users
    WHERE id = ? AND is_active = 1
");

$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    http_response_code(403);
    exit('Pengguna tidak ditemukan atau tidak aktif.');
}

// Escape output
function profile_escape($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

// Update profile
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    // CSRF protection
    if (!is_string($token) ||
        !hash_equals($_SESSION['profile_csrf'], $token)) {
        http_response_code(403);
        exit('Permintaan tidak valid.');
    }

    $fields = ['name', 'phone', 'department', 'position'];

    foreach ($fields as $field) {
        if (!is_string($_POST[$field] ?? '')) {
            http_response_code(400);
            exit('Input tidak valid.');
        }
    }

    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $department = trim($_POST['department'] ?? '');
    $position = trim($_POST['position'] ?? '');

    $photo = $user['photo'];
    $newFile = null;

    // Input validation
    if ($name === '') {
        $error = 'Nama lengkap wajib diisi.';
    } elseif (
        mb_strlen($name) > 100 ||
        mb_strlen($phone) > 30 ||
        mb_strlen($department) > 100 ||
        mb_strlen($position) > 100
    ) {
        $error = 'Input melebihi batas karakter.';
    } elseif (
        $phone !== '' &&
        !preg_match('/^[0-9+\-() ]{6,30}$/', $phone)
    ) {
        $error = 'Format nomor telepon tidak valid.';
    }

    // Profile photo upload
    if (
        $error === '' &&
        isset($_FILES['photo']) &&
        $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE
    ) {
        $file = $_FILES['photo'];

        $allowedTypes = [
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png'
        ];

        $extension = strtolower(
            pathinfo($file['name'], PATHINFO_EXTENSION)
        );

        if ($file['error'] !== UPLOAD_ERR_OK) {
            $error = 'Upload foto gagal.';
        } elseif (!is_uploaded_file($file['tmp_name'])) {
            $error = 'File upload tidak valid.';
        } elseif ($file['size'] > 2 * 1024 * 1024) {
            $error = 'Ukuran foto maksimal 2 MB.';
        } elseif (!isset($allowedTypes[$extension])) {
            $error = 'Format foto harus JPG, JPEG, atau PNG.';
        } else {

            // Validate actual MIME type
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file['tmp_name']);
            $imageInfo = @getimagesize($file['tmp_name']);

            if (
                $mime !== $allowedTypes[$extension] ||
                $imageInfo === false ||
                $imageInfo['mime'] !== $mime
            ) {
                $error = 'Isi file bukan gambar yang valid.';
            } elseif (
                $imageInfo[0] > 4096 ||
                $imageInfo[1] > 4096
            ) {
                $error = 'Dimensi foto terlalu besar.';
            } else {

                // Random filename
                $safeExtension = $mime === 'image/png'
                    ? 'png' : 'jpg';

                $newName = bin2hex(random_bytes(16))
                    . '.' . $safeExtension;

                $uploadDir = __DIR__ . '/../uploads/profiles/';

                if (
                    !is_dir($uploadDir) &&
                    !mkdir($uploadDir, 0755, true)
                ) {
                    $error = 'Folder upload tidak dapat dibuat.';
                } else {

                    // Re-encode image to remove embedded content
                    if (!extension_loaded('gd')) {
                        $error = 'PHP GD belum diaktifkan.';
                    } else {
                        $image = $mime === 'image/png'
                            ? @imagecreatefrompng($file['tmp_name'])
                            : @imagecreatefromjpeg($file['tmp_name']);

                        if ($image === false) {
                            $error = 'Gambar tidak dapat diproses.';
                        } else {
                            $destination = $uploadDir . $newName;

                            if ($mime === 'image/png') {
                                imagesavealpha($image, true);
                                $saved = imagepng($image, $destination);
                            } else {
                                $saved = imagejpeg($image, $destination, 90);
                            }

                            imagedestroy($image);

                            if ($saved) {
                                $photo = $newName;
                                $newFile = $destination;
                            } else {
                                $error = 'Gagal menyimpan foto.';
                            }
                        }
                    }
                }
            }
        }
    }

    // Save profile to database
    if ($error === '') {
        try {
            $stmt = $pdo->prepare("
                UPDATE users
                SET name = ?,
                    phone = ?,
                    department = ?,
                    position = ?,
                    photo = ?
                WHERE id = ? AND is_active = 1
            ");

            $stmt->execute([
                $name,
                $phone,
                $department,
                $position,
                $photo,
                $userId
            ]);

            $_SESSION['name'] = $name;

            $_SESSION['profile_success'] =
                'Profil berhasil diperbarui.';

            $_SESSION['profile_csrf'] =
                bin2hex(random_bytes(32));

            header('Location: index.php');
            exit;

        } catch (PDOException $e) {
            if ($newFile !== null && is_file($newFile)) {
                unlink($newFile);
            }

            error_log($e->getMessage());
            $error = 'Gagal memperbarui profil.';
        }
    }
}

if (isset($_SESSION['profile_success'])) {
    $success = $_SESSION['profile_success'];
    unset($_SESSION['profile_success']);
}

$photoName = (string) ($user['photo'] ?? '');

$hasPhoto = preg_match(
    '/^[a-f0-9]{32}\.(jpg|png)$/D',
    $photoName
) && is_file(__DIR__ . '/../uploads/profiles/' . $photoName);

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>My Profile | HelpDesk+</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f3f5f9;
            color: #1e2d4f;
        }

        .topbar {
            background: #1e2d4f;
            color: white;
            padding: 24px 6%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 20px;
        }

        .brand {
            font-size: 26px;
            font-weight: bold;
        }

        .topbar nav {
            display: flex;
            gap: 24px;
        }

        .topbar a {
            color: white;
            text-decoration: none;
            font-size: 14px;
        }

        .container {
            max-width: 1100px;
            margin: 45px auto;
            padding: 0 24px;
        }

        h1 {
            font-size: 30px;
            margin-bottom: 8px;
        }

        .subtitle {
            color: #748198;
            margin-bottom: 30px;
        }

        .profile-layout {
            display: grid;
            grid-template-columns: 300px 1fr;
            gap: 24px;
            align-items: start;
        }

        .card {
            background: white;
            border-radius: 14px;
            padding: 30px;
            box-shadow: 0 4px 20px rgba(0,0,0,.04);
        }

        .profile-card {
            text-align: center;
        }

        .avatar {
            width: 110px;
            height: 110px;
            border-radius: 50%;
            background: #e8eefc;
            color: #3d55a0;
            margin: 0 auto 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 38px;
            font-weight: bold;
            object-fit: cover;
        }

        .profile-name {
            font-size: 22px;
            margin-bottom: 8px;
        }

        .profile-email {
            color: #748198;
            font-size: 14px;
            overflow-wrap: anywhere;
        }

        .role {
            display: inline-block;
            background: #e8eefc;
            color: #3d55a0;
            padding: 7px 15px;
            border-radius: 20px;
            font-size: 13px;
            margin: 15px 0;
        }

        .member {
            font-size: 13px;
            color: #748198;
            border-top: 1px solid #e5e9f0;
            padding-top: 18px;
        }

        h2 {
            font-size: 21px;
            margin-top: 0;
            margin-bottom: 25px;
        }

        .form-group {
            margin-bottom: 22px;
        }

        label {
            display: block;
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 10px;
        }

        input {
            width: 100%;
            padding: 13px 15px;
            border: 1px solid #dce2ec;
            border-radius: 8px;
            font-size: 14px;
            color: #1e2d4f;
            background: white;
        }

        input:focus {
            outline: 2px solid #b9c8f4;
            border-color: #3d55a0;
        }

        input[readonly] {
            background: #f3f5f9;
            color: #748198;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
        }

        .hint {
            font-size: 12px;
            color: #748198;
            margin-top: 8px;
            line-height: 1.6;
        }

        .btn-save {
            width: 100%;
            padding: 14px;
            background: #3d55a0;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 15px;
            font-weight: bold;
            cursor: pointer;
        }

        .btn-save:hover {
            background: #304584;
        }

        .alert {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .alert-success {
            background: #e6f5eb;
            color: #237a42;
        }

        .alert-error {
            background: #fceaea;
            color: #bd3030;
        }

        @media (max-width: 760px) {
            .profile-layout,
            .form-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<header class="topbar">
    <div class="brand">🎧 HelpDesk+</div>

    <nav>
        <a href="../tickets/index.php">Tickets</a>
        <a href="index.php">Profile</a>
        <a href="../auth/logout.php">Logout</a>
    </nav>
</header>

<main class="container">

    <h1>My Profile</h1>

    <p class="subtitle">
        Kelola informasi pribadi dan foto profil kamu.
    </p>

    <?php if ($success !== ''): ?>
        <div class="alert alert-success">
            <?= profile_escape($success) ?>
        </div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error">
            <?= profile_escape($error) ?>
        </div>
    <?php endif; ?>

    <div class="profile-layout">

        <section class="card profile-card">

            <?php if ($hasPhoto): ?>

                <img class="avatar"
                     src="../uploads/profiles/<?= profile_escape($photoName) ?>"
                     alt="Foto profil">

            <?php else: ?>

                <div class="avatar">
                    <?= profile_escape(
                        mb_strtoupper(
                            mb_substr($user['name'], 0, 1)
                        )
                    ) ?>
                </div>

            <?php endif; ?>

            <h2 class="profile-name">
                <?= profile_escape($user['name']) ?>
            </h2>

            <div class="profile-email">
                <?= profile_escape($user['email']) ?>
            </div>

            <div class="role">
                <?= profile_escape(ucfirst($user['role'])) ?>
            </div>

            <div class="member">
                Member since<br><br>

                <?= date(
                    'd M Y',
                    strtotime($user['created_at'])
                ) ?>
            </div>

        </section>

        <section class="card">

            <h2>Personal Information</h2>

            <form method="POST"
                  enctype="multipart/form-data">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= profile_escape($_SESSION['profile_csrf']) ?>">

                <div class="form-group">

                    <label>Nama Lengkap</label>

                    <input type="text"
                           name="name"
                           maxlength="100"
                           value="<?= profile_escape($user['name']) ?>"
                           required>

                </div>

                <div class="form-group">

                    <label>Email Perusahaan</label>

                    <input type="email"
                           value="<?= profile_escape($user['email']) ?>"
                           readonly>

                    <div class="hint">
                        Email perusahaan tidak dapat diubah.
                    </div>

                </div>

                <div class="form-group">

                    <label>Nomor Telepon</label>

                    <input type="tel"
                           name="phone"
                           maxlength="30"
                           placeholder="Contoh: 081234567890"
                           value="<?= profile_escape($user['phone']) ?>">

                </div>

                <div class="form-grid">

                    <div class="form-group">

                        <label>Departemen</label>

                        <input type="text"
                               name="department"
                               maxlength="100"
                               placeholder="Contoh: Information Technology"
                               value="<?= profile_escape($user['department']) ?>">

                    </div>

                    <div class="form-group">

                        <label>Jabatan</label>

                        <input type="text"
                               name="position"
                               maxlength="100"
                               placeholder="Contoh: IT Support"
                               value="<?= profile_escape($user['position']) ?>">

                    </div>

                </div>

                <div class="form-group">

                    <label>Foto Profil</label>

                    <input type="file"
                           name="photo"
                           accept=".jpg,.jpeg,.png">

                    <div class="hint">
                        Format JPG, JPEG, atau PNG.
                        Ukuran maksimal 2 MB.
                    </div>

                </div>

                <button type="submit" class="btn-save">
                    Save Changes
                </button>

            </form>

        </section>

    </div>

</main>

</body>
</html>
