# e-Kinerja PJLP

Aplikasi Laravel, Inertia, dan Vue untuk presensi, aktivitas harian, Dinas Luar, rekap, reminder, serta administrasi PJLP. Database yang digunakan untuk pengembangan saat ini adalah salinan PostgreSQL `ekinerja`.

Panduan persiapan production dan batas verifikasinya ada di [docs/DEPLOY.md](docs/DEPLOY.md). Riwayat perubahan di bawah ini mencatat keputusan dan eksekusi sebelumnya; angka audit serta status tes berlaku pada tanggal yang tertulis, bukan status otomatis lingkungan production.

## Pencocokan seksi setelah normalisasi database

Nilai seksi kanonis yang dipakai aplikasi adalah `Astik`, `KIP`, `ID`, `Tata Usaha`, dan `Pimpinan`. Filter, rekap, otorisasi Kasi, kategori aktivitas, presensi, dinas luar, reminder, dashboard, dan badge notifikasi mencocokkan nilai seksi secara persis melalui `User::scopeSeksi()` atau `User::normalizeSeksi()`. Input lama seperti `Seksi ASTIK` atau `Subbagian Tata Usaha` hanya dinormalisasi saat diterima; query tidak lagi memakai pencarian substring yang bisa mencampur `ID` dengan nama lain. Daftar pilihan kategori diambil dari tabel `seksi` yang aktif, dan penyimpanan kategori menolak seksi yang tidak terdaftar. Perintah impor lama yang menyimpan pengguna atau kategori juga menormalisasi nama seksi sebelum menulis. Perubahan ini tidak memigrasikan atau mengubah record yang sudah ada; pengujian otomatis belum dijalankan.

Form tambah/edit pengguna, direktori PJLP, pendaftaran, dan persetujuan pendaftaran memvalidasi seksi terhadap nama pada tabel `seksi` yang aktif. Nilai alias dinormalisasi sebelum validasi dan disimpan sebagai nama kanonis; input yang tidak terdaftar ditolak. Form master seksi juga menormalisasi nama dan mencegah nama aktif yang sama. Seksi yang masih dirujuk pengguna, kategori, atau pengajuan pendaftaran tidak dapat diganti nama, dinonaktifkan, atau dihapus melalui modul master agar referensi lama tetap cocok. Contoh: input `Seksi ASTIK` menjadi `Astik` jika `Astik` aktif di master; `Seksi Lain` ditolak jika tidak terdaftar. Perubahan ini tidak menjalankan pembaruan data atau migrasi.

## Ekspor Validasi Aktivitas

Tombol **Tarik Data** pada halaman Validasi Aktivitas menghasilkan Excel atau PDF dengan kolom berurutan: No, Tanggal, Jam Mulai, Jam Selesai, Kategori, Lokasi / Unit, Uraian Tugas & Capaian, Status Validasi, Catatan Atasan, dan Tautan Lampiran. Filter tanggal, seksi, status, nama/PIN, dan pegawai tetap diterapkan sebelum ekspor. Jika jam, catatan, atau lampiran kosong, sel menampilkan `-`. Excel menaruh URL lampiran dalam satu sel terpisah; tautan pertama bisa diklik dan URL lainnya bisa disalin. PDF menampilkan tautan Foto/PDF yang bisa diklik. PDF memakai halaman A4 mendatar agar sepuluh kolom terbaca. Ekspor tidak mengubah data aktivitas.

## Ringkasan presensi harian PJLP

Card **DL** pada halaman Monitoring Presensi tetap menampilkan Sakit, Izin, dan Cuti, serta menambahkan jumlah **DL Awal**, **DL Akhir**, dan **DL Penuh** untuk tanggal dan seksi terpilih. Setiap jenis DL menghitung PJLP aktif tanpa scan pada tanggal itu yang mempunyai pengajuan disetujui atau keterangan absensi sesuai jenis tersebut. Status `DL DITOLAK` tidak dihitung sebagai DL. Angka DL juga digunakan saat menghitung card Belum Hadir. Perubahan ini hanya pada perhitungan dan tampilan; data database tidak diubah.

Pada halaman Monitoring Presensi, card menghitung PJLP aktif menurut tanggal dan seksi terpilih; pencarian nama/PIN hanya menyaring daftar pegawai. **PJLP Hadir** menghitung pegawai yang memiliki scan masuk pada tanggal itu, termasuk yang sudah scan pulang. **Belum Hadir** menghitung PJLP aktif tanpa scan masuk yang juga tidak tercatat sakit, izin, cuti, atau dinas luar pada tanggal itu. **Belum Scan Pulang** adalah bagian dari PJLP Hadir yang belum memiliki scan pulang; angka ini tidak menunjukkan lokasi fisik pegawai. **Hadir Terlambat** hanya menghitung pegawai hadir dengan durasi terlambat. Sakit, izin, cuti, dan dinas luar menghitung pegawai tanpa scan pada tanggal itu berdasarkan pengajuan yang disetujui atau keterangan absensi yang tersimpan. Contoh: PJLP yang scan masuk dan pulang dihitung satu kali pada PJLP Hadir dan tidak masuk Belum Scan Pulang atau Belum Hadir. Angka card berasal dari data harian, bukan total bulanan. Data atau skema database tidak diubah oleh penyesuaian card ini; perilaku belum diverifikasi dengan pengujian otomatis.

## Impor data aplikasi lama ke PostgreSQL

Dump MySQL `database/epjlp_old.sql` diproses dengan parser `scripts/legacy-dump-rows.cjs`; SQL lama tidak dieksekusi pada PostgreSQL. Gunakan `php artisan legacy:audit-postgres` untuk audit baca saja dan `php artisan legacy:import-postgres` untuk melihat rencana tambahan. Perintah `php artisan legacy:import-postgres --apply` hanya menambahkan catatan yang belum terwakili, tidak menghapus atau memperbarui baris aktif, membuat cadangan `pg_dump` terlebih dahulu, lalu menulis baris database dalam satu transaksi. Akun sumber dicocokkan berdasarkan username dan PIN; jika tidak cocok, impor dibatalkan. Absensi dicocokkan berdasarkan PIN dan tanggal, aktivitas berdasarkan pengguna/nomor/tanggal/jam/uraian, DL berdasarkan pengguna/tipe/waktu/keterangan, kategori berdasarkan nama dan seksi, serta laporan berdasarkan pengguna dan periode. ID baru diberikan oleh sequence PostgreSQL sehingga benturan ID lama tidak menimpa catatan yang sudah ada. Status dan tanggal sumber dipertahankan; variasi ejaan tipe DL dinormalisasi ke `DL AWAL`, `DL AKHIR`, atau `DL PENUH`.

Pada 14 Desember 2026 impor ke database lokal `ekinerja` menambahkan **87 absensi, 1.444 aktivitas, 252 DL, 7 kategori aktivitas, dan 3 laporan bulanan**. Sebanyak 24 akun sumber sudah cocok dengan akun yang ada, sehingga tidak dibuat ulang. Audit baca saja setelah impor menunjukkan 0 baris sumber yang belum terwakili pada keenam tabel. Jumlah akhir: 25 pengguna, 3.752 absensi, 13.753 aktivitas, 256 DL, 59 kategori, dan 3 laporan bulanan. Cadangan terakhir ada di `storage/app/backups/before_legacy_import_20261214_080936.dump`; cadangan dari percobaan pertama juga disimpan. Percobaan pertama gagal karena sequence ID lama dan transaksi database dibatalkan; sequence diselaraskan sebelum impor berhasil.

Audit nilai sumber dan target menemukan baris yang sudah ada tetapi tidak identik: 4 profil pengguna, 3.166 status absensi, 66 pasangan scan, 350 status aktivitas, dan 1.116 referensi lampiran aktivitas. Kelompok tersebut dapat saling tumpang tindih. Nilai target aktif **dipertahankan** agar perubahan setelah migrasi awal tidak tertimpa; dump sumber tetap tersedia sebagai arsip nilai lama. Karena itu, “0 baris belum terwakili” berarti seluruh identitas baris sumber sudah punya padanan, bukan seluruh kolom kedua sistem identik. Perbedaan ini perlu ditinjau sebelum memilih pemulihan nilai lama tertentu.

Dump SQL hanya memuat **referensi**, bukan isi berkas lampiran. Dari 252 foto DL yang dirujuk, 140 tersedia di `public/upload/dinas_luar` dan telah disalin ke `storage/app/public/dinas_luar`; 112 foto DL tidak tersedia. Sebanyak 11.780 referensi lampiran aktivitas juga tidak memiliki berkas fisik pada lokasi penyimpanan proyek yang diperiksa. Referensi database dipertahankan agar berkas bisa dipulihkan bila arsip upload aplikasi lama tersedia. Tautan berkas tersebut belum dapat dipakai sampai arsip fisiknya disalin. Tidak ada pengujian otomatis yang dijalankan dalam impor ini.

## Rekap absensi bulanan

Pada halaman **Presensi Saya** milik PJLP, tombol **Unduh Excel** dan **Unduh PDF** mengambil rekap absensi bulanan untuk bulan/tahun yang dipilih di halaman tersebut. Berkas hanya memuat PJLP yang sedang login; parameter `user_id` dan filter seksi dari URL tidak dapat memperluas cakupannya. Nama PJLP dicantumkan pada header laporan. Contoh: memilih Desember 2026 menghasilkan rekap Desember 2026 atas nama PJLP yang login. Tombol unduh pada halaman monitoring pengelola tetap menghasilkan laporan presensi harian sesuai tanggal dan filter yang dipilih. Perubahan ini tidak mengubah database; ekspor belum diuji secara otomatis.

Pada halaman **Rekap Absensi**, unduhan untuk satu PJLP memuat ringkasan bulanan beserta rincian setiap tanggal sampai hari ini (atau akhir bulan untuk periode lampau). Excel menaruh rincian pada sheet **Rincian Harian**; PDF menampilkan rincian setelah ringkasan. Keduanya memakai hasil `getMonthlyCalculation()` yang sama dengan halaman: scan, status, terlambat, pulang cepat, lembur, lembur yang dialokasikan untuk keterlambatan, sisa alokasi, pengurangan waktu, dan potongan absen. Total pengurangan adalah pengurangan waktu ditambah potongan absen. Pada unduhan untuk seluruh pegawai, format tetap ringkasan lintas pegawai. Perubahan ini belum diuji secara otomatis dan tidak memerlukan migrasi database.

Tanda tangan PDF presensi harian dan rekap bulanan membaca akun pejabat aktif pada tabel `users`. Kasudin dipilih dari akun role `Kasudin` dengan jabatan Kepala Suku Dinas. Blok kanan PDF rekap berjudul **Kepala Seksi / Verifikator Kinerja — Suku Dinas Kominfotik Jakarta Utara**; untuk rekap satu PJLP, namanya diambil dari akun Kasi aktif pada seksi PJLP tersebut. Untuk rekap seluruh pegawai, atau jika tidak ada tepat satu Kasi yang cocok, nama ditampilkan sebagai **Belum ditetapkan** agar pejabat tidak salah atribusi. Skema `users` belum memiliki kolom NIP; nilai `nrk` ditampilkan sebagai NIP hanya jika berupa 18 digit, selain itu `-`. Admin perlu melengkapi identitas pejabat pada data user sebelum memakai PDF sebagai naskah dinas. Tidak ada perubahan database dari pembaruan ini dan hasil PDF belum diuji secara otomatis.

### Kecocokan seksi ASTIK pada aktivitas

Pemilik aktivitas dapat menghapus catatan miliknya yang masih berstatus `Menunggu` dari daftar desktop atau mobile. Tombol Hapus tidak muncul untuk `Diterima`/`Disetujui` maupun `Ditolak`; server menerapkan aturan yang sama dan menghapus hanya bila status di database masih `Menunggu` saat perintah dijalankan. Lampiran tetap disimpan untuk audit atau pemulihan, dan log penghapusan dicatat. Contoh: aktivitas yang berubah menjadi `Diterima` ketika halaman masih terbuka akan ditolak saat tombol Hapus dikirim. Perubahan soft delete memerlukan migrasi kolom `deleted_at`.

Penghapusan tersebut sekarang memakai soft delete: migrasi `2026_12_16_000006_add_deleted_at_to_aktivitas.php` menambahkan `aktivitas.deleted_at`. Baris aktivitas dan berkas lampiran tetap tersimpan untuk audit atau pemulihan; query Eloquent pada daftar, dashboard, rekap, Reminder, notifikasi, dan perhitungan lembur mengecualikan baris dengan `deleted_at` terisi. Contoh: menghapus aktivitas Menunggu akan mengisi `deleted_at`, menghilangkannya dari daftar aktif dan rekap, tetapi tidak menghapus bukti foto/PDF. Migrasi perlu dijalankan pada setiap database target sebelum kode ini digunakan. Skrip impor lama yang memakai `DB::table('aktivitas')` secara langsung perlu memperhitungkan `deleted_at` bila dijalankan kembali.

Pada database duplikat `ekinerja`, backup `database/backups/ekinerja-before-activity-soft-delete-20261216-084918.dump` dibuat sebelum migrasi dan migrasi `2026_12_16_000006` telah dijalankan. Pemeriksaan baca sesudahnya menunjukkan kolom `deleted_at` tersedia, 13.191 aktivitas tetap ada, dan belum ada baris yang ditandai terhapus. Perilaku klik Hapus belum diuji melalui tes otomatis atau browser pada tahap ini.

Run suite lebih luas pada 16 Desember 2026 memakai PostgreSQL khusus tes `ekinerja_test_20261216_083137` dan folder public/storage sementara untuk mengisolasi unggahan. Tes audit integritas migrasi lama dikecualikan karena hardcode koneksi MySQL `epjlp` di luar lingkungan tes. Run awal menemukan dua ekspektasi tes lama yang tidak sesuai dengan respons hapus aktivitas terlarang dan kolom ekspor Excel; keduanya sudah diperbarui. Build produksi Vite sebelumnya berhasil; pemeriksaan browser dan lingkungan produksi belum dilakukan.

Verifikasi akhir dengan izin terpisah pada database dan folder unggahan khusus tes lulus **207 tes dan 1.320 assertion**. Tes audit integritas migrasi MySQL lama tetap dikecualikan; validasi tampilan browser, konfigurasi server produksi, serta arsip berkas unggahan produksi belum dilakukan. Perintah `npm run build` sebelumnya berhasil. Kode dan migrasi soft delete tersedia; migrasi `2026_12_16_000006` sudah dijalankan pada database duplikat `ekinerja`.

Notifikasi pengajuan dan pembaruan aktivitas PJLP kini dikirim hanya ke akun Kasi aktif pada seksi yang sama; aktivitas Kasi tetap diberitahukan kepada Kasudin. Notifikasi aktivitas lama yang pernah dikirim sebagai broadcast ke semua Kasi hanya muncul untuk Kasi pada seksi PJLP pengaju. Contoh: aktivitas PJLP Astik muncul pada Kasi Astik, tidak pada Kasi KIP. Jika PJLP belum memiliki seksi atau tidak ada Kasi aktif pada seksinya, tidak ada notifikasi Kasi yang dikirim; aktivitas tetap tersimpan dan dapat dilihat dari daftar validasi. Perubahan ini tidak memerlukan migrasi database. Perilaku ini sudah ditinjau secara statis, belum diuji otomatis atau lewat browser pada perubahan terakhir.

Log sistem memakai `activity_logs.seksi_id` untuk relasi dan filter seksi. Kolom `user_seksi` tetap menyimpan nama seksi pada saat kejadian, supaya riwayat tidak berubah ketika pengguna berpindah seksi atau data master diubah. Kasi hanya melihat log dan statistik pada seksinya; Superadmin dan Kasudin dapat memilih seksi dari filter. Migrasi `2026_12_16_000007` menambah relasi dan mengisi ID log lama berdasarkan snapshot nama seksi, serta menyelaraskan `users.seksi_id` dan nama seksi yang cocok dengan master. Nama lama yang tidak cocok dibiarkan tanpa relasi untuk ditinjau manual.

Pada database duplikat `ekinerja`, backup `database/backups/ekinerja-before-log-seksi-20261216-091215.dump` dibuat, lalu migrasi `2026_12_16_000007` dijalankan secara khusus pada 16 Desember 2026. Audit baca sesudah migrasi: 25 pengguna dan 146 log tetap ada; tidak ada `seksi_id` yang kosong atau tidak sesuai pada baris yang memiliki nama seksi. Migrasi pending lain tidak dijalankan.

`users.seksi_id` menjadi acuan relasi. Pada tahap awal, kolom `users.seksi` dipertahankan sementara untuk kompatibilitas data dan alat impor legacy. Menulis nama seksi akan menyelaraskan ID; menulis ID tanpa nama akan menyelaraskan nama. Audit ketergantungan legacy dilakukan sebelum migrasi penghapusan kolom di bawah. Tes otomatis dan pemeriksaan browser belum dijalankan pada perubahan ini.

Tahap lanjutan normalisasi pengguna: formulir kelola pengguna, pendaftaran PJLP, persetujuan akun, dan kategori aktivitas mengirim `seksi_id` dari pilihan master; nama pada pengajuan tetap disimpan sebagai snapshot. Filter direktori pengguna, PJLP, kategori aktivitas, aktivitas, absensi, dinas luar, dan dashboard memakai ID seksi pada URL, sementara parameter nama lama tetap diterima untuk kompatibilitas tautan lama. Scope `User::seksi()` dan `ActivityCategory::seksi()` mencari ID master, dan nama seksi pada respons, rekap, serta ekspor dibaca melalui relasi `seksiData` saat ID tersedia. Perhitungan dashboard, badge, pengingat, dan pembatasan akses Kasi yang sebelumnya membandingkan `users.seksi` langsung sekarang memakai `users.seksi_id`. Contoh: memilih Astik pada rekap mengirim `seksi_id` Astik; ekspor memakai ID yang sama dan menampilkan nama Astik dari master.

Sebelum migrasi penghapusan kolom, `users.seksi` dan `kategori_aktivitas.seksi` masih dipertahankan untuk kompatibilitas alat impor legacy. Pada tahap pemindahan query dan formulir, belum ada migrasi database atau tes otomatis yang dijalankan. Build frontend dan pemeriksaan sintaks PHP berhasil; perilaku browser belum diverifikasi.

Tahap penghapusan kolom pada 16 Desember 2026: setelah backup `database/backups/ekinerja-before-drop-duplicate-seksi-20261216-130224.dump`, migrasi `2026_12_16_000008_drop_duplicate_seksi_names.php` dijalankan khusus pada database duplikat `ekinerja`. Migrasi menolak data yang nama seksinya tidak cocok dengan `seksi_id`, lalu menghapus kolom fisik `users.seksi` dan `kategori_aktivitas.seksi`. Audit baca sesudah migrasi menunjukkan 25 pengguna dan 32 kategori tetap ada, kedua kolom nama sudah tidak ada, dan seluruh baris tetap memiliki `seksi_id`. Nama seksi pada respons aplikasi dihasilkan dari relasi master. `activity_logs.user_seksi` dan `registration_submissions.seksi` tetap ada sebagai snapshot historis. Alat impor PostgreSQL membaca ID master dan hanya menulis kolom nama bila kolom itu masih tersedia. Perintah impor MySQL lama tetap khusus MySQL dan tidak dipakai pada database PostgreSQL. Migrasi lain, seeder, dan tes otomatis tidak dijalankan pada tahap ini; tampilan browser belum diverifikasi.

Audit lanjutan baca saja pada database duplikat `ekinerja`: 25 pengguna dan 32 kategori aktivitas memiliki `seksi_id` yang terisi dan cocok dengan nama seksi tersimpan; tidak ada data yang diubah oleh audit. Perintah impor PostgreSQL tambahan, impor dump SQL, serta migrasi kategori legacy kini mencocokkan seksi lewat ID master dan menolak kategori sumber yang seksinya tidak ditemukan. Seeder contoh juga memilih Astik lewat ID. Perintah impor dan seeder **tidak dijalankan**; perintah `legacy:import` lama tetap khusus MySQL dan masih memiliki operasi truncate, sehingga tidak dipakai dalam proses deploy PostgreSQL. Kolom nama lama tetap diperlukan sampai seluruh jalur legacy diputuskan dan migrasi penghapusan kolom disetujui terpisah.

Audit suite terisolasi 16 Desember 2026: PostgreSQL khusus tes yang kosong dimigrasikan oleh `RefreshDatabase`; database aplikasi `ekinerja` tidak menjadi target. Sebanyak 175 tes dijalankan: 1 error dan 11 kegagalan. Kegagalan validasi aktivitas `Diterima` mengungkap perbedaan antara skema baru dan nilai lama; migrasi `2026_12_16_000005_allow_legacy_accepted_activity_status.php` menambahkan nilai tersebut ke constraint PostgreSQL/MySQL. Migrasi ini **belum dijalankan pada database aplikasi**. Kegagalan lain mencakup ekspektasi tes lama untuk lampiran foto wajib, registrasi langsung, perubahan seksi yang sedang dipakai, format tanggal DL, dan hitungan status permohonan; masing-masing perlu ditinjau terhadap aturan terbaru sebelum tes diperbarui. Tes Reminder juga masih membuat controller tanpa dependensi yang kini wajib. Tes audit MySQL lama dan dua berkas tes yang menulis langsung ke folder unggahan tidak disertakan dalam run tersebut. Belum ada run ulang setelah perbaikan seeder dan migrasi disiapkan.

Run berikutnya pada PostgreSQL khusus tes (bukan salinan data `ekinerja`) menjalankan 175 tes dengan 1 error dan 11 kegagalan; 1.102 assertion selesai. Temuan skema `Diterima` terulang pada dua alur validasi, sementara beberapa ekspektasi lama tidak sesuai dengan aturan saat ini. Build produksi Vite berhasil (2.518 modul, 17 detik). Status siap deploy **belum dapat dinyatakan** sampai migrasi constraint pada target, pembaruan tes sesuai aturan, dan run verifikasi berikutnya selesai. Database aplikasi tidak disentuh oleh run tes.

Setelah persetujuan, backup `database/backups/ekinerja-before-status-constraint-20261216-083644.dump` dibuat dan migrasi status `Diterima` dijalankan pada database duplikat `ekinerja`. Satu run ulang pada PostgreSQL khusus tes menghasilkan 175 tes, 1.140 assertion, 0 error, dan 4 kegagalan. Tiga kegagalan berasal dari ekspektasi tes lama (foto keenam, label `Diterima`), dan sudah diperbarui. Satu temuan perilaku nyata: Dashboard menghitung pengajuan Sakit/Izin/Cuti/DL berstatus `Menunggu` sebagai status hadir final, sedangkan feed absensi tidak. Dashboard kini hanya menghitung status disetujui; permohonan Menunggu tetap tampil dengan labelnya. Perubahan terakhir ini belum diuji ulang karena kebijakan izin satu run tes.

Verifikasi akhir setelah izin tes ulang: suite terpilih pada PostgreSQL khusus tes `ekinerja_test_20261216_083137` lulus **175 tes dan 1.157 assertion**. Tes `DataMigrationIntegrityTest` yang mengakses MySQL lain serta `ProfileTest` dan `SuperadminRekapAktivitasTest` yang menulis langsung ke folder unggahan proyek tetap dikecualikan. Build frontend produksi sebelumnya berhasil. Pemeriksaan baca sesudah tes memastikan database aplikasi `ekinerja` masih berisi 25 pengguna, 13.191 aktivitas, dan 355 DL. Ini bukan verifikasi tampilan browser atau deployment server.

