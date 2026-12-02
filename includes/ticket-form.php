<?php

declare(strict_types=1);

$fieldError = static fn (string $key): string => isset($errors[$key]) ? '<p class="field-error">' . e($errors[$key]) . '</p>' : '';
?>
<form method="POST" action="<?= e($formAction) ?>" enctype="multipart/form-data" class="panel grow" novalidate>
    <?= csrf_field() ?>

    <div class="panel-head">
        <h2 class="panel-title">Informasi tiket</h2>
        <p class="panel-subtitle">Kolom bertanda * wajib diisi.</p>
    </div>

    <div class="field">
        <label class="label" for="title">Judul tiket *</label>
        <input class="input" type="text" id="title" name="title" maxlength="150" required
               placeholder="Contoh: VPN tidak terhubung dari rumah" value="<?= e($form['title']) ?>">
        <?= $fieldError('title') ?: '<p class="hint">Gunakan judul singkat yang menjelaskan kendala.</p>' ?>
    </div>

    <div class="form-grid">
        <div class="field">
            <label class="label" for="category_id">Kategori *</label>
            <select class="input" id="category_id" name="category_id" required>
                <option value="">Pilih kategori</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= e($cat['id']) ?>"<?= (int) $form['category_id'] === (int) $cat['id'] ? ' selected' : '' ?>>
                        <?= e($cat['name']) ?><?= (int) $cat['is_active'] === 1 ? '' : ' (nonaktif)' ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?= $fieldError('category_id') ?>
        </div>
        <div class="field">
            <label class="label" for="priority">Prioritas *</label>
            <select class="input" id="priority" name="priority" required>
                <?php foreach (TICKET_PRIORITIES as $value => $label): ?>
                    <option value="<?= e($value) ?>"<?= $form['priority'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
            <?= $fieldError('priority') ?>
        </div>
    </div>

    <div class="field">
        <label class="label" for="description">Deskripsi kendala *</label>
        <textarea class="input" id="description" name="description" rows="6" maxlength="5000" required
                  placeholder="Jelaskan kendala, pesan kesalahan yang muncul, dan langkah yang sudah dicoba."><?= e($form['description']) ?></textarea>
        <?= $fieldError('description') ?>
    </div>

    <div class="field">
        <span class="label">Lampiran</span>
        <label class="dropzone" data-dropzone>
            <?= icon('cloud-upload-blue-24') ?>
            <span class="dropzone-text">Tarik berkas ke sini atau <span>pilih berkas</span></span>
            <span class="dropzone-hint">JPG, PNG, PDF, atau DOCX · Maks. 10 MB per berkas · Maks. <?= e(ATTACHMENT_MAX_FILES) ?> berkas</span>
            <input type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.pdf,.docx"
                   data-file-list="new-files" data-max-files="<?= e(ATTACHMENT_MAX_FILES - count($attachments)) ?>" data-max-bytes="<?= e(ATTACHMENT_MAX_BYTES) ?>">
        </label>
        <ul class="file-list">
            <?php foreach ($attachments as $file): ?>
                <?php $removed = in_array((int) $file['id'], $removeIds, true); ?>
                <li class="file-item<?= $removed ? ' is-removed' : '' ?>">
                    <?= icon('file-image-blue-18') ?>
                    <span class="file-item-name"><?= e($file['original_name']) ?> · <?= e(format_bytes((int) $file['size_bytes'])) ?></span>
                    <label class="file-remove" title="Hapus lampiran">
                        <input type="checkbox" name="remove_attachments[]" value="<?= e($file['id']) ?>" data-remove-toggle<?= $removed ? ' checked' : '' ?>>
                        <span class="visually-hidden">Hapus <?= e($file['original_name']) ?></span>
                        <?= icon('x-gray-16') ?>
                    </label>
                </li>
            <?php endforeach; ?>
        </ul>
        <ul class="file-list" id="new-files" aria-live="polite"></ul>
        <?= $fieldError('attachments') ?>
    </div>

    <hr class="divider">

    <div class="form-footer">
        <p class="form-note"><?= e($footerNote) ?></p>
        <div class="actions">
            <a class="btn btn-secondary" href="<?= e($cancelUrl) ?>">Batal</a>
            <button type="submit" class="btn btn-primary"><?= icon($submitIcon) ?><?= e($submitLabel) ?></button>
        </div>
    </div>
</form>
