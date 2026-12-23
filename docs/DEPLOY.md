# Persiapan deployment e-Kinerja PJLP

## Status optimasi 23 Desember 2026

Daftar validasi aktivitas untuk admin/Kasudin/Kasi kini membaca aktivitas bulan terpilih sekali untuk seluruh pegawai yang lolos filter role, seksi, dan pencarian. Setiap baris pegawai masih memuat rincian aktivitas serta hitungan Menunggu, Disetujui/Diterima, dan Ditolak seperti sebelumnya. Parameter `bulan` pada daftar ini harus berformat `YYYY-MM`; input yang tidak valid ditolak. Pilihan kategori Dashboard Kinerja menggabungkan kategori master dengan kategori aktivitas pada periode yang sedang dipilih; kategori historis di luar periode tidak lagi ditawarkan sebagai filter periode tersebut. Contoh: ketika memilih Maret 2026, kategori yang hanya pernah dipakai pada Februari tidak muncul kecuali masih ada di master.

Pemeriksaan lokal setelah perubahan: sintaks PHP dan build Vite berhasil. Test otomatis dan verifikasi browser belum dijalankan sesuai kebijakan proyek. Database lokal `ekinerja` mencatat semua 29 berkas migrasi saat ini sebagai sudah diterapkan, tetapi juga mencatat satu migrasi historis `2026_12_15_000001_create_hari_libur_table` yang berkasnya tidak ada di checkout ini. Status migrasi **target production** belum diperiksa. `.env` lokal berisi `APP_ENV=loclal`; siapkan `APP_ENV=production` secara manual pada target, jangan menyalin `.env` lokal. Sequence `absensi.id` telah diperbaiki hanya pada database lokal; lakukan audit sequence terikat pada target sebelum memakai Tarik Mesin.

**Belum dapat dinyatakan siap deploy production** sampai target, migrasi, data, integrasi mesin, dan alur role diverifikasi sesuai bagian pemeriksaan di bawah. Build lokal bukan bukti perilaku runtime atau kesiapan server.

Dokumen ini adalah daftar pekerjaan deployment, bukan catatan bahwa server production telah diverifikasi. Kode berjalan dengan PHP 8.2+, PostgreSQL, Composer, Node.js, Laravel 12, Inertia, dan Vue. Riwayat normalisasi dan keputusan data ada di `README.md` serta `rencana-migrasi-aktivitas-legacy.md`.

## Kondisi yang sudah diperiksa pada salinan `ekinerja`

- Relasi seksi memakai `seksi_id`; kolom nama duplikat pada `users` dan `kategori_aktivitas` sudah dihapus.
- Aktivitas lama berkategori cuti, izin, sakit, dan penanda hari libur telah dibersihkan sesuai riwayat migrasi. Tabel arsip transisi hari libur sudah dihapus; salinannya tersimpan secara privat di `database/backups/`.
- `php artisan migrate:status` pada 16 Desember 2026 masih menunjukkan dua migrasi pending: `2026_11_27_000001_add_performance_indexes` dan `2026_12_14_000001_add_cuti_and_tanggal_selesai_to_dinas_luar_table`. Migrasi gabungan kedua mengulang perubahan yang sudah tercatat oleh migrasi terpisah; tinjau skema target dan backup sebelum menjalankannya.
- Suite otomatis pernah lulus pada database tes terisolasi sebelum perubahan ekspor dan tanda tangan terakhir. Perubahan terakhir hanya diperiksa statis; belum ada run ulang atau verifikasi browser production.

## Sebelum deploy

1. Pastikan commit rilis hanya berisi source, migrasi, dan dokumentasi yang dimaksud. `.env` serta unggahan pengguna telah dikeluarkan dari indeks Git tanpa menghapus berkas lokal; gambar avatar bawaan tetap dilacak. Saat perubahan ini diterapkan lewat Git, unggahan yang dulu dilacak bisa dihapus dari checkout target. Salin unggahan ke lokasi persisten terlebih dahulu, lalu pulihkan ke `public/upload` atau pasang tautan ke lokasi persisten setelah checkout. Simpan `.env` target di luar alur checkout dan rotasi kredensial jika pernah terpublikasi dalam riwayat Git.
2. Simpan backup database target dan seluruh direktori unggahan di lokasi privat di luar paket aplikasi. Pastikan backup dapat dibaca dan rencana pemulihannya jelas. Dump dan arsip JSON di `database/backups/` tidak boleh dipublikasikan melalui web.
3. Siapkan `.env` production secara manual: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` sesuai domain, `APP_KEY` yang persisten, koneksi PostgreSQL target, serta driver session, cache, queue, filesystem, dan konfigurasi mesin fingerprint sesuai server. Jangan menyalin `.env` pengembangan ke production.
4. Periksa data akun pejabat aktif. PDF presensi memilih Kasudin menurut role/jabatan dan Kasi menurut `seksi_id`; nama yang tidak dapat dipilih secara tunggal akan tampil `Belum ditetapkan`. Tabel `users` belum memiliki kolom NIP; nilai `nrk` hanya dicetak sebagai NIP bila berformat 18 digit.
5. Tinjau migrasi pending terhadap skema production. Jalankan migrasi hanya pada target yang sudah diotorisasi dan setelah backup. Jangan menjalankan seeder atau perintah impor legacy sebagai bagian dari deploy biasa.

## Langkah pada server yang telah disetujui

Install dependensi dari lockfile, build aset dengan `npm run build`, arahkan document root ke `public`, sediakan direktori `storage` dan `bootstrap/cache` yang dapat ditulis aplikasi, lalu konfigurasi proses queue dan scheduler jika dipakai. Perintah `composer setup` tidak cocok untuk deploy karena membuat `.env`, menghasilkan key, dan menjalankan migrasi secara otomatis. Setelah konfigurasi target diperiksa, jalankan `php artisan migrate --force` hanya dengan otorisasi perubahan database; lalu gunakan cache konfigurasi/rute/view sesuai prosedur server. Pastikan unggahan lama tersedia pada lokasi yang dibaca aplikasi.

## Pemeriksaan setelah deploy

Periksa login tiap role, filter seksi, input dan validasi aktivitas, DL/cuti, presensi, kalender libur, notifikasi, reminder, unduhan Excel/PDF rekap per PJLP, serta tanda tangan PDF. Cocokkan jumlah baris penting sebelum dan sesudah migrasi. Uji otomatis hanya dijalankan dengan izin eksplisit pada database dan unggahan khusus tes; jangan arahkan suite ke data production.

Pada finalisasi source 16 Desember 2026, 109 berkas PHP lolos pemeriksaan sintaks, `composer validate` berhasil, `npm run build` berhasil, dan `git diff --check` tidak menemukan kesalahan whitespace. Tidak ada suite tes, migrasi, atau perubahan data yang dijalankan pada tahap finalisasi ini. Pemeriksaan tersebut belum menggantikan verifikasi browser dan server production.