Lampiran aktivitas harian kini opsional saat tambah maupun edit. Jika diunggah, batas tetap maksimal 5 foto dan 1 dokumen PDF, masing-masing maksimal 10 MB. Contoh: aktivitas tanpa lampiran dapat disimpan; aktivitas dengan 2 foto dan 1 PDF juga dapat disimpan; foto keenam atau PDF kedua ditolak. Menghapus seluruh lampiran saat edit diperbolehkan. Batas diperiksa di form dan server; impor Excel tetap dapat membuat aktivitas tanpa lampiran. Tidak ada migrasi database.

Seeder pengembangan kini membuat satu kategori per `(seksi_id, nama)` memakai nama seksi dari master. Varian teks seperti `Seksi ASTIK` tidak lagi disemai sebagai baris terpisah; ini menjaga constraint unik kategori pada database baru. Perubahan seeder tidak mengubah data database yang sedang berjalan sampai seeder dijalankan secara terpisah.

Filter pegawai dan daftar kategori aktivitas menerima `ASTIK` dari master seksi serta `Astik` dari profil pengguna lama sebagai seksi yang sama. Saat Kasi ASTIK membuka Validasi Aktivitas, pegawai aktif pada kedua bentuk nama tetap termasuk; saat PJLP ASTIK membuka form aktivitas atau mengimpor Excel, kategori pada kedua bentuk nama tersedia. Contoh: pengguna dengan seksi `Astik` dapat memilih kategori yang tersimpan dengan seksi `ASTIK`. Pencocokan ini tidak mengubah data database. Daftar aktivitas tetap mengikuti bulan dan filter status yang dipilih.

Pada halaman **Kategori Aktivitas**, Kasi dan PJLP hanya melihat kategori seksinya; pilihan semua seksi disembunyikan dan parameter URL dari seksi lain diabaikan. Kasi dapat menambah dan mengubah kategori hanya untuk seksinya. Admin dan Superadmin dapat memfilter semua seksi. Saat kategori disimpan, nama seksi diambil dari master aktif, sehingga `Astik` pada profil tersambung ke `ASTIK` di master. Kasudin dapat melihat daftar, tetapi tidak mengelola kategori. Tidak ada migrasi atau perubahan data otomatis.

### Kalender SKB untuk PJLP

Mulai pembaruan ini, pada tanggal libur nasional atau cuti bersama di kalender, aktivitas kerja dengan status `Disetujui`/`Diterima` dan kategori kerja resmi dapat menjadi dasar saldo lembur **jika tidak ada pasangan scan dan tidak ada DL kerja disetujui**. Durasi dihitung dari gabungan rentang jam mulai–selesai aktivitas yang disetujui, sehingga rentang tumpang tindih tidak dihitung ganda, maksimal 8 jam per tanggal. Urutan sumbernya: pasangan scan, DL kerja disetujui (8 jam), lalu aktivitas disetujui. Aktivitas Menunggu/Ditolak, kategori lama tanpa ID master, rentang jam tidak valid, dan aktivitas pada tanggal yang memiliki Cuti/Sakit/Izin disetujui tidak menghasilkan kredit dari aktivitas. Contoh: dua aktivitas disetujui 08:00–11:00 dan 10:00–13:00 menghasilkan 5 jam, bukan 6 jam. Perubahan ini menghitung ulang rekap saat dibuka tanpa mengubah baris absensi atau aktivitas tersimpan; dampak pada periode lama perlu ditinjau sebelum keputusan pembayaran.

Kalender libur kini disimpan di tabel `kalender_hari_libur` dengan tanggal, jenis (`national_holiday` atau `joint_leave`), nama, sumber (`api` atau `admin`), dan pembuat input admin. Sinkronisasi API mengganti hanya baris bersumber `api` pada tahun terkait; input admin tetap ada. Pada Rekap Absensi, Superadmin dan Kasudin dapat menambah atau menghapus **Cuti Bersama (Admin)**. Kasi dapat menarik kalender API; PJLP hanya melihatnya. Rekap Absensi dan Reminder membaca tanggal efektif dari tabel yang sama. Contoh: admin menambah cuti bersama 29 Desember; tanggal tersebut langsung dianggap libur PJLP dalam perhitungan, sementara aktivitas kerja pada tanggal itu tetap dapat dicatat. Input admin yang sama dengan tanggal API tampil sebagai keterangan tambahan pada tanggal yang sama. Perubahan ini memerlukan migrasi `2026_12_16_000004_create_kalender_hari_libur_table.php`; pada database duplikat migrasi telah dijalankan dan kalender 2026 disinkronkan. Tahun lain diambil saat diperlukan atau lewat tombol tarik API. Cache file lama masih menjadi cadangan baca bila tabel belum berisi tahun tersebut.

Libur nasional dan cuti bersama dalam kalender SKB berlaku sebagai hari libur PJLP. PJLP yang ditugaskan bekerja pada tanggal tersebut tetap dapat mengisi aktivitas harian; pengisian aktivitas tidak otomatis mengubah status absensi atau membuat pengajuan DL. Kalender dipakai untuk Reminder, jumlah hari kerja, pengecualian ALPA/potongan pada rekap absensi, dan kompensasi kerja pada libur SKB (maksimal 8 jam dari pasangan scan atau DL disetujui sesuai aturan rekap). Satu tanggal yang memiliki lebih dari satu entri API dihitung sekali dengan seluruh keterangannya ditampilkan. Kalender ditarik otomatis ketika rekap atau Reminder membutuhkannya; tombol **Tarik Kalender SKB dari API** dapat dipakai untuk memperbarui setelah keputusan SKB berubah. Kegagalan API mempertahankan cache sebelumnya; cache lama yang hanya berisi libur nasional ditandai di halaman dan tetap dipakai sampai kalender lengkap berhasil ditarik. Jika belum ada cache dan API gagal, tanggal SKB belum dapat dikecualikan dari perhitungan. Tidak ada migrasi database.

