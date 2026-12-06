# 🛠️ BantuIT — IT Helpdesk

Aplikasi **IT Helpdesk** (sistem tiket keluhan dan permintaan layanan IT) untuk tugas mata kuliah **Secure Programming**.

Tampilan mengikuti desain Figma **BantuIT** dengan antarmuka berbahasa Indonesia.

Dibangun menggunakan **PHP Native + Apache + MariaDB**, serta dapat dijalankan menggunakan **Docker maupun XAMPP** untuk development dan security testing.

---

## 📑 Daftar Isi

- [Fitur](#-fitur)
- [Tech Stack](#-tech-stack)
- [Struktur Folder](#-struktur-folder)
- [Menjalankan Aplikasi (XAMPP)](#-menjalankan-aplikasi-xampp)
- [Menjalankan Aplikasi (Docker)](#-menjalankan-aplikasi-docker)
- [Perintah Docker](#-perintah-docker)
- [Environment Variables](#-environment-variables)
- [Checklist Keamanan](#-checklist-keamanan)
- [Risiko yang Diterima](#%EF%B8%8F-risiko-yang-diterima)
- [Panduan Penetration Testing](#-panduan-penetration-testing)
- [Troubleshooting](#-troubleshooting)
- [Kerja Tim](#-kerja-tim)

---

## ✨ Fitur

| No | Fitur | File | Akses |
|----|-------|------|-------|
| 1 | Login | `auth/login.php` | Guest |
| 2 | Register | `auth/register.php` | Guest |
| 3 | Forgot / Reset Password | `auth/forgot-password.php`, `auth/reset-password.php` | Guest |
| 4 | Dashboard | `index.php` | Semua pengguna |
| 5 | Daftar tiket, filter, pencarian, ekspor CSV | `tickets/index.php`, `tickets/export.php` | Sesuai role |
| 6 | Create Ticket dan lampiran | `tickets/create.php` | Semua pengguna |
| 7 | Ticket Detail, percakapan, riwayat | `tickets/detail.php`, `tickets/attachment.php` | Sesuai hak akses |
| 8 | Edit Ticket | `tickets/edit.php` | Pemilik, Teknisi, Admin |
| 9 | Delete Ticket | `tickets/delete.php` | Pemilik (status terbuka), Admin |
| 10 | Manage Categories | `admin/categories.php` | Admin |
| 11 | Manage Users | `admin/users.php`, `admin/user-edit.php` | Admin |
| 12 | Profile dan preferensi pemberitahuan | `profile/index.php` | Semua pengguna |
| 13 | Change Password | `profile/password.php` | Semua pengguna |
| 14 | Change Profile Photo | `profile/photo.php` | Semua pengguna |

### Peran Pengguna

| Role | Label | Hak Akses |
|------|-------|-----------|
| `user` | Karyawan | Membuat dan memantau tiket miliknya sendiri |
| `technician` | Teknisi | Melihat semua tiket, mengubah status, menugaskan, dan membalas tiket |
| `admin` | Administrator | Semua hak teknisi serta mengelola pengguna dan kategori |

---

## 🧰 Tech Stack

| Komponen | Teknologi |
|----------|-----------|
| Frontend | HTML, CSS, JavaScript |
| Backend | PHP Native |
| PHP | PHP 8.3 (Docker) |
| Database | MariaDB |
| Database Administration | phpMyAdmin |
| Web Server | Apache 2.4 |
| Database Connection | PDO |
| Development Environment | Docker / XAMPP |
| Version Control | Git dan GitHub |
| UI Design | Figma |

---

## 📁 Struktur Folder

```text
secprog/
├── admin/
│   ├── users.php
│   ├── user-edit.php
│   └── categories.php
├── assets/
│   ├── css/
│   ├── js/
│   ├── icons/
│   └── fonts/
├── auth/
│   ├── login.php
│   ├── register.php
│   ├── logout.php
│   ├── forgot-password.php
│   └── reset-password.php
├── config/
│   └── database.php
├── database/
│   ├── schema.sql
│   └── create-admin.php
├── docker/
├── includes/
│   ├── auth.php
│   ├── functions.php
│   ├── tickets.php
│   ├── header.php
│   ├── footer.php
│   ├── auth-layout.php
│   ├── ticket-form.php
│   └── ticket-guide.php
├── profile/
│   ├── index.php
│   ├── password.php
│   └── photo.php
├── storage/
│   └── attachments/
├── tickets/
│   ├── index.php
│   ├── create.php
│   ├── detail.php
│   ├── edit.php
│   ├── delete.php
│   ├── attachment.php
│   └── export.php
├── uploads/
│   └── profiles/
├── .env.example
├── .gitignore
├── Dockerfile
├── docker-compose.yml
├── CONTRIBUTING.md
├── README.md
└── index.php
```

---

## 🚀 Menjalankan Aplikasi (XAMPP)

Metode ini hanya untuk **development dan functional testing** tanpa Docker. Untuk **penetration testing gunakan Docker**, karena hardening Apache/PHP (`docker/apache/zz-hardening.conf`, `docker/php/php.ini`) tidak otomatis terpasang di XAMPP.

### Prasyarat

- XAMPP
- Apache
- MariaDB / MySQL
- PHP yang kompatibel dengan aplikasi
- Ekstensi PHP PDO MySQL, GD, Fileinfo, dan Mbstring
- Git (opsional apabila menggunakan Download ZIP)

### 1. Download Repository

Clone repository menggunakan Git:

```bash
git clone https://github.com/Imkungoingglitch/secprog.git
```

Atau download secara langsung melalui GitHub:

```text
Code → Download ZIP → Extract
```

Pastikan folder project berada di:

```text
C:\xampp\htdocs\secprog
```

Jika menggunakan nama folder berbeda, sesuaikan path pada konfigurasi Apache.

### 2. Jalankan XAMPP

Buka XAMPP Control Panel, kemudian jalankan:

- Apache
- MySQL

Buka phpMyAdmin melalui browser:

```text
http://localhost/phpmyadmin
```

### 3. Import Database

1. Buka phpMyAdmin.
2. Klik New.
3. Buat database baru bernama `helpdesk`.
4. Gunakan collation `utf8mb4_unicode_ci`.
5. Pilih database `helpdesk`.
6. Klik menu Import.
7. Pilih file:

```text
database/schema.sql
```

8. Klik Import dan tunggu hingga selesai.

Pastikan database memiliki tabel berikut:

| No | Nama Tabel |
|----|------------|
| 1 | users |
| 2 | categories |
| 3 | tickets |
| 4 | ticket_messages |
| 5 | ticket_events |
| 6 | attachments |
| 7 | password_resets |
| 8 | rate_limits |

Tabel tambahan dapat tersedia sesuai versi schema yang digunakan.

Gunakan database baru yang masih kosong untuk menghindari konflik struktur tabel dengan versi sebelumnya.

### 4. Buat User Database

Buka menu SQL di phpMyAdmin dan jalankan:

```sql
CREATE USER IF NOT EXISTS 'helpdesk'@'localhost'
IDENTIFIED BY 'GANTI_PASSWORD_LOKAL';

GRANT SELECT, INSERT, UPDATE, DELETE
ON helpdesk.*
TO 'helpdesk'@'localhost';

FLUSH PRIVILEGES;
```

Ganti `GANTI_PASSWORD_LOKAL` dengan password database masing-masing.

Jika user `helpdesk` sudah tersedia, gunakan password user tersebut atau sesuaikan melalui menu User Accounts.

### 5. Konfigurasi Apache

Buka XAMPP Control Panel.

Pada bagian Apache, pilih:

```text
Config → Apache (httpd.conf)
```

Cari konfigurasi:

```apache
DocumentRoot "C:/xampp/htdocs"
<Directory "C:/xampp/htdocs">
```

Ubah DocumentRoot dan path Directory menjadi:

```apache
DocumentRoot "C:/xampp/htdocs/secprog"

<Directory "C:/xampp/htdocs/secprog">
    Options -Indexes +FollowSymLinks
    AllowOverride All
    Require all granted

    SetEnv DB_HOST "127.0.0.1"
    SetEnv DB_PORT "3306"
    SetEnv DB_NAME "helpdesk"
    SetEnv DB_USER "helpdesk"
    SetEnv DB_PASS "GANTI_PASSWORD_LOKAL"
    SetEnv APP_URL "http://localhost"
</Directory>
```

Pastikan password pada `DB_PASS` sama dengan password user database yang dibuat sebelumnya.

Jangan membuat blok Directory yang bertumpuk. Sesuaikan blok konfigurasi yang sudah tersedia.

Simpan konfigurasi, kemudian restart Apache.

### 6. Konfigurasi Keamanan Apache

Konfigurasi keamanan Docker tidak otomatis diterapkan pada XAMPP.

Gunakan konfigurasi pada:

```text
docker/apache/zz-hardening.conf
```

sebagai referensi untuk menerapkan konfigurasi keamanan yang setara pada Apache XAMPP.

Sesuaikan seluruh path container dengan lokasi project di Windows.

Pastikan:

- Directory listing dinonaktifkan.
- Folder config, includes, database, docker, dan storage tidak dapat diakses langsung melalui browser.
- File .env dan file konfigurasi sensitif tidak dapat diakses melalui browser.
- Eksekusi PHP pada folder uploads dinonaktifkan.
- Security headers diterapkan sesuai konfigurasi aplikasi.
- Pengaturan keamanan session pada PHP diterapkan.

Lakukan pengecekan konfigurasi Apache sebelum restart.

```powershell
& "C:\xampp\apache\bin\httpd.exe" -t
```

Jika hasilnya `Syntax OK`, konfigurasi Apache dapat digunakan.

### 7. Konfigurasi Timezone

Buka:

```text
C:\xampp\php\php.ini
```

Cari konfigurasi `date.timezone`, kemudian sesuaikan:

```ini
date.timezone = Asia/Jakarta
```

Restart Apache setelah melakukan perubahan.

### 8. Jalankan Aplikasi

Buka browser:

```text
http://localhost/
```

| Service | URL |
|---------|-----|
| BantuIT | http://localhost/ |
| Login | http://localhost/auth/login.php |
| Register | http://localhost/auth/register.php |
| phpMyAdmin | http://localhost/phpmyadmin |

Pengguna dapat membuat akun karyawan melalui halaman Register.

### 9. Membuat Akun Administrator

Buka PowerShell atau terminal VS Code pada folder project.

```powershell
cd C:\xampp\htdocs\secprog

$env:DB_HOST = "127.0.0.1"
$env:DB_PORT = "3306"
$env:DB_NAME = "helpdesk"
$env:DB_USER = "helpdesk"
$env:DB_PASS = "GANTI_PASSWORD_LOKAL"
$env:APP_URL = "http://localhost"

& "C:\xampp\php\php.exe" database/create-admin.php
```

Ikuti instruksi pada terminal untuk membuat akun administrator.

Password minimal 12 karakter dengan kombinasi:

- Huruf besar
- Huruf kecil
- Angka
- Simbol

Tidak ada akun administrator default yang disimpan dalam repository.

Environment variable pada terminal diperlukan karena konfigurasi SetEnv Apache tidak otomatis tersedia pada PHP CLI.

### 10. Email pada Development Environment

Aplikasi belum menggunakan mail server untuk pengiriman email secara langsung.

Untuk melihat tautan reset password, undangan pengguna, dan pemberitahuan, periksa log PHP atau Apache sesuai konfigurasi lokal.

Lokasi log Apache XAMPP:

```text
C:\xampp\apache\logs\error.log
```

### Catatan Instalasi XAMPP

- Tidak perlu mengubah source code koneksi database.
- Tidak perlu mengulangi query ALTER TABLE apabila menggunakan schema terbaru pada database kosong.
- Password database disesuaikan dengan environment lokal.
- File konfigurasi dan password pribadi tidak boleh di-commit ke GitHub.
- Gunakan konfigurasi keamanan server yang setara dengan Docker sebelum melakukan security testing.
- Jangan menggunakan database production atau data pribadi asli.

---

## 🐳 Menjalankan Aplikasi (Docker)

### Prasyarat

- Docker Desktop
- Docker Compose
- Git

### 1. Clone Repository

```bash
git clone https://github.com/Imkungoingglitch/secprog.git
cd secprog
```

### 2. Buat File Environment

Linux / Git Bash:

```bash
cp .env.example .env
```

Windows PowerShell:

```powershell
Copy-Item .env.example .env
```

Buka file `.env`, kemudian sesuaikan:

- DB_PASS
- DB_ROOT_PASS

Gunakan password masing-masing.

### 3. Build dan Jalankan Container

```bash
docker compose up -d --build
```

### 4. Buka Aplikasi

| Service | URL |
|---------|-----|
| Aplikasi Helpdesk | http://localhost:8080 |
| phpMyAdmin (opsional) | http://localhost:8081 |

phpMyAdmin **tidak ikut jalan secara default** dan hanya bisa dibuka dari komputer sendiri (`127.0.0.1`). Jalankan bila perlu dengan `docker compose --profile tools up -d`, lalu login memakai `DB_USER` / `DB_PASS` dari file `.env`.

Database akan diinisialisasi secara otomatis saat container database pertama kali dibuat.

### 5. Buat Akun Administrator

```bash
docker compose exec web php database/create-admin.php
```

Isi nama, email, dan password sesuai instruksi terminal.

Karyawan dapat mendaftar melalui halaman Register.

Teknisi dan administrator lain dapat ditambahkan melalui:

```text
Pengguna → Tambah pengguna
```

### 6. Email Development

Email development dicatat melalui log container.

```bash
docker compose logs web
```

Untuk melihat log secara langsung:

```bash
docker compose logs -f web
```

Cari informasi berikut pada log:

- Password reset link
- Account invitation link
- Email to

Perubahan file PHP pada folder project yang di-mount ke container dapat terlihat setelah melakukan refresh browser.

> 📁 Foto profil dan lampiran tiket disimpan di **volume Docker** (`uploads_data`, `attachments_data`), bukan di folder project. Dengan begitu upload tetap berjalan di Linux/Windows/Mac tanpa perlu mengubah izin folder.

**Log keamanan**

Kejadian penting (login berhasil/gagal/terkunci, ganti & reset kata sandi, pendaftaran, token CSRF ditolak, perubahan peran/status pengguna oleh admin) dicatat dalam format JSON:

```bash
docker compose logs web | grep "\[security\]"
```

> 🌐 Secara default aplikasi hanya bisa dibuka dari komputer yang menjalankannya (`127.0.0.1`). Agar bisa diakses dari laptop lain di jaringan, isi `APP_BIND=0.0.0.0` dan `APP_URL=http://<ip-komputer>:8080` di `.env`, lalu jalankan ulang `docker compose up -d`.

---

## 📋 Perintah Docker

| Perintah | Fungsi |
|----------|--------|
| `docker compose up -d` | Menjalankan semua container |
| `docker compose up -d --build` | Build ulang image lalu jalankan (setelah ubah `Dockerfile` / `docker/`) |
| `docker compose down` | Menghentikan container (data database **tetap ada**) |
| `docker compose down -v` | Menghentikan container **dan menghapus data database, foto profil, dan lampiran** |
| `docker compose ps` | Melihat status container |
| `docker compose logs -f web` | Melihat log aplikasi |
| `docker compose exec web bash` | Masuk ke container web |
| `docker compose exec db mariadb -u helpdesk -p helpdesk` | Masuk ke database |

### Reset Database Docker

```bash
docker compose down -v
docker compose up -d
```

**Peringatan:** Perintah tersebut menghapus data database pada volume Docker. Lakukan backup apabila data masih diperlukan.

---

## ⚙️ Environment Variables

Pada Docker, environment variable diatur melalui file `.env`.

Pada XAMPP, environment variable diatur melalui konfigurasi Apache menggunakan SetEnv.

| Variable | Docker | XAMPP |
|----------|--------|-------|
| DB_HOST | db | 127.0.0.1 |
| DB_PORT | 3306 | 3306 |
| DB_NAME | helpdesk | helpdesk |
| DB_USER | helpdesk | helpdesk |
| DB_PASS | Password lokal | Password lokal |
| DB_ROOT_PASS | Password root | Sesuai konfigurasi MySQL |
| APP_URL | http://localhost:8080 | http://localhost |
| APP_PORT | 8080 | 80 |
| APP_BIND | 127.0.0.1 (isi `0.0.0.0` agar bisa diakses dari jaringan) | - |
| PMA_PORT | 8081 | 80 |

Environment variable dibaca menggunakan fungsi `getenv()` pada PHP.

File `.env` yang berisi kredensial tidak boleh diunggah ke GitHub.

---

## 🔒 Checklist Keamanan

Checklist berikut merupakan kontrol keamanan yang didokumentasikan pada aplikasi. Efektivitas setiap kontrol perlu diverifikasi melalui security testing.

### Authentication & Session

- [x] Password hashing menggunakan `password_hash()`
- [x] Verifikasi password menggunakan `password_verify()`
- [x] Session regeneration setelah login dan perubahan password
- [x] HttpOnly dan SameSite Cookie
- [x] Login rate limiting
- [x] Brute force protection
- [x] Password policy minimal 12 karakter
- [x] Password reset token menggunakan random bytes
- [x] Token reset password di-hash dan memiliki masa berlaku
- [x] Token reset password hanya dapat digunakan sekali
- [x] Generic authentication error message
- [x] Session idle timeout 30 menit
- [x] Batas umur sesi absolut 12 jam
- [x] Sesi lain otomatis berakhir setelah kata sandi diubah atau di-reset
- [x] Rate limiting tahan request paralel (percobaan dicatat sebelum diperiksa)
- [x] Pendaftaran dibatasi 10 percobaan per jam per IP
- [x] Logout melalui POST dengan CSRF protection
- [x] Undangan akun melalui tautan sekali pakai

### Input & Output Security

- [x] PDO Prepared Statement
- [x] Parameter berbentuk array ditolak (HTTP 400)
- [x] SQL Injection prevention
- [x] Output escaping menggunakan `htmlspecialchars()`
- [x] Cross-Site Scripting (XSS) prevention
- [x] Server-side input validation
- [x] CSRF token validation pada POST request
- [x] Content Security Policy (CSP)

### Authorization & Access Control

- [x] Role-Based Access Control (RBAC)
- [x] Authentication check
- [x] Administrator authorization check
- [x] Ticket ownership validation
- [x] Insecure Direct Object Reference (IDOR) prevention
- [x] Mass assignment prevention
- [x] Delete action melalui POST request

### File Upload Security

- [x] File extension validation
- [x] MIME type validation menggunakan Fileinfo
- [x] File size validation
- [x] Random filename
- [x] Image re-encoding menggunakan GD
- [x] Attachment access control
- [x] Pencegahan eksekusi PHP pada folder uploads
- [x] Lampiran disimpan pada folder storage
- [x] Maksimal ukuran lampiran 10 MB
- [x] Maksimal 5 lampiran
- [x] CSV / formula injection prevention

### Server Security

- [x] Directory listing disabled
- [x] Sensitive directory protection
- [x] PHP error logging
- [x] PHP version exposure disabled
- [x] Server signature disabled
- [x] X-Content-Type-Options
- [x] X-Frame-Options
- [x] Referrer-Policy
- [x] Content Security Policy
- [x] HSTS otomatis saat diakses lewat HTTPS
- [x] Port aplikasi & phpMyAdmin default hanya di `127.0.0.1`; phpMyAdmin opsional
- [x] Versi image Docker dikunci (`php:8.3`, `mariadb:11.8`, `phpmyadmin:5.2`)

### Logging & Monitoring

- [x] Log kejadian keamanan `[security]` berformat JSON (aman dari log injection)
- [x] Error PHP dicatat ke log, tidak ditampilkan ke pengguna

> Checklist di atas mengikuti dokumentasi implementasi aplikasi.
> Kontrol pada level Apache dan PHP harus diverifikasi kembali apabila menggunakan XAMPP karena konfigurasi hardening Docker tidak otomatis diterapkan.

---

## ⚠️ Risiko yang Diterima

Beberapa hal berikut disadari dan sengaja tidak diubah karena keterbatasan lingkungan (belum ada mail server dan HTTPS) atau merupakan *trade-off* desain:

| Risiko | Alasan & mitigasi |
|--------|-------------------|
| Halaman Register memberi tahu bila email sudah terdaftar | Tanpa mail server tidak bisa memakai alur verifikasi email. Dimitigasi dengan batas 10 percobaan pendaftaran per jam per IP dan dicatat di log keamanan |
| Pendaftaran tanpa verifikasi email | Belum ada mail server. Akun baru selalu berperan Karyawan; peran Teknisi/Admin hanya bisa diberikan oleh admin |
| Akun bisa terkunci sementara oleh orang lain (5 kali salah → 5 menit) | *Trade-off* perlindungan brute force. Kunci bersifat sementara, ditambah batas per IP (30 percobaan / 15 menit) |
| Tautan reset kata sandi & undangan tertulis di log container | Pengganti email pada lingkungan development. Hanya bisa dibaca oleh yang punya akses ke Docker host |
| Cookie tanpa flag `Secure` dan tanpa HSTS di `http://localhost` | Aplikasi berjalan lewat HTTP lokal. Keduanya otomatis aktif bila diakses lewat HTTPS |

---

## 🧪 Panduan Penetration Testing

BantuIT dapat digunakan sebagai target pengujian keamanan dalam lingkungan lokal untuk keperluan akademik mata kuliah Secure Programming.

### Persiapan

1. Download atau clone repository.
2. Gunakan branch atau commit yang telah disepakati.
3. Jalankan aplikasi menggunakan **Docker** (lihat bagian Menjalankan Aplikasi (Docker)).
4. Pastikan database berhasil diinisialisasi.
5. Buat akun pengujian sesuai role yang diperlukan.
6. Gunakan data dummy selama pengujian.

Gunakan Docker untuk penetration testing agar konfigurasi keamanan server sama dengan yang didokumentasikan. Instalasi XAMPP hanya untuk development.

### Target Pengujian

| Environment | Target URL |
|-------------|------------|
| Docker | http://localhost:8080 |

### Testing Accounts

Penguji dapat membuat akun sesuai kebutuhan pengujian.

| Role | Cara Mendapatkan Akun |
|------|----------------------|
| Karyawan | Register melalui aplikasi |
| Teknisi | Ditambahkan melalui akun administrator |
| Administrator | Dibuat menggunakan create-admin.php |

Tidak terdapat password default yang disimpan dalam repository.

### Functional Testing

- Login dan logout
- Register
- Forgot dan reset password
- Create ticket
- View ticket
- Edit dan delete ticket
- Upload dan download attachment
- Reply ticket
- Ticket assignment
- Update ticket status
- Export ticket
- Update profile
- Change password
- Manage users
- Manage categories

### Security Testing Scope

| No | Pengujian |
|----|-----------|
| 1 | Authentication Security |
| 2 | Session Management |
| 3 | Broken Access Control |
| 4 | SQL Injection |
| 5 | Cross-Site Scripting (XSS) |
| 6 | Cross-Site Request Forgery (CSRF) |
| 7 | Insecure Direct Object Reference (IDOR) |
| 8 | File Upload Security |
| 9 | Password Reset Security |
| 10 | Rate Limiting |
| 11 | Security Misconfiguration |
| 12 | Sensitive Data Exposure |

### Dokumentasi Hasil Pengujian

Setiap temuan dapat didokumentasikan menggunakan format berikut:

| Field | Keterangan |
|-------|------------|
| Vulnerability | Nama kerentanan |
| Severity | Tingkat risiko |
| Endpoint | Halaman atau endpoint terkait |
| Description | Penjelasan kerentanan |
| Steps to Reproduce | Langkah reproduksi |
| Evidence | Screenshot atau bukti pengujian |
| Impact | Dampak kerentanan |
| Recommendation | Rekomendasi perbaikan |

### Testing Rules

- Pengujian hanya dilakukan pada aplikasi yang telah diizinkan.
- Gunakan environment lokal atau staging yang disepakati.
- Jangan menggunakan data pribadi atau kredensial asli.
- Jangan melakukan pengujian terhadap sistem di luar ruang lingkup.
- Catat versi aplikasi dan environment yang digunakan.
- Dokumentasikan setiap temuan secara jelas.

---

## 🩺 Troubleshooting

| Masalah | Solusi |
|---------|--------|
| Apache tidak berjalan | Periksa konflik port dan konfigurasi httpd.conf |
| MySQL tidak berjalan | Periksa konflik port database |
| DB_PASS environment variable is not set | Pastikan environment variable sudah dikonfigurasi |
| Database connection failed | Periksa DB_HOST, DB_NAME, DB_USER, dan DB_PASS |
| Unknown database | Buat database helpdesk |
| Table doesn't exist | Pastikan schema.sql berhasil di-import |
| Unknown column | Pastikan menggunakan schema database terbaru |
| Foreign key constraint error | Gunakan database kosong dan schema yang sesuai |
| Halaman error 404 | Periksa DocumentRoot dan lokasi project |
| Halaman error 500 | Periksa log PHP dan Apache |
| CSS atau ikon tidak muncul | Periksa DocumentRoot, APP_URL, dan folder assets |
| Upload gagal | Periksa ekstensi PHP, batas upload, dan izin folder storage/uploads |
| Waktu tidak sesuai | Periksa konfigurasi timezone PHP |
| Docker port already allocated | Sesuaikan APP_PORT atau PMA_PORT |
| Perubahan schema Docker tidak muncul | Lakukan migrasi atau reset database setelah backup |

---

## 👥 Kerja Tim

Panduan Git untuk anggota tim tersedia pada:

[CONTRIBUTING.md](CONTRIBUTING.md)

### Git Workflow

```text
Create Branch
      ↓
Development
      ↓
Testing
      ↓
Git Add
      ↓
Git Commit
      ↓
Git Push
      ↓
Pull Request
      ↓
Code Review
      ↓
Merge
```

### Ketentuan Kolaborasi

- Gunakan branch sesuai pembagian tugas.
- Lakukan testing sebelum membuat Pull Request.
- Gunakan commit message yang jelas.
- Jangan mengunggah file environment yang berisi password.
- Jangan mengunggah data testing yang mengandung informasi sensitif.
- Pastikan perubahan database terdokumentasi.
- Lakukan review sebelum merge.

### Anggota Tim

| Nama | NIM | Bagian |
|------|-----|--------|
| | | |
| | | |

---

## 📌 Project Information

**Project Name:** BantuIT — IT Helpdesk

**Course:** Secure Programming

**Purpose:** Academic Project, Secure Web Application Development, and Penetration Testing.

© 2026 BantuIT