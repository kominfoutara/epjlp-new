# e-Kinerja & Presensi PJLP — Sudin Kominfotik Jakarta Utara

Sistem Informasi Manajemen **e-Kinerja, Log Aktivitas Harian, Presensi, dan Dinas Luar/Cuti** untuk Pegawai Jasa Lainnya Perorangan (PJLP) di lingkungan **Suku Dinas Komunikasi, Informatika, dan Statistik Kota Administrasi Jakarta Utara**.

---

## Ringkasan Aplikasi

Aplikasi ini mengintegrasikan pelaporan kinerja harian PJLP, pencatatan kehadiran dari mesin fingerprint, pengajuan dinas luar/sakit/izin/cuti berbasis GPS & kamera, hingga validasi berjenjang dan pelaporan eksekutif dalam satu portal web berbasis **Laravel 12 + Inertia.js + Vue 3 + PostgreSQL**.

### Peran Pengguna (Role-Based Access Control)
| Peran | Hak Akses Utama |
|---|---|
| **PJLP** | Input & kelola aktivitas harian beserta lampiran foto/PDF, lihat presensi pribadi, ajukan Dinas Luar/Sakit/Izin/Cuti, pantau kalender reminder, buat laporan kendala IT, kelola profil & kata sandi. |
| **Kasi (Kepala Seksi)** | Memantau dashboard presensi & kinerja seksi, memvalidasi aktivitas (satuan & massal) serta memverifikasi pengajuan Dinas Luar/Cuti anggota seksinya, mengelola daftar PJLP & kategori aktivitas seksi. |
| **Kasudin** | Memantau dashboard eksekutif lintas seksi, rekap aktivitas & presensi seluruh seksi, serta kalender reminder organisasi. |
| **Superadmin** | Pengelolaan penuh master seksi, akun pengguna, pendaftaran calon PJLP (akun sementara), sinkronisasi mesin fingerprint, audit log keamanan, penguncian akun, dan tindak lanjut laporan kendala IT. |

### Modul & Fitur Utama
1. **Dashboard Realtime:** Ringkasan status presensi harian per seksi (WFO, DL, Sakit, Izin, Cuti, Belum Hadir), metrik validasi aktivitas, dan grafik tren kinerja bulanan.
2. **Aktivitas Harian & Laporan Bulanan:**
   - Penginputan aktivitas dengan lampiran **1–5 foto + maks. 1 PDF** (maks. 10 MB/file, auto-kompresi foto > 5 MB via GD).
   - Validasi satuan maupun centang massal (*bulk validation*).
   - Import template Excel serta export rekap ke **Excel (`.xlsx`)** dan **PDF (`.pdf`)** lengkap dengan tautan pratinjau lampiran.
3. **Presensi & Integrasi Fingerprint:** Penarikan log mesin absensi fingerprint (SOAP/LAN), perhitungan durasi kerja otomatis, rekap kehadiran bulanan, dan export Excel/PDF.
4. **Dinas Luar (DL), Sakit, Izin & Cuti:**
   - Pengajuan berbasis **live GPS geolocation**, swafoto kamera/unggah gambar, dan dokumen pendukung PDF (surat tugas/surat keterangan).
   - Mendukung rentang **Cuti multi-hari** (`waktu` s/d `tanggal_selesai`) dengan deteksi bentrok jadwal otomatis.
5. **Reminder & Kalender Aktivitas:** Kalender status validasi harian per bulan, peringatan batas waktu input PJLP, pengingat ulang tahun pegawai (Hari-H & H-1) dengan tombol ucapan WhatsApp, integrasi hari libur nasional, dan ringkasan DL/Cuti bulanan.
6. **Pendaftaran PJLP (Akun Sementara):** Pembuatan akun sementara oleh Superadmin, pengisian formulir pendaftaran calon pegawai, persetujuan/penolakan pengajuan, serta halaman cek status pendaftaran publik (`/pendaftaran/status`).
7. **Audit Log, Notifikasi & Laporan Kendala IT:** Pencatatan login/logout & deteksi anomali keamanan, notifikasi sistem realtime, serta sistem tiket pengaduan kendala IT.
8. **Profil Saya:** Pembaruan foto profil, kontak mandiri (NIK, WhatsApp, Email), ringkasan biodata kepegawaian & PIN presensi, serta perubahan kata sandi mandiri.

---

## Tech Stack

- **Backend:** PHP 8.2+ *(produksi berjalan di PHP 8.5 NTS x64)*, Laravel 12, Inertia.js v2, Laravel Sanctum, Ziggy
- **Database:** PostgreSQL
- **Frontend:** Vue 3, Vite 7, Tailwind CSS, Lucide Icons
- **Dokumen & Laporan:** `barryvdh/laravel-dompdf`, `phpoffice/phpspreadsheet`
- **Infrastruktur Produksi:** Windows Server + IIS (Port 80 Host Header & Port Lokal) + Native PHP FastCGI + Cloudflare Tunnel (HTTP/2)

---

## Struktur Direktori Ringkas

```text
├── app/
│   ├── Console/Commands/   # Perintah migrasi legacy, sync absensi, perbaikan durasi
│   ├── Http/Controllers/   # Controller modul (Dashboard, Activity, Attendance, DinasLuar, Reminder, Profile, dll.)
│   ├── Http/Middleware/    # SecurityHeaders, HandleInertiaRequests, EnsureTemporaryUserAccess
│   ├── Models/             # Eloquent models (User, Activity, Attendance, DinasLuar, Seksi, dll.)
│   └── Services/           # Logika bisnis (Activity, Attendance, DinasLuar, Fingerprint, ImageCompression, Security)
├── config/                 # Konfigurasi Laravel (app, database, filesystems, session)
├── database/migrations/    # Skema tabel & indeks PostgreSQL
├── public/
│   ├── web.config          # URL Rewrite Laravel, limit upload 100 MB, MIME WebP/AVIF
│   └── upload/web.config   # Pemblokir eksekusi skrip (.php/.phtml/.phar) di folder upload
├── resources/js/Pages/     # Halaman Vue 3 (Inertia) untuk seluruh modul
├── routes/                 # Routing web & autentikasi
└── tests/                  # Feature & Unit test (PHPUnit)
```

---

## Instalasi Lokal (Development)

### Prasyarat
- PHP 8.2+ dengan ekstensi `pdo_pgsql`, `pgsql`, `gd`, `fileinfo`, `intl`, `zip`, `mbstring`, `openssl`
- Composer 2
- Node.js 20+ & npm
- PostgreSQL 14+

### Langkah Setup Lokal
```bash
# 1. Clone repository
git clone https://github.com/kominfoutara/epjlp-new.git
cd epjlp-new

# 2. Install dependency backend & frontend
composer install
npm install

# 3. Siapkan environment & application key
cp .env.example .env
php artisan key:generate
```