Admin, Kasi, dan Kasudin dapat memilih tahun di Rekap Absensi lalu menekan **Tarik Kalender SKB dari API**. Aplikasi mengambil kalender Indonesia dari [Indonesian Holidays API](https://github.com/ahrulsyamil/indonesian-holidays), menyimpan tanggal `national_holiday` dan `joint_leave` di tabel kalender per tahun, dan menampilkan daftar serta waktu tarik terakhir. Tahun yang belum tersimpan ditarik otomatis saat rekap atau Reminder dibuka. Tanggal libur SKB tidak dihitung sebagai hari kerja, potongan absen, atau pengurangan waktu. Jika API gagal atau data tidak valid, kalender tersimpan sebelumnya tetap dipakai. Tarik ulang tahun yang sama memperbarui kalender tanpa mengubah baris absensi; data `ALPA` lama tidak dihapus, tetapi diabaikan oleh perhitungan pada tanggal libur. Cuti bersama dari SKB juga dimasukkan sebagai hari libur PJLP; cocokkan kalender API dengan keputusan resmi sebelum memakai hasil untuk pembayaran. Migrasi tabel kalender diperlukan pada instalasi lain. Server harus dapat mengakses `https://indonesian-holidays.ahrulsyamil.com` dan cache file Laravel harus dapat ditulis untuk cadangan lama.

Saat kalender Reminder dibuka, tahun yang belum tersimpan ditarik otomatis dari API yang sama. Kalender, jumlah hari kerja efektif, dan label libur SKB memakai hasil tersimpan itu. Kegagalan API tidak menggagalkan halaman; percobaan ulang dibatasi setiap 30 menit dan halaman menampilkan bahwa kalender SKB belum tersedia. Kalender lengkap yang sudah tersimpan tidak ditarik ulang otomatis; tombol pada Rekap Absensi dapat dipakai untuk memperbaruinya. Membuka Reminder pertama kali dapat membutuhkan waktu tambahan sampai batas waktu permintaan API 15 detik.

Sumber sebelumnya (Nager.Date) hanya mengirim 8 tanggal Indonesia untuk 2026, sehingga cache dari sumber itu diabaikan. API Indonesia berbasis SKB 3 Menteri mengirim 17 libur nasional untuk 2026; `national_holiday` dengan `is_national = true` dan `joint_leave` disimpan. Saat ini dokumentasi sumber mencantumkan cakupan 2025 dan 2026. Tahun lain yang belum tersedia akan ditolak dengan pesan jelas dan tidak mengganti kalender yang valid.

PHP cURL di lingkungan Windows lokal pernah gagal dengan `cURL error 60` karena tidak menemukan CA penerbit. Permintaan API hari libur sekarang memakai bundle CA Mozilla di `resources/certs/cacert.pem`, diunduh dari [curl CA Extract](https://curl.se/docs/caextract.html), melalui opsi `verify` Guzzle. Verifikasi TLS tetap aktif. Perbarui bundle tersebut secara berkala dari sumber yang sama, terutama saat sertifikat kedaluwarsa. Jika kegagalan tetap terjadi, periksa akses HTTPS, izin baca file bundle, dan konfigurasi proxy/TLS server; jangan menonaktifkan verifikasi sertifikat.

Halaman **Rekap Absensi** menampilkan rekap seluruh PJLP atau satu nama pada periode bulanan. Admin dan Kasudin dapat memilih seksi dan nama; Kasi hanya dapat melihat seksi sendiri, termasuk pada ekspor; PJLP hanya melihat dirinya. Pilih nama untuk melihat rincian harian dan unduh PDF untuk salinannya. Rekap keseluruhan menampilkan ringkasan pengurangan per orang.

Pada tabel **Ringkasan Absensi dan Pengurangan Seluruh PJLP** serta PDF, **Total terlambat** menunjukkan durasi keterlambatan sebelum saldo lembur dipakai, **Total alpa** menunjukkan jumlah hari kerja tanpa presensi atau status resmi, dan **Sisa saldo lembur** menunjukkan saldo kompensasi pada akhir bulan. **Total pengurangan** adalah durasi keterlambatan yang tidak tertutup saldo ditambah pulang cepat dan jam kerja terjadwal pada hari alpa. Karena saldo dapat menutup sebagian keterlambatan, total pengurangan tidak selalu sama dengan total terlambat ditambah jumlah hari alpa. Durasi memakai format jam:menit:detik; alpa memakai satuan hari. Contoh: terlambat 30 menit dengan saldo tersedia 20 menit dan satu hari alpa terjadwal 8 jam 30 menit menghasilkan total pengurangan 8 jam 40 menit, jika tidak ada pulang cepat.

Saat satu PJLP dipilih, halaman Rekap menampilkan panel **Kompensasi Lembur vs Keterlambatan** di atas rincian. Panel membandingkan akumulasi lembur dan keterlambatan, menampilkan saldo yang benar-benar dipakai, persentase keterlambatan yang tertutup, dan sisa saldo akhir bulan. Selisih kedua akumulasi menunjukkan hasil neto lembur dan keterlambatan pada periode terpilih; pulang cepat dan alpa tetap menambah total pengurangan. Rincian komponen, ekuivalen hari, dan tabel harian tetap memakai hasil perhitungan yang sama. Panel visual tidak dicetak pada naskah dinas; ekspor PDF tetap memakai format rekapnya. Contoh: lembur yang terjadi setelah hari terlambat tetap dapat menutup keterlambatan sebelumnya selama berada dalam bulan yang sama. Alokasi bulanan ini mengubah hasil perhitungan rekap tanpa memperbarui baris absensi tersimpan.

Perhitungan hanya mencakup tanggal sampai hari ini. Sabtu, Minggu, libur nasional, dan cuti bersama yang sudah ditarik dianggap libur. Hari kerja tanpa scan dan tanpa status resmi dihitung tanpa data/alpa dengan potongan sebesar selisih jam masuk dan pulang terjadwal. Status resmi seperti izin, sakit, cuti, DL, dan WFH tidak dikenakan potongan absen. Hari dengan satu scan ditandai hadir tidak lengkap, namun belum otomatis dikenakan potongan penuh. Saldo kompensasi dimulai dari nol pada tanggal 1 setiap bulan dan tidak dibawa ke bulan berikutnya. Lembur pada hari kerja dengan scan masuk dan pulang masuk ke saldo bulan tersebut, maksimal 90 menit per hari. Pada **libur SKB yang tersedia di kalender API tersimpan**, scan masuk dan pulang menambah saldo sebesar durasi di antaranya, maksimal 8 jam per tanggal. DL AWAL/AKHIR/PENUH yang disetujui untuk tanggal libur SKB tanpa pasangan scan mendapat kredit 8 jam karena modul DL belum menyimpan durasi tugas; bila ada pasangan scan, durasi scan dipakai dan kredit tidak digandakan. Pengajuan DL menunggu atau ditolak, izin, sakit, dan cuti tidak menghasilkan kredit tanpa pasangan scan. Satu scan saja tidak menghasilkan kredit. Hari libur SKB tidak memakai saldo untuk keterlambatan atau pulang cepat dan tidak dikenai potongan; akhir pekan tanpa libur SKB tetap tidak menghasilkan kredit lembur. Contoh: scan 08:00â€“13:00 pada libur SKB memberi 5 jam, scan 08:00â€“18:00 memberi 8 jam, DL disetujui tanpa scan memberi 8 jam, dan hari libur tanpa scan, DL kerja disetujui, atau aktivitas kerja disetujui memberi 0 jam. Seluruh lembur bulan terpilih dialokasikan untuk menutup keterlambatan bulan yang sama, termasuk keterlambatan sebelum tanggal lembur. Sisa keterlambatan yang tidak tertutup menjadi pengurangan waktu. Kolom sisa alokasi harian menunjukkan sisa dari total lembur bulan setelah alokasi keterlambatan sampai baris itu, bukan saldo yang tersedia pada tanggal tersebut. Pulang cepat hari kerja tetap menjadi pengurangan waktu dan tidak memakai saldo. Dengan demikian pengurangan waktu = keterlambatan yang tidak tertutup saldo + pulang cepat. Durasi lembur lama yang tersimpan lebih dari 90 menit juga dibatasi saat rekap dihitung. Ekuivalen hari = total pengurangan dibagi total jam terjadwal pada hari kerja dalam periode. Perhitungan dan aturan hari libur resmi perlu diverifikasi dengan ketentuan kepegawaian sebelum digunakan untuk keputusan pembayaran. Tidak ada migrasi atau perubahan data yang diperlukan.

Catatan koreksi rekap: terlambat, pulang cepat, dan lembur pada rincian perhitungan dihitung ulang dari jam scan masuk/pulang dan jadwal pengguna. Nilai durasi lama yang tersimpan pada absensi tidak dipakai untuk rekap, sehingga hasil lama yang keliru akibat selisih waktu bertanda negatif tidak lagi memengaruhi saldo dan pengurangan. Presensi baru menyimpan selisih waktu positif. Data lama tidak diubah otomatis; tampilan presensi harian atau ekspor harian yang membaca kolom durasi tersimpan dapat tetap menunjukkan nilai lama sampai diperbaiki lewat proses data yang disetujui.

Status `CUTI` pada tabel absensi membebaskan hari tersebut dari potongan absen. Pengajuan Cuti menggunakan modul Dinas Luar; kategori `Cuti` pada aktivitas harian bukan penetapan status absensi. Rekap ringkas dan rincian harian memakai status tanggal yang sama: pengajuan DL, Sakit, Izin, atau Cuti berstatus `Disetujui` menjadi status resmi walaupun baris absensi belum ada atau masih berstatus WFO/ALPA; `Menunggu` menahan potongan pada hari tanpa scan dan menampilkan status menunggu; `Ditolak` tidak membebaskan potongan. Hari dengan scan masuk atau pulang tidak dipotong penuh walaupun status absensi lama masih `ALPA`; satu scan dihitung hadir tidak lengkap. Contoh: cuti disetujui pada tanggal 2 tanpa scan dihitung Cuti tanpa potongan, sedangkan tanggal 10 dengan scan dan status ALPA lama dihitung WFO tanpa potongan absen penuh. Ringkasan menghitung hari hanya sampai tanggal hari ini dan mengabaikan akhir pekan serta libur SKB. Tipe `DL AWAL` dan `DL AKHIR` saat ini diperlakukan sebagai status resmi untuk seluruh hari dalam perhitungan potongan; aturan potongan parsial belum ditetapkan. Data absensi lama tidak diubah otomatis oleh rekap.

### Pembaruan Data Absensi

### Tombol pembaruan bersama

Pada Dashboard Kinerja untuk Kasi/Kasudin/Admin, filter **Bulan** dan **Tahun** ditampilkan terpisah. Pilih satu bulan untuk melihat periode bulan tersebut, atau pilih **Semua Bulan** untuk Januari–Desember pada tahun terpilih. Filter seksi dan PJLP tetap dapat digabungkan. Contoh: Bulan **Maret**, Tahun **2026** memuat Maret 2026; **Semua Bulan**, Tahun **2026** memuat satu tahun. Label periode mengikuti pilihan tersebut. Tombol refresh di dalam kartu header dashboard dan badge di samping judul dihapus; pembaruan manual tetap lewat tombol **Perbarui Data** pada header aplikasi. Tidak ada perubahan skema atau data.

Header halaman yang memakai layout autentikasi menyediakan tombol **Perbarui Data**. Satu klik memperbarui data halaman aktif dan ringkasan notifikasi; tombol dinonaktifkan selama permintaan berlangsung. Dashboard, Rekap Absensi, Laporan Kendala, Aktivitas, Dinas Luar, Reminder, dan Manajemen User meminta props halaman yang relevan melalui refresh parsial Inertia. Absensi Pegawai tetap memakai endpoint presensi khusus agar filter tanggal, seksi, pencarian, dan halaman daftar dipertahankan; PJLP memuat ulang presensi pribadinya. Filter dan posisi gulir halaman dipertahankan. Aksi **Tarik Mesin**, tarik libur dari API, penyimpanan form, dan ekspor tetap terpisah karena memiliki efek atau tujuan berbeda.

Pada halaman **Aktivitas Harian Saya**, label `Data Realtime` serta tombol lokal `Segarkan` dan `Sinkronkan` pada log dihapus. Pembaruan manual daftar aktivitas dan statistik dilakukan lewat **Perbarui Data** di header; halaman tidak melakukan permintaan berkala, saat fokus tab kembali, atau saat menerima notifikasi. Respons setelah simpan, hapus, atau impor tetap memperbarui halaman melalui alur Inertia tanpa permintaan refresh tambahan.

Di samping tombol header, label **Data diperbarui** menunjukkan tanggal dan jam WIB saat halaman dimuat atau saat pembaruan halaman berhasil. Label tidak maju bila request pembaruan gagal. Saat navigasi ke URL halaman lain atau mengubah filter yang mengubah URL, label mengikuti data halaman yang baru dimuat. Pada layar kecil label disembunyikan agar tombol tetap mudah ditekan; waktu tetap dicatat oleh layout.

Polling jaringan serta refresh otomatis saat tab kembali aktif telah dihentikan pada Reminder, Aktivitas, Dinas Luar, dan Manajemen User. Perubahan dari pengguna lain terlihat setelah tombol header ditekan atau halaman dibuka kembali. Timer jam lokal tetap berjalan tanpa request. Rekap Absensi dan Laporan Kendala menunda query props yang tidak diminta pada refresh parsial; saat halaman dibuka penuh, semua data yang dibutuhkan tetap dimuat. Pengukuran beban dan verifikasi tampilan dengan data nyata belum dilakukan. Tidak ada migrasi atau perubahan data dari pembaruan ini.

Dashboard semua role memuat data saat halaman dibuka atau saat tombol **Perbarui Data** di header ditekan. Untuk PJLP, ringkasan aktivitas tahunan dikelompokkan satu kali per bulan dan daftar tahun tersedia diambil sebagai tahun unik dari database. Untuk Admin, Kasi, dan Kasudin, ringkasan bulanan memakai pengelompokan yang sama; daftar PJLP hari ini dipakai ulang bila cakupan filternya sama, dan jumlah PJLP per seksi dihitung dari daftar yang sudah dimuat. Untuk Superadmin, query pengguna dan absensi mengambil kolom yang diperlukan ringkasan saja. Filter tanggal utama memakai rentang tanggal agar indeks tanggal dapat dipakai oleh database. Cakupan seksi Kasi dan filter dashboard tetap berlaku. Contoh: memilih Desember tetap menampilkan statistik bulanan satu tahun dan tabel aktivitas Desember. Perubahan ini tidak memerlukan migrasi; kinerja pada data produksi belum diukur.

Pada Dashboard Kasi/Admin/Kasudin, kartu **Presensi Hari Ini** menghitung Sakit, Izin, dan Cuti hanya dari daftar presensi tanggal hari ini yang sudah dimuat. Dashboard tidak lagi memanggil statistik presensi kedua yang membaca ulang absensi dan DL serta menghitung akumulasi bulan. Angka kartu dengan demikian konsisten dengan daftar harian. Badge “Live” dan penghitung waktu lokal di kartu dihapus karena data tidak dimuat secara otomatis; gunakan **Perbarui Data** di header untuk mengambil pembaruan. Perubahan ini tidak menjalankan sinkronisasi mesin dan tidak mengubah record absensi.

Evaluasi ALPA setelah pukul 17.00 yang dipanggil saat dashboard dibuka kini membaca absensi dan pengajuan DL seluruh PJLP untuk tanggal tersebut dalam query kelompok, lalu tetap memutuskan status per orang. Pengajuan `Menunggu` atau `Disetujui`, scan masuk, dan status resmi tetap mencegah penandaan ALPA. Hari akhir pekan dan libur SKB tetap dilewati. Penyimpanan ALPA tetap terjadi hanya untuk pegawai yang memenuhi aturan; tidak ada migrasi atau perubahan data massal dari pembaruan kode ini.

Halaman Absensi, Dashboard, dan Rekap Absensi tidak meminta data secara berkala atau saat tab mendapat fokus/notifikasi. Data awal dimuat saat halaman dibuka. Gunakan tombol **Perbarui Data** di header untuk meminta data terbaru. Pada Absensi, tombol ini memperbarui daftar dan statistik pegawai; bagi PJLP, tombol memuat ulang daftar pribadi dan presensi hari ini. Pada Rekap, tombol memuat ulang ringkasan beserta rincian perhitungan. Request header yang masih berlangsung tidak ditumpuk. Jam pada layar tetap bergerak setiap detik tanpa request jaringan.

Tombol **Perbarui Data** membaca `GET /absensi/realtime-feed` untuk admin; PJLP memuat ulang data halaman. Tombol tersebut tidak memanggil mesin fingerprint. Tarik log mesin hanya berjalan ketika tombol **Tarik Mesin** mengirim `POST /absensi/sync`. Endpoint pembaruan Absensi masih dapat mengevaluasi status ALPA setelah batas waktu pukul 17.00; aturan cutoff tidak berubah. Tidak ada migrasi atau perubahan data yang dijalankan.

### Pembaruan Notifikasi

Layout memuat ringkasan notifikasi sekali saat halaman dibuka. Tidak ada lagi polling setiap 4 detik atau request saat tab kembali aktif. Panel lonceng meminta data terbaru saat dibuka atau tombol **Perbarui** ditekan; status dibaca dan jumlah yang belum dibaca diperbarui secara lokal setelah aksi pengguna. Jika request panel menemukan notifikasi baru, aplikasi tetap menampilkan pemberitahuan dan mengirim event untuk halaman yang sedang terbuka. Notifikasi yang dibuat pengguna lain saat halaman dibiarkan terbuka baru terlihat ketika lonceng dibuka atau halaman dimuat ulang. Pembaruan otomatis tepat pada saat perubahan di server memerlukan layanan push/WebSocket atau SSE yang belum digunakan oleh aplikasi ini. Endpoint ringkasan masih menghitung antrean aktivitas, DL, dan kendala, tetapi hanya pada request yang dipicu di atas. Tidak ada migrasi atau perubahan data yang dijalankan.

Halaman **Laporan Kendala** mengikuti pola yang sama: daftar dan statistik dimuat saat halaman dibuka atau setelah pembuatan/pembaruan tiket, sedangkan status tiket dari pengguna lain diambil ketika tombol **Perbarui Data** di header ditekan. Timer 4 detik dan pemuatan ulang akibat event notifikasi telah dihapus. Jika pembaruan gagal, header menampilkan pesan dan data yang sudah tampil tetap tersedia. Tidak ada migrasi atau perubahan data yang dijalankan.

### Status Aktivitas

Badge status per aktivitas di Dashboard, daftar Aktivitas, daftar PJLP, Rekap Aktivitas, serta PDF rekap menampilkan nilai `status_validasi` sesuai database: `Diterima`, `Disetujui`, `Menunggu`, atau `Ditolak`. Nilai yang tidak dikenali tidak diberi badge **Ditolak** maupun **Menunggu**. Filter dan angka ringkasan status diterima mencakup `Disetujui` dan `Diterima`; kedua nilai juga dianggap final saat pembatasan edit/hapus aktivitas diterapkan. Badge ringkasan per PJLP menampilkan status asli bila seluruh aktivitasnya sama, atau **Tervalidasi** bila status diterimanya campuran. Data database tidak diubah.

Validasi aktivitas tunggal dan massal sekarang menyimpan status **`Diterima`** atau **`Ditolak`**. Permintaan lama yang mengirim `Disetujui` tetap diterima dan dinormalisasi ke `Diterima` sebelum disimpan. Filter **Diterima**, statistik, pengingat, dan ekspor tetap menyertakan record lama `Disetujui`, sedangkan badge setiap record tetap menampilkan nilai aslinya. Contoh: aktivitas `Menunggu` yang diterima lewat halaman Validasi Aktivitas menjadi `Diterima`; aktivitas lama `Disetujui` tetap terlihat dalam filter Diterima. Validasi massal hanya memperbarui record `Menunggu` dan melaporkan jumlah yang benar-benar berubah. Perintah impor lama kini juga memetakan status diterima ke `Diterima`; perintah itu tidak dijalankan oleh perubahan ini. Skema PostgreSQL lokal yang diperiksa tidak memiliki check constraint pada kolom status aktivitas, sehingga perubahan kode ini tidak memerlukan migrasi di lingkungan tersebut. Migrasi pembuatan tabel diperbarui untuk instalasi baru. Instalasi MySQL dengan enum lama perlu menambahkan nilai `Diterima` secara manual sebelum kode validasi ini dipakai; perubahan skema itu tidak dijalankan otomatis.

### Pengajuan CUTI dan Reminder

Pada **Absensi Pegawai**, tanggal log PJLP dikirim sebagai `YYYY-MM-DD` agar tidak menampilkan timestamp ISO mentah. Jumlah di atas tabel menunjukkan total catatan bulan terpilih, termasuk halaman lain dalam paginasi; angka ini bukan jumlah hari kerja kalender. Jika baris lama berstatus `ALPA` tetapi memiliki scan masuk atau keluar, tampilan riwayat, daftar harian, dan ekspor harian menampilkan `WFO`, selaras dengan perhitungan rekap. Permohonan DL/Cuti yang disetujui tetap mendapat status resmi; permohonan menunggu tanpa scan ditampilkan sebagai menunggu. Sinkronisasi mesin atau presensi mandiri berikutnya memperbaiki status `ALPA` lama menjadi `WFO` saat scan tercatat. Perbaikan ini tidak melakukan pembaruan massal atas catatan lama. Evaluasi ALPA tidak lagi mengosongkan scan keluar tunggal; baris tersebut tetap perlu ditinjau sebagai presensi tidak lengkap.

Pengajuan `CUTI` pada form Dinas Luar memakai tanggal mulai dan tanggal selesai, inklusif. Pilih tanggal yang sama untuk satu hari; contoh mulai **1 Desember 2026** dan selesai **3 Desember 2026** menghasilkan satu permohonan yang mencakup tiga tanggal dan diverifikasi sekali. Rentang maksimal 366 hari kalender. Pengajuan ditolak bila bertabrakan dengan permohonan lain milik pegawai yang masih menunggu atau sudah disetujui. Cuti tidak memerlukan GPS atau swafoto, tetapi memerlukan alasan; dokumen PDF tetap opsional. Setelah disetujui, setiap tanggal dalam rentang mendapat status absensi `CUTI`. Akhir pekan dan libur SKB dalam rentang tetap ditampilkan di kalender tetapi tidak dihitung sebagai hari kerja atau potongan dalam rekap. Pengajuan menunggu dan disetujui muncul pada tiap tanggal yang dicakup di Reminder, termasuk saat rentang melintasi bulan. Riwayat DL, dashboard, ekspor DL, presensi harian, dan rekap membaca rentang yang sama. Pengajuan lama tanpa tanggal selesai tetap berlaku satu hari.

Filter kalender Reminder sekarang menerapkan status yang sama pada kartu tanggal, daftar DL/CUTI, dan detail tanggal: **Semua** menampilkan pengajuan Menunggu dan Disetujui; **Menunggu** hanya pengajuan Menunggu; **Tervalidasi** hanya pengajuan Disetujui; **Ulang Tahun** tidak menampilkan DL/CUTI. Isi kartu tanggal dapat digulir ketika ada banyak event, sehingga item CUTI tidak terpotong oleh daftar aktivitas. Audit baca saja pada `ekinerja` menemukan tujuh pengajuan CUTI berstatus Menunggu pada 1–4 dan 7 Desember 2026; data tersebut sebelumnya tidak tampil di kartu kalender saat filter Menunggu dipilih walaupun ada di daftar. Perubahan ini hanya pada tampilan dan tidak mengubah catatan DL. Build frontend dan pemeriksaan statis dilakukan; tes otomatis dan verifikasi browser belum dijalankan.

Notifikasi pengajuan Cuti dan DL baru ditujukan ke akun Kasi aktif pada seksi pengaju, satu notifikasi per akun. Nama seksi dicocokkan secara normal (misalnya `ASTIK` dan `Seksi ASTIK`); Kasi seksi lain tidak menerima notifikasi baru tersebut. Jika tidak ada Kasi aktif yang cocok, pengajuan tetap tersimpan dan server mencatat peringatan agar penempatan Kasi dapat diperbaiki. Daftar, ekspor, serta verifikasi DL untuk Kasi memakai batas seksi yang sama. Notifikasi broadcast lama yang sudah tersimpan tidak diubah atau dihapus otomatis.

Kolom nullable `dinas_luar.tanggal_selesai` disiapkan oleh migrasi `2026_12_14_000001_add_tanggal_selesai_to_dinas_luar_table.php`. Pada 15 Desember 2026, koneksi lokal mengarah ke PostgreSQL `ekinerja_dev` dan kedua migrasi tanggal 14 Desember tercatat sudah dijalankan; kolom `tanggal_selesai` terlihat pada skema tabel. Log error lama berasal dari koneksi `ekinerja`, sehingga tidak membuktikan kondisi skema `ekinerja_dev` saat ini. Kedua migrasi penambah kolom dibuat aman bila kolom sudah ada, dan rollback-nya tidak menghapus kolom, data tanggal selesai, atau tipe CUTI. Lingkungan lain tetap perlu menerapkannya sebelum memakai kode pembaca rentang. Status cuti menunggu tetap menahan potongan pada rekap tanpa mengubah baris absensi; penolakan pada hari kerja yang telah lewat mengikuti aturan ALPA, sedangkan hari libur dan tanggal mendatang tidak ditandai ALPA.

Perintah manual untuk lingkungan lain setelah memastikan koneksi database: `php artisan migrate --path=database/migrations/2026_12_14_000001_add_tanggal_selesai_to_dinas_luar_table.php`. Migrasi penambahan tipe `CUTI` sebelumnya juga harus sudah diterapkan. Migrasi gabungan pada tanggal yang sama menangani kedua perubahan bagi lingkungan yang belum menerapkannya. Belum ada pengujian otomatis pada database berisi data dalam perubahan ini.

Jika kolom opsional `dinas_luar.berkas_pdf` belum ada, pengajuan tanpa PDF tetap disimpan tanpa menyertakan kolom tersebut dalam INSERT. Pengajuan dengan PDF diberi pesan validasi sebelum file disimpan. Untuk mengaktifkan lampiran PDF, terapkan migrasi `2026_11_16_062056_add_berkas_pdf_to_dinas_luar_table.php` secara manual setelah memastikan database target dan cadangannya. Perubahan kode ini tidak menjalankan migrasi atau mengubah data lama.

Filter bulan pada riwayat dan ekspor Dinas Luar memakai rentang tanggal awalâ€“akhir bulan sehingga kompatibel dengan kolom `waktu` bertipe datetime di PostgreSQL. Pengajuan CUTI yang masih menunggu belum mengubah baris absensi; rekap menahan potongan sampai status verifikasi diputuskan.

Query ulang tahun di Reminder hanya memeriksa tanggal lahir yang tidak null dan tetap mengecualikan tanggal placeholder valid `2024-01-01`. Literal `0000-00-00` tidak digunakan dalam perbandingan karena PostgreSQL menolaknya sebagai tanggal tidak valid.

Sebelum fitur CUTI digunakan, jalankan migrasi `2026_12_11_000001_add_cuti_to_dinas_luar_type.php` secara manual pada lingkungan yang sudah diverifikasi dan dicadangkan. Migrasi menambah nilai `CUTI` pada kolom `dinas_luar.tipe` untuk PostgreSQL dan MySQL/MariaDB; SQLite belum didukung. Migrasi tidak dijalankan oleh perubahan kode ini. Rollback otomatis sengaja tidak menghapus nilai `CUTI` agar pengajuan yang sudah tersimpan tidak rusak.

## Database PostgreSQL (pengembangan lokal)

### Kesesuaian query aplikasi

Dashboard, Aktivitas, Absensi, rekap, dan statistik bulanan memakai `whereYear`/`whereMonth` pada kolom `date`/`datetime`, bukan `LIKE 'YYYY-MM%'` yang bergantung pada konversi implisit MySQL dan dapat gagal di PostgreSQL. Pencarian `LIKE` tetap dipakai pada kolom teks. Filter riwayat Dinas Luar memakai rentang datetime. Query tanggal di Reminder memakai `DATE(...)`, yang didukung PostgreSQL. Dua perintah impor lama (`legacy:import` dan `epjlp:migrate-old-data`) khusus target MySQL; keduanya sekarang berhenti sebelum operasi penghapusan jika koneksi utama bukan MySQL. Perintah impor tersebut tidak dijalankan saat audit ini.

Audit ini berbasis pembacaan kode dan pemeriksaan sintaks. Perilaku halaman dan ekspor pada database berisi data belum diverifikasi lewat tes atau eksekusi modul; tinjau tiap alur secara manual sebelum penggunaan produksi.

Konfigurasi `.env` menggunakan koneksi `pgsql` di `config/database.php`, host
`127.0.0.1`, port `5432`, database `ekinerja`, dan pengguna `postgres`.
Isi `DB_PASSWORD` di `.env` sesuai kredensial lokal; template `.env.example`
sengaja tidak menyimpan kata sandi. PHP CLI dan server web harus mengaktifkan
ekstensi `pdo_pgsql`.

Gunakan migrasi yang sudah tersedia di `database/migrations` untuk membentuk
skema PostgreSQL baru. Migrasi tersebut mencakup pengguna, sesi, cache, antrean,
absensi, aktivitas, dinas luar, laporan, seksi, notifikasi, log, laporan masalah,
dan pengajuan registrasi. Foreign key, indeks unik, serta kolom nullable tetap
mengikuti skema yang ada. Nilai enum `Temporary`, `SAKIT`, dan `IZIN` sudah ada
pada migrasi pembuatan tabel; perubahan enum khusus MySQL pada migrasi lanjutan
dilewati saat koneksi PostgreSQL digunakan.

Langkah manual setelah memastikan target adalah database lokal yang benar:

1. Siapkan database PostgreSQL `ekinerja` dan akses pengguna `postgres`.
2. Isi konfigurasi koneksi di `.env`. Jika menggunakan `DB_URL` atau variabel
   lingkungan sistem, pastikan nilainya tidak menimpa konfigurasi lokal ini.
3. Jika konfigurasi Laravel pernah di-cache, jalankan `php artisan config:clear`.
4. Jalankan `php artisan migrate --database=pgsql` untuk menerapkan migrasi.

Migrasi hanya membentuk/memperbarui skema; data MySQL tidak dipindahkan otomatis.
Database yang sudah berisi tabel perlu ditinjau bersama riwayat migrasinya sebelum
langkah 4. Jangan mengimpor `database/epjlp_clean.sql` langsung ke PostgreSQL;
perintah `ImportLegacyData` dan `MigrateOldSystemDataCommand` masih memakai SQL
khusus MySQL dan membutuhkan penyesuaian terpisah untuk pemindahan data.
`composer setup` menjalankan migrasi secara otomatis, sehingga bukan perintah
pemeriksaan konfigurasi. Seeder tidak diperlukan untuk menerapkan skema.

Status verifikasi: migrasi dan konfigurasi ditinjau secara statis; koneksi,
eksekusi migrasi PostgreSQL, dan perilaku aplikasi belum diverifikasi melalui
eksekusi. Tidak ada migrasi, impor, seeder, atau pengujian otomatis yang dijalankan
sebagai bagian dari penyesuaian ini.

## Menjalankan proyek dengan database yang sudah ada

Instal dependensi tanpa hook instalasi otomatis, lalu siapkan manifest paket
dan aset frontend (perintah berikut tidak menjalankan migrasi atau seeder):

```bash
composer install --no-interaction --prefer-dist --no-scripts --no-plugins
npm install --ignore-scripts --no-audit --no-fund
php artisan package:discover --ansi
npm run build
```

Pastikan `APP_URL=http://localhost:8000` dan kredensial database di `.env`
sesuai database yang sudah ada. Pertahankan `APP_KEY` yang sudah digunakan.
Jalankan backend dan frontend di terminal terpisah:

```bash
php artisan serve --host=127.0.0.1 --port=8000
```

```bash
npm run dev
```

Buka `http://localhost:8000`. Jika Vite proyek ini sudah berjalan, gunakan proses
tersebut tanpa memulai duplikat. Untuk penggunaan aset hasil build tanpa Vite,
pastikan tidak ada penanda dev server `public/hot` yang tertinggal.
Startup ini tidak menjalankan queue worker atau scheduler. Session, cache, dan
antrean memakai database sesuai `.env`, sehingga skema yang sesuai harus sudah
tersedia. Jika ada tabel yang belum tersedia, tinjau kebutuhan migrasinya secara
terpisah; jangan reset atau mengimpor ulang database yang berisi data.

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

## Menu aktivitas

**PJLP** mengisi aktivitas lewat **Aktivitas Harian**. **Kasi** meninjau aktivitas PJLP lewat **Validasi Aktivitas**; menu Aktivitas Harian tidak ditampilkan untuk Kasi. Perubahan ini hanya pada menu, tanpa mengubah akses atau data. Belum diuji otomatis.
