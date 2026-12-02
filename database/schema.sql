-- BantuIT (IT Helpdesk) - skema database
--
-- File ini dijalankan otomatis oleh container MariaDB saat pertama kali
-- dibuat (volume database masih kosong). Kalau skema diubah, reset database
-- dengan `docker compose down -v && docker compose up -d`.
--
-- Akun admin TIDAK di-seed di sini (supaya tidak ada password default yang
-- ikut ter-commit). Buat admin dengan:
--   docker compose exec web php database/create-admin.php

SET NAMES utf8mb4;

-- Semua kolom waktu memakai TIMESTAMP (disimpan UTC, dikonversi ke zona waktu
-- sesi). Setiap TIMESTAMP punya DEFAULT eksplisit supaya MariaDB tidak
-- menambahkan ON UPDATE CURRENT_TIMESTAMP secara otomatis.

-- ---------------------------------------------------------------------------
-- Users
--   role: user = Karyawan, technician = Teknisi, admin = Administrator
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name                VARCHAR(100) NOT NULL,
    email               VARCHAR(255) NOT NULL,
    password_hash       VARCHAR(255) NOT NULL,
    role                ENUM('user', 'technician', 'admin') NOT NULL DEFAULT 'user',
    department          VARCHAR(60)  NOT NULL,
    job_title           VARCHAR(100) NULL,
    phone               VARCHAR(20)  NULL,
    photo               VARCHAR(64)  NULL,
    is_active           TINYINT(1)   NOT NULL DEFAULT 1,
    notify_status       TINYINT(1)   NOT NULL DEFAULT 1,
    notify_reply        TINYINT(1)   NOT NULL DEFAULT 1,
    last_seen_at        TIMESTAMP    NULL DEFAULT NULL,
    password_changed_at TIMESTAMP    NULL DEFAULT NULL,
    created_at          TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Password reset / undangan akun (yang disimpan hanya hash SHA-256 token)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS password_resets (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED NOT NULL,
    token_hash CHAR(64)     NOT NULL,
    expires_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_password_resets_token (token_hash),
    KEY idx_password_resets_user (user_id),
    CONSTRAINT fk_password_resets_user FOREIGN KEY (user_id)
        REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Rate limiting (brute force protection login, register, forgot password)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS rate_limits (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    action     VARCHAR(32)     NOT NULL,
    identifier VARCHAR(255)    NOT NULL,
    created_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_rate_limits_lookup (action, identifier, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Ticket categories (diarsipkan lewat is_active, bukan dihapus)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS categories (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(50)  NOT NULL,
    description VARCHAR(255) NULL,
    icon        VARCHAR(30)  NOT NULL DEFAULT 'folder',
    is_active   TINYINT(1)   NOT NULL DEFAULT 1,
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_categories_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Tickets
--   Nomor tiket (HD-2026-0248) dibentuk dari tahun created_at + id.
--   due_at   = target penyelesaian (dari prioritas)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tickets (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id           INT UNSIGNED NOT NULL,
    category_id       INT UNSIGNED NOT NULL,
    assigned_to       INT UNSIGNED NULL,
    title             VARCHAR(150) NOT NULL,
    description       TEXT         NOT NULL,
    priority          ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'medium',
    status            ENUM('open', 'in_progress', 'waiting', 'resolved', 'closed') NOT NULL DEFAULT 'open',
    due_at            TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    first_response_at TIMESTAMP    NULL DEFAULT NULL,
    resolved_at       TIMESTAMP    NULL DEFAULT NULL,
    created_at        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_tickets_user (user_id),
    KEY idx_tickets_assigned (assigned_to),
    KEY idx_tickets_status (status),
    KEY idx_tickets_category (category_id),
    KEY idx_tickets_created (created_at),
    CONSTRAINT fk_tickets_user FOREIGN KEY (user_id)
        REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_tickets_assigned FOREIGN KEY (assigned_to)
        REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_tickets_category FOREIGN KEY (category_id)
        REFERENCES categories (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Percakapan tiket (balasan pemohon & tim IT)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ticket_messages (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    ticket_id  INT UNSIGNED NOT NULL,
    user_id    INT UNSIGNED NOT NULL,
    body       TEXT         NOT NULL,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_ticket_messages_ticket (ticket_id, created_at),
    CONSTRAINT fk_ticket_messages_ticket FOREIGN KEY (ticket_id)
        REFERENCES tickets (id) ON DELETE CASCADE,
    CONSTRAINT fk_ticket_messages_user FOREIGN KEY (user_id)
        REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Riwayat tiket (dibuat, status berubah, ditugaskan, diedit, ...)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ticket_events (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    ticket_id  INT UNSIGNED NOT NULL,
    user_id    INT UNSIGNED NULL,
    type       ENUM('created', 'status', 'assigned', 'edited', 'reply') NOT NULL,
    old_value  VARCHAR(100) NULL,
    new_value  VARCHAR(100) NULL,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_ticket_events_ticket (ticket_id, created_at),
    KEY idx_ticket_events_created (created_at),
    CONSTRAINT fk_ticket_events_ticket FOREIGN KEY (ticket_id)
        REFERENCES tickets (id) ON DELETE CASCADE,
    CONSTRAINT fk_ticket_events_user FOREIGN KEY (user_id)
        REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Lampiran tiket. Berkas disimpan di storage/attachments/ (di luar akses
-- langsung browser) dengan nama acak; nama asli hanya disimpan di sini.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS attachments (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    ticket_id     INT UNSIGNED NOT NULL,
    message_id    INT UNSIGNED NULL,
    user_id       INT UNSIGNED NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    stored_name   CHAR(32)     NOT NULL,
    mime_type     VARCHAR(100) NOT NULL,
    size_bytes    INT UNSIGNED NOT NULL,
    created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_attachments_stored (stored_name),
    KEY idx_attachments_ticket (ticket_id),
    CONSTRAINT fk_attachments_ticket FOREIGN KEY (ticket_id)
        REFERENCES tickets (id) ON DELETE CASCADE,
    CONSTRAINT fk_attachments_message FOREIGN KEY (message_id)
        REFERENCES ticket_messages (id) ON DELETE CASCADE,
    CONSTRAINT fk_attachments_user FOREIGN KEY (user_id)
        REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Seed data
-- ---------------------------------------------------------------------------
INSERT INTO categories (name, description, icon) VALUES
    ('Jaringan',        'VPN, Wi-Fi, dan koneksi internet',     'wifi'),
    ('Perangkat keras', 'Laptop, printer, dan perangkat kerja', 'monitor'),
    ('Perangkat lunak', 'Aplikasi, instalasi, dan lisensi',     'app-window'),
    ('Akses akun',      'Hak akses dan akun perusahaan',        'key-round'),
    ('Lainnya',         'Permintaan umum layanan IT',           'ellipsis');