Sesuaikan koneksi PostgreSQL di file `.env` (`DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, serta `APP_TIMEZONE=Asia/Jakarta`), lalu jalankan:

```bash
# 4. Migrasi database & tautan storage
php artisan migrate
php artisan storage:link

# 5. Jalankan server development (Laravel + Vite)
composer run dev
# atau terpisah:
php artisan serve
npm run dev
```

Untuk menjalankan automated test:
```bash
php artisan test
```

---

## Panduan Deployment Produksi (Windows Server + IIS + FastCGI + Cloudflare Tunnel)

### Arsitektur Routing
```text
Browser (HTTPS) ──► Cloudflare Tunnel (HTTP/2) ──► IIS Port 80 (Host Header) ──► Native FastCGI (php-cgi.exe)
Akses Lokal     ─────────────────────────────────► IIS Port Lokal (mis. 8000) ─► Native FastCGI (php-cgi.exe)
```

### 1. Persiapan Kode & Build Produksi
```powershell
git clone https://github.com/kominfoutara/epjlp-new.git C:\APPS\epjlp-new
Set-Location C:\APPS\epjlp-new

composer install --no-dev --optimize-autoloader
npm ci
npm run build

# Pastikan file public\hot TIDAK ada di produksi agar aset selalu memuat dari public\build
Remove-Item public\hot -Force -ErrorAction SilentlyContinue
```

### 2. Konfigurasi `.env` Produksi
Salin `.env.example` ke `.env`, generate key (`php artisan key:generate`), dan pastikan parameter penting berikut terisi:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://domain-anda.kominfotikju.com
APP_TIMEZONE=Asia/Jakarta
LOG_LEVEL=warning

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=nama_database
DB_USERNAME=user_db_aplikasi
DB_PASSWORD=password_kuat

SESSION_DRIVER=file
SESSION_PATH=/
SESSION_DOMAIN=null
# Biarkan SESSION_SECURE_COOKIE tidak diset (null) agar akses HTTPS domain & HTTP localhost sama-sama berjalan

FINGERPRINT_IP=10.x.x.x
FINGERPRINT_KEY=0
FINGERPRINT_PORT=80
```

Lalu jalankan migrasi dan tautan storage:
```powershell
php artisan migrate --force
php artisan storage:link
php artisan optimize:clear
```

### 3. Konfigurasi PHP (`php.ini`) & IIS
- **PHP (`php.ini`):**
  - `upload_max_filesize = 55M`, `post_max_size = 100M`, `memory_limit = 512M`
  - `max_execution_time = 120`, `max_input_time = 120`
  - `upload_tmp_dir = "C:\PHP\tmp"` *(berikan izin `Modify` ke `IIS_IUSRS` dan `IUSR`)*
  - `expose_php = Off`, `session.use_strict_mode = 1`, `session.cookie_httponly = 1`
  - **OPcache aktif:** `opcache.enable=1`, `opcache.memory_consumption=256`, `opcache.interned_strings_buffer=16`, `opcache.max_accelerated_files=20000`, `opcache.validate_timestamps=1`, `opcache.revalidate_freq=60`
- **IIS Site & AppPool:**
  - Document Root mengarah ke folder **`public`** (`...\epjlp-new\public`).
  - AppPool: **No Managed Code**, `startMode = AlwaysRunning`, `idleTimeout = 00:00:00`, `periodicRestart.time = 00:00:00`, jadwal recycle harian pukul `03:00:00`.
  - Website: aktifkan **`preloadEnabled = True`** (memerlukan fitur Windows `IIS-ApplicationInit`) agar proses `w3wp.exe` dan `php-cgi.exe` langsung *warm* tanpa cold start.
  - Binding ganda pada 1 Site:
    1. `http *:80:<domain-anda>` *(untuk Cloudflare Tunnel)*
    2. `http *:8000:` *(untuk akses lokal)*
  - Izin NTFS `Modify` untuk `IIS_IUSRS` & `IUSR` pada folder `storage`, `bootstrap\cache`, dan `public\upload`.
  - Pastikan `storage\app\public\web.config` dan `public\upload\web.config` memblokir ekstensi `.php`, `.phtml`, dan `.phar` melalui `<requestFiltering><fileExtensions>`.
- **Cloudflare Tunnel (Zero Trust Dashboard):**
  - Arahkan Public Hostname `<domain-anda>` ke Service **`HTTP`** -> **`localhost:80`** dengan **HTTP Host Header dikosongkan** (default).
  - Jalankan service `cloudflared` dengan flag `--protocol http2`.

### 4. Prosedur Update Kode di Server
Setiap kali ada pembaruan dari GitHub:
```powershell
Set-Location C:\APPS\epjlp-new
git pull origin main
composer install --no-dev --optimize-autoloader
npm ci
npm run build
Remove-Item public\hot -Force -ErrorAction SilentlyContinue
php artisan migrate --force
php artisan optimize:clear
Restart-WebAppPool -Name "ekinerja"
```

> **Catatan PostgreSQL pasca-restore dump:** Apabila database baru saja di-restore dari file `.sql`, pastikan seluruh sequence `id` disinkronkan ke `MAX(id)` masing-masing tabel agar tidak terjadi error `duplicate key value violates unique constraint`.

---

## Lisensi

Hak cipta internal **Suku Dinas Komunikasi, Informatika, dan Statistik Kota Administrasi Jakarta Utara**. Dibangun di atas framework Laravel (MIT License).
