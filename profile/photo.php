<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = current_user();
if ($user === null) {
    $_SESSION['flash'][] = ['type' => 'warning', 'message' => 'Silakan masuk untuk melanjutkan.'];
    header('Location: /auth/login.php');
    exit;
}

const PHOTO_MAX_BYTES     = 5 * 1024 * 1024;
const PHOTO_MAX_DIMENSION = 4000;
const PHOTO_OUTPUT_SIZE   = 400;
const PHOTO_DIR           = __DIR__ . '/../uploads/profiles';
const PHOTO_TYPES         = [
    'image/jpeg' => [['jpg', 'jpeg'], 'jpg'],
    'image/png'  => [['png'], 'png'],
];

function delete_photo_file(?string $photo): void
{
    if ((preg_match('/^[a-f0-9]{32}\.(jpg|png)$/', (string) $photo) === 1) && is_file(PHOTO_DIR . '/' . $photo)) {
        unlink(PHOTO_DIR . '/' . $photo);
    }
}

function process_photo_upload(mixed $file): array
{
    if (!is_array($file) || !isset($file['error'], $file['tmp_name'], $file['name'], $file['size']) || is_array($file['error'])) {
        return [null, 'Unggahan tidak valid.'];
    }

    switch ($file['error']) {
        case UPLOAD_ERR_OK:
            break;
        case UPLOAD_ERR_NO_FILE:
            return [null, 'Pilih foto terlebih dahulu.'];
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return [null, 'Ukuran foto maksimal 5 MB.'];
        default:
            return [null, 'Unggahan gagal. Silakan coba lagi.'];
    }

    if ((int) $file['size'] <= 0 || (int) $file['size'] > PHOTO_MAX_BYTES) {
        return [null, 'Ukuran foto maksimal 5 MB.'];
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        return [null, 'Unggahan tidak valid.'];
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!is_string($mime) || !isset(PHOTO_TYPES[$mime])) {
        return [null, 'Hanya foto JPG dan PNG yang diperbolehkan.'];
    }

    [$allowedExtensions, $outputExtension] = PHOTO_TYPES[$mime];
    $extension = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, $allowedExtensions, true)) {
        return [null, 'Ekstensi berkas tidak sesuai dengan jenis gambarnya.'];
    }

    $info = @getimagesize($file['tmp_name']);
    if ($info === false || $info['mime'] !== $mime || $info[0] < 1 || $info[1] < 1) {
        return [null, 'Berkas bukan gambar yang valid.'];
    }
    if ($info[0] > PHOTO_MAX_DIMENSION || $info[1] > PHOTO_MAX_DIMENSION) {
        return [null, 'Dimensi foto maksimal ' . PHOTO_MAX_DIMENSION . ' × ' . PHOTO_MAX_DIMENSION . ' piksel.'];
    }

    $source = $mime === 'image/jpeg' ? @imagecreatefromjpeg($file['tmp_name']) : @imagecreatefrompng($file['tmp_name']);
    if ($source === false) {
        return [null, 'Berkas bukan gambar yang valid.'];
    }

    $width  = imagesx($source);
    $height = imagesy($source);
    $side   = min($width, $height);

    $output = imagecreatetruecolor(PHOTO_OUTPUT_SIZE, PHOTO_OUTPUT_SIZE);
    if ($outputExtension === 'png') {
        imagealphablending($output, false);
        imagesavealpha($output, true);
        imagefill($output, 0, 0, imagecolorallocatealpha($output, 0, 0, 0, 127));
    }
    imagecopyresampled($output, $source, 0, 0, intdiv($width - $side, 2), intdiv($height - $side, 2),
        PHOTO_OUTPUT_SIZE, PHOTO_OUTPUT_SIZE, $side, $side);

    $filename = bin2hex(random_bytes(16)) . '.' . $outputExtension;
    $target   = PHOTO_DIR . '/' . $filename;
    $saved    = $outputExtension === 'jpg' ? imagejpeg($output, $target, 88) : imagepng($output, $target, 6);

    imagedestroy($source);
    imagedestroy($output);

    if (!$saved) {
        error_log('[helpdesk] Failed to save profile photo to ' . $target);
        return [null, 'Foto gagal disimpan. Silakan coba lagi.'];
    }

    return [$filename, null];
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim($_POST['action'] ?? '');

    if ($action === 'photo') {
        [$filename, $error] = process_photo_upload($_FILES['photo'] ?? null);
        if ($error === null) {
            try {
                db()->prepare('UPDATE users SET photo = ? WHERE id = ?')->execute([$filename, $user['id']]);
            } catch (Throwable $e) {
                delete_photo_file($filename);
                throw $e;
            }
            delete_photo_file($user['photo']);
            $_SESSION['flash'][] = ['type' => 'success', 'message' => 'Foto profil diperbarui.'];
            header('Location: /profile/');
            exit;
        }
    } elseif ($action === 'remove') {
        db()->prepare('UPDATE users SET photo = NULL WHERE id = ?')->execute([$user['id']]);
        delete_photo_file($user['photo']);
        $_SESSION['flash'][] = ['type' => 'success', 'message' => 'Foto profil dihapus.'];
        header('Location: /profile/');
        exit;
    } else {
        abort(400);
    }
}

