# 🛠️ BantuIT — IT Helpdesk

Aplikasi **IT Helpdesk** (sistem tiket keluhan/permintaan IT) untuk tugas mata kuliah **Secure Programming**.
Tampilan mengikuti desain Figma **BantuIT** (bahasa Indonesia).
Dibangun dengan **PHP Native + Apache + MariaDB**, dijalankan menggunakan **Docker**.

---

## 📑 Daftar Isi
- [Fitur](#-fitur)
- [Tech Stack](#-tech-stack)
- [Struktur Folder](#-struktur-folder)
- [Menjalankan Aplikasi (Docker)](#-menjalankan-aplikasi-docker)
- [Perintah Docker yang Sering Dipakai](#-perintah-docker-yang-sering-dipakai)
- [Environment Variables](#%EF%B8%8F-environment-variables)
- [Checklist Keamanan](#-checklist-keamanan)
- [Troubleshooting](#-troubleshooting)
- [Kerja Tim](#-kerja-tim)

---

## ✨ Fitur

| No | Fitur | File | Akses |
|----|-------|------|-------|
| 1 | Login (ingat email, hitung mundur saat terkunci) | `auth/login.php` | Guest |
| 2 | Register (departemen, indikator kekuatan kata sandi) | `auth/register.php` | Guest |
| 3 | Forgot / reset password | `auth/forgot-password.php`, `auth/reset-password.php` | Guest |
| 4 | Dashboard (ringkasan, tren 7 hari, kinerja layanan, aktivitas) | `index.php` | Semua |
| 5 | All / My Tickets (filter, pencarian, ekspor CSV) | `tickets/index.php`, `tickets/export.php` | Karyawan (tiket sendiri), Teknisi & Admin (semua) |
| 6 | Create Ticket (+ lampiran) | `tickets/create.php` | Semua |
| 7 | Ticket Detail (percakapan, riwayat, status, penugasan) | `tickets/detail.php`, `tickets/attachment.php` | Pemilik tiket, Teknisi, Admin |
| 8 | Edit Ticket | `tickets/edit.php` | Pemilik (selama aktif), Teknisi, Admin |
| 9 | Delete Ticket | `tickets/delete.php` | Pemilik (status Terbuka), Admin |
| 10 | Manage Categories (deskripsi, arsip) | `admin/categories.php` | Admin |
| 11 | Manage Users (tambah via undangan, peran, aktif/nonaktif) | `admin/users.php`, `admin/user-edit.php` | Admin |
| 12 | Profile, notifikasi, ubah kata sandi | `profile/index.php`, `profile/password.php` | Semua |
| 13 | Change Profile Photo (potong, zoom, putar) | `profile/photo.php` | Semua |

**Peran pengguna**

| Peran | Label | Hak akses |
|-------|-------|-----------|
| `user` | Karyawan | Membuat & memantau tiket miliknya sendiri |
| `technician` | Teknisi | Melihat semua tiket, mengubah status, menugaskan, membalas |
| `admin` | Administrator | Semua hak teknisi + kelola kategori & pengguna |

---

## 🧰 Tech Stack

| Komponen | Versi |
|----------|-------|
| PHP | 8.3 (image `php:8.3-apache`) |
| Web Server | Apache 2.4 |
| Database | MariaDB 11 |
| DB Admin | phpMyAdmin 5 |
| Container | Docker + Docker Compose |

---

## 📁 Struktur Folder

```
secprog/
├── config/
│   └── database.php              # koneksi database (PDO)
├── auth/                         # login, register, logout, lupa & reset kata sandi
├── tickets/
│   ├── index.php                 # daftar tiket + filter
│   ├── create.php / edit.php     # formulir tiket + lampiran
│   ├── detail.php                # percakapan, riwayat, status, penugasan
│   ├── delete.php
│   ├── attachment.php            # unduh lampiran (cek hak akses)
│   └── export.php                # ekspor CSV
├── admin/
│   ├── users.php / user-edit.php # kelola pengguna
│   └── categories.php            # kelola kategori
├── profile/
│   ├── index.php                 # profil & preferensi pemberitahuan
│   ├── photo.php                 # ubah foto profil (crop di browser, re-encode di server)
│   └── password.php              # ubah kata sandi
├── includes/
│   ├── auth.php                  # session, current_user(), CSRF
│   ├── functions.php             # escape output, rate limit, kebijakan kata sandi, format tanggal, komponen UI
│   ├── tickets.php               # status, hak akses tiket, riwayat, lampiran, filter
│   ├── header.php / footer.php   # layout aplikasi (sidebar + bilah atas)
│   ├── auth-layout.php           # layout halaman autentikasi
│   └── ticket-form.php / ticket-guide.php
├── assets/
│   ├── css/ (app.css, auth.css)
│   ├── js/app.js                 # tanpa inline script (aman untuk CSP)
│   ├── icons/                    # ikon SVG hasil ekspor Figma
│   └── fonts/                    # Inter (self-hosted, lisensi OFL)
├── uploads/profiles/             # foto profil (disimpan di volume Docker, PHP tidak dieksekusi)
├── storage/attachments/          # lampiran tiket (disimpan di volume Docker, diblokir dari browser)
├── database/
│   ├── schema.sql                # skema tabel, dijalankan otomatis oleh MariaDB
│   └── create-admin.php          # CLI untuk membuat akun admin
├── docker/                       # konfigurasi PHP & Apache (hardening)
├── Dockerfile, docker-compose.yml, .env.example
└── index.php                     # dashboard
```

---

## 🚀 Menjalankan Aplikasi (Docker)

### Prasyarat
- [Docker Desktop](https://www.docker.com/products/docker-desktop/)
- Git

### Langkah

**1. Clone repository**
```bash
git clone https://github.com/Imkungoingglitch/secprog.git
cd secprog
```

**2. Buat file `.env` dari contoh**
```bash
cp .env.example .env
```
Lalu buka `.env` dan ganti `DB_PASS` & `DB_ROOT_PASS` dengan password kamu sendiri.

**3. Build & jalankan container**
```bash
docker compose up -d --build
```

**4. Buka di browser**

| Service | URL |
|---------|-----|
| Aplikasi Helpdesk | http://localhost:8080 |
| phpMyAdmin (opsional) | http://localhost:8081 |

phpMyAdmin **tidak ikut jalan secara default** dan hanya bisa dibuka dari komputer sendiri (`127.0.0.1`). Jalankan bila perlu dengan `docker compose --profile tools up -d`, lalu login memakai `DB_USER` / `DB_PASS` dari file `.env`.

**5. Buat akun admin**

Tidak ada akun admin bawaan (supaya tidak ada password default di repo). Buat sendiri dengan:
```bash
docker compose exec web php database/create-admin.php
```
Isi nama, email, dan password (minimal 12 karakter, gabungan huruf besar, huruf kecil, angka, dan simbol,
tidak boleh memuat nama/email). Kalau email sudah terdaftar, akun itu dijadikan admin.
Karyawan bisa langsung daftar lewat halaman **Register**. Teknisi dan admin lain ditambahkan oleh admin
di **Pengguna → Tambah pengguna**; mereka menerima tautan undangan untuk mengatur kata sandinya sendiri.

**Email (development)**

Belum ada mail server, jadi semua "email" ditulis ke log container:
```bash
docker compose logs web | grep "Password reset link"      # lupa kata sandi
docker compose logs web | grep "Account invitation link"  # undangan pengguna baru
docker compose logs web | grep "Email to"                 # pemberitahuan status/balasan tiket
```

> 💡 Jika perintah `docker compose` tidak dikenal, pakai `docker-compose` (versi standalone).

> 💡 Folder project di-*mount* ke dalam container, jadi setiap perubahan file PHP **langsung terlihat** tanpa perlu build ulang — cukup refresh browser.
>
> 📁 Foto profil dan lampiran tiket disimpan di **volume Docker** (`uploads_data`, `attachments_data`), bukan di folder project. Dengan begitu upload tetap berjalan di Linux/Windows/Mac tanpa perlu mengubah izin folder.

---

## 🐳 Perintah Docker yang Sering Dipakai

| Perintah | Fungsi |
|----------|--------|
| `docker compose up -d` | Menjalankan semua container |
| `docker compose up -d --build` | Build ulang image lalu jalankan (setelah ubah `Dockerfile` / `docker/`) |
| `docker compose down` | Menghentikan container (data database **tetap ada**) |
| `docker compose down -v` | Menghentikan container **dan menghapus data database, foto profil, dan lampiran** |
| `docker compose ps` | Melihat status container |
| `docker compose logs -f web` | Melihat log Apache/PHP (termasuk error PHP) |
| `docker compose exec web bash` | Masuk ke dalam container web |
| `docker compose exec db mariadb -u helpdesk -p helpdesk` | Masuk ke console database |

### Reset database
`database/schema.sql` hanya dijalankan saat database **pertama kali** dibuat.
Kalau skema diubah dan ingin dijalankan ulang:
```bash
docker compose down -v
docker compose up -d
```
> ⚠️ Perintah ini **menghapus semua data** di database.

---

## ⚙️ Environment Variables

Diatur lewat file `.env` (salin dari `.env.example`). File `.env` **tidak di-commit** ke GitHub.

| Variable | Default | Keterangan |
|----------|---------|------------|
| `APP_PORT` | `8080` | Port aplikasi di host |
| `PMA_PORT` | `8081` | Port phpMyAdmin di host |
| `DB_NAME` | `helpdesk` | Nama database |
| `DB_USER` | `helpdesk` | User database aplikasi |
| `DB_PASS` | — (wajib) | Password user database |
| `DB_ROOT_PASS` | — (wajib) | Password root MariaDB |
| `APP_URL` | `http://localhost:8080` | Base URL aplikasi, dipakai untuk link reset password |

Di dalam PHP, nilai ini dibaca dengan `getenv('DB_HOST')`, `getenv('DB_NAME')`, dst.

---

## 🔒 Checklist Keamanan

Target keamanan aplikasi ini (centang saat sudah diimplementasi):

**Autentikasi & Session**
- [x] Password di-hash dengan `password_hash()` dan dicek dengan `password_verify()`
- [x] `session_regenerate_id(true)` setelah login *(dan setelah ganti password)*
- [x] Cookie session `HttpOnly` + `SameSite` *(diatur di `docker/php/php.ini`)*
- [x] Batasi percobaan login (brute force protection) *(5x per email / 20x per IP per 15 menit, tabel `rate_limits`)*
- [x] Token reset password acak (`random_bytes`), di-hash, dan punya masa berlaku *(SHA-256, 30 menit, sekali pakai)*
- [x] Pesan error login / forgot password generik (cegah user enumeration)
- [x] Session idle timeout 30 menit, logout hanya via POST + CSRF
- [x] Kebijakan kata sandi kuat (≥ 12 karakter, gabungan huruf besar/kecil, angka, simbol, bukan nama/email)
- [x] Akun baru dari admin memakai tautan undangan sekali pakai (admin tidak pernah tahu kata sandinya)

**Input & Output**
- [x] Semua query memakai **prepared statement** (PDO, `EMULATE_PREPARES = false`) — cegah SQL Injection
- [x] Semua output di-escape dengan `htmlspecialchars()` (helper `e()`) — cegah XSS
- [x] Content-Security-Policy tanpa inline script *(diatur di `docker/apache/zz-hardening.conf`)*
- [x] Validasi input di sisi server
- [x] Token **CSRF** di setiap form POST *(divalidasi otomatis untuk semua POST di `includes/auth.php`)*

**Otorisasi**
- [x] Cek login di setiap halaman yang butuh login
- [x] Cek role admin di halaman `admin/` *(role dibaca ulang dari DB setiap request)*
- [x] Cek kepemilikan tiket di detail/edit/delete/lampiran/balasan — cegah **IDOR** *(`find_accessible_ticket()`)*
- [x] Hak akses per peran (Karyawan / Teknisi / Administrator), field sensitif (status, user_id, role) tidak pernah dibaca dari form user — cegah **mass assignment**
- [x] Aksi delete hanya lewat POST

**Upload File**
- [x] Validasi MIME type (`finfo`), ekstensi, dan ukuran file
- [x] Gambar di-*re-encode* dengan GD (buang metadata / payload tersembunyi)
- [x] Lampiran tiket (JPG/PNG/PDF/DOCX, maks. 10 MB, maks. 5 berkas) disimpan di luar akses langsung browser dengan nama acak, diunduh hanya lewat `tickets/attachment.php` dengan `Content-Disposition: attachment`, `nosniff`, dan CSP `sandbox`
- [x] Ekspor CSV dilindungi dari **CSV/formula injection**
- [x] Rename file dengan nama acak
- [x] Eksekusi PHP di folder `uploads/` dimatikan *(diatur di `docker/apache/zz-hardening.conf`)*

**Konfigurasi Server**
- [x] `expose_php = Off`, `ServerTokens Prod`, `ServerSignature Off`
- [x] Error PHP tidak ditampilkan ke user (hanya di log)
- [x] Directory listing dimatikan
- [x] Folder `config/`, `includes/`, `database/` dan file `.env` tidak bisa diakses dari browser
- [x] Security headers (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`)

---

## 🩺 Troubleshooting

| Masalah | Solusi |
|---------|--------|
| `Isi DB_PASS di file .env` | File `.env` belum dibuat. Jalankan `cp .env.example .env` |
| `port is already allocated` | Port 8080/8081 sudah dipakai. Ganti `APP_PORT` / `PMA_PORT` di `.env` |
| Halaman blank / error 500 | Lihat error di `docker compose logs -f web` (error tidak ditampilkan di browser) |
| Perubahan `schema.sql` tidak masuk | Reset database (lihat [Reset database](#reset-database)) |
| `unknown command: docker compose` | Plugin Compose belum terpasang. Pakai `docker-compose` atau pasang plugin `docker-compose-plugin` |

---

## 👥 Kerja Tim

Panduan Git untuk anggota tim ada di **[CONTRIBUTING.md](CONTRIBUTING.md)**, berisi:
- Alur kerja dengan branch (`branch` → `add` → `commit` → `push` → Pull Request → merge)
- Cheat sheet perintah Git (status, branch, stash, pull, dll)
- Cara membatalkan perubahan / commit
- Aturan penamaan branch & format pesan commit
- Cara mengatasi conflict

### Anggota Tim
| Nama | NIM | Bagian |
|------|-----|--------|
| | | |
| | | |