$hasPhoto  = (preg_match('/^[a-f0-9]{32}\.(jpg|png)$/', (string) $user['photo']) === 1);
$pageTitle = 'Ubah foto profil';
$activeNav = 'profile';
require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-intro">
        <h1 class="page-title">Ubah foto profil</h1>
        <p class="page-subtitle">Gunakan foto yang jelas agar tim IT dan rekan kerja mudah mengenali Anda.</p>
    </div>
</section>

<div class="row">
    <form method="POST" action="/profile/photo.php" enctype="multipart/form-data" class="panel grow" id="photo-form" data-photo-editor novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="photo">
        <input type="hidden" name="MAX_FILE_SIZE" value="<?= e(PHOTO_MAX_BYTES) ?>">

        <div class="panel-head">
            <h2 class="panel-title">Unggah &amp; sesuaikan foto</h2>
            <p class="panel-subtitle">Pilih foto, lalu atur posisi dan ukuran sebelum menyimpan.</p>
        </div>

        <div class="upload-control">
            <?= icon('image-up-blue-28') ?>
            <div class="upload-info">
                <span class="upload-name" data-photo-name>Belum ada foto yang dipilih</span>
                <span class="upload-meta" data-photo-meta>JPG, PNG · Maks. 5 MB</span>
            </div>
            <label class="btn btn-secondary">
                <span data-photo-button><?= $hasPhoto ? 'Pilih foto lain' : 'Pilih foto' ?></span>
                <input class="visually-hidden" type="file" name="photo" accept="image/jpeg,image/png" data-photo-input required>
            </label>
        </div>
        <?php if ($error !== null): ?><p class="field-error" role="alert"><?= e($error) ?></p><?php endif; ?>

        <div class="cropper">
            <canvas width="640" height="640" data-photo-canvas hidden aria-label="Area pemotongan foto"></canvas>
            <p class="cropper-empty" data-photo-empty>Pilih foto untuk mulai mengatur posisi dan ukurannya.</p>
        </div>

        <div class="zoom-row">
            <?= icon('zoom-out-gray-18') ?>
            <input type="range" min="100" max="300" value="100" step="1" data-photo-zoom aria-label="Perbesar foto" disabled>
            <?= icon('zoom-in-gray-18') ?>
            <span class="zoom-value" data-photo-zoom-value>100%</span>
            <button type="button" class="btn btn-secondary" data-photo-rotate disabled><?= icon('rotate-cw-gray-18') ?>Putar</button>
        </div>
        <p class="hint">Geser foto untuk mengatur posisi wajah di dalam lingkaran.</p>

        <hr class="divider">
        <div class="form-footer">
            <?php if ($hasPhoto): ?>
                <button type="submit" form="remove-photo-form" class="link-button link-danger">Hapus foto saat ini</button>
            <?php else: ?>
                <span></span>
            <?php endif; ?>
            <div class="actions">
                <a class="btn btn-secondary" href="/profile/">Batal</a>
                <button type="submit" class="btn btn-primary"><?= icon('check-white-18') ?>Simpan foto</button>
            </div>
        </div>
    </form>

    <aside class="col col-300">
        <section class="panel">
            <h2 class="panel-title">Pratinjau foto</h2>
            <div class="preview-identity">
                <span data-photo-current><?= avatar_html($user['photo'], $user['name'], 144) ?></span>
                <canvas class="preview-canvas" width="288" height="288" data-photo-preview="144" hidden></canvas>
                <p class="preview-name"><?= e($user['name']) ?></p>
                <p class="hint"><?= e((USER_ROLES[$user['role']] ?? $user['role'])) ?> · <?= e($user['department']) ?></p>
            </div>
            <hr class="divider">
            <p class="hint">Tampilan pada percakapan tiket</p>
            <div class="person">
                <span data-photo-current><?= avatar_html($user['photo'], $user['name'], 36) ?></span>
                <canvas class="preview-canvas" width="72" height="72" data-photo-preview="36" hidden></canvas>
                <span class="person-text">
                    <span class="person-name"><?= e($user['name']) ?></span>
                    <span class="cell-meta">Pemilik tiket</span>
                </span>
            </div>
        </section>

        <?= message_box('blue', 'Tips foto profil', 'Gunakan foto wajah dengan pencahayaan yang baik dan latar sederhana. Ukuran yang disarankan minimal 400 × 400 piksel.') ?>
        <p class="hint">Foto baru akan tampil pada profil, daftar pengguna, dan percakapan tiket Anda.</p>
    </aside>
</div>

<form method="POST" action="/profile/photo.php" id="remove-photo-form" data-confirm="Hapus foto profil Anda?">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="remove">
</form>

<?php require __DIR__ . '/../includes/footer.php'; ?>
