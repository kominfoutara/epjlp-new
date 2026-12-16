# Rencana penataan aktivitas lama

## Penghapusan arsip transisi Hari Libur (16 Desember 2026)

Atas instruksi pengguna, tabel `arsip_aktivitas_hari_libur` di database duplikat `ekinerja` dihapus setelah audit memastikan aplikasi tidak membacanya, tidak ada foreign key yang merujuknya, dan seluruh 461 aktivitas asal sudah tidak ada di tabel `aktivitas`. Sebelum penghapusan, seluruh 461 baris disalin ke `database/backups/arsip-aktivitas-hari-libur-before-drop-20261216.json`; jumlah baris dan 461 ID aktivitas unik dibandingkan dengan tabel sumber dan cocok. Backup penuh `database/backups/ekinerja-before-drop-duplicate-seksi-20261216-130224.dump` juga memuat tabel beserta datanya. File backup mengandung data historis dan harus disimpan secara privat. Migrasi `2026_12_16_000003` kini tidak membuat tabel tersebut pada instalasi baru. Pemeriksaan setelah operasi menunjukkan tabel sudah tidak ada. Pengujian otomatis tidak dijalankan.

Status: riwayat rencana dan eksekusi migrasi aktivitas lama pada database duplikat `ekinerja`.

## Eksekusi konsolidasi kategori (16 Desember 2026)

## Eksekusi relasi ID dan migrasi Cuti/Sakit (16 Desember 2026)

## Audit dan migrasi Izin (16 Desember 2026)

## Keputusan Hari Libur dan input baru

## Penghapusan aktivitas Cuti/Izin yang sudah tersalin (16 Desember 2026)

## Penghapusan aktivitas Sakit yang sudah tersalin (16 Desember 2026)

## Penyelesaian dua Cuti terakhir (16 Desember 2026)

## Pembersihan Hari Libur tahap aman (16 Desember 2026)

## Penyelesaian kategori aktivitas lama (16 Desember 2026)

Backup: `database/backups/ekinerja-before-final-activity-cleanup-20261216-081931.dump`. Dua aktivitas `Penugasan Langsung dari Kasi ASTIK` (#4 dan #7) dipetakan ke kategori ASTIK `Tugas dan Arahan Pimpinan` (ID 14). Sisa 98 aktivitas `Hari Libur` telah diverifikasi memiliki salinan lengkap dalam `arsip_aktivitas_hari_libur`, lalu dihapus atas instruksi pengguna. Keputusan arsip diubah menjadi `dihapus_atas_instruksi`. Kini tidak ada aktivitas dengan dua kategori lama tersebut. Kalender API dan cuti bersama admin menjadi sumber status hari libur; pekerjaan PJLP pada tanggal tersebut dicatat memakai kategori kerja biasa.

Perhitungan rekap yang berlaku saat ini mengecualikan hari libur nasional/cuti bersama dari hari kerja dan potongan absensi. Kerja pada tanggal kalender tersebut memberi saldo lembur maksimal 8 jam bila ada pasangan scan masuk-pulang, atau DL kerja yang disetujui tanpa pasangan scan. Aktivitas kerja saja saat ini belum menghasilkan saldo lembur; aturan apakah aktivitas yang disetujui bisa menggantikan scan masih menunggu keputusan.

Backup: `database/backups/ekinerja-before-holiday-cleanup-20261216-074924.dump`. Tabel `arsip_aktivitas_hari_libur` dibuat untuk menyimpan JSON lengkap baris asal, ID aktivitas asal, dan keputusan. Seluruh 461 aktivitas `Hari Libur` diarsipkan dalam satu transaksi. Sebanyak 363 baris yang jelas merupakan penanda libur (uraian menyebut hari/tanggal libur, tanpa kata kerja/piket dan tanpa lampiran) dihapus dari `aktivitas`; 98 baris ditahan untuk review karena uraian ambigu, menyebut piket/kerja, atau memiliki lampiran. Arsip tidak menjadi sumber status hari libur aktif; kalender SKB tetap menjadi sumber tersebut. Aktivitas kerja PJLP pada hari libur tetap diperbolehkan. Pemeriksaan manual terhadap 98 baris diperlukan sebelum mengubah kategori atau menghapusnya.

Aktivitas #7536 (6 Juli 2026) dan #7693 (7 Juli 2026) milik pengguna #8 sudah tercakup oleh satu DL `CUTI` #4 yang disetujui untuk rentang 6–7 Juli 2026. Uraian aktivitas hanya `-` dan tidak ada lampiran. Backup dibuat di `database/backups/ekinerja-before-delete-last-cuti-20261216-074609.dump`. Sesudah memeriksa ulang kedua sumber dan DL dalam transaksi, dua aktivitas tersebut dihapus tanpa menambah DL duplikat. Kini tidak ada aktivitas berkategori Cuti, Sakit, atau Izin yang tersisa; riwayatnya diwakili oleh DL.

Backup sebelum penghapusan: `database/backups/ekinerja-before-delete-migrated-sakit-20261216-074215.dump`. Seluruh 16 aktivitas `Sakit` mempunyai pasangan DL hasil migrasi dengan pengguna, tipe, dan tanggal cocok; tidak ada lampiran. Keenam belas baris aktivitas dihapus dalam satu transaksi. Pemeriksaan sesudahnya menunjukkan 0 aktivitas `Sakit` tersisa. Dua Cuti yang belum punya pasangan DL dan 461 Hari Libur tetap dipertahankan.

Backup sebelum penghapusan: `database/backups/ekinerja-before-delete-migrated-cuti-izin-20261216-074053.dump`. Audit menemukan 75 aktivitas Cuti dan 9 Izin dengan pasangan DL bertanda `Migrasi aktivitas #ID`; pengguna, tipe, dan tanggal cocok, tanpa lampiran aktivitas. Sebanyak 84 baris tersebut dihapus dari `aktivitas` dalam satu transaksi. Dua aktivitas Cuti (ID 7536 dan 7693) tidak memiliki pasangan DL hasil migrasi dan tetap disimpan. Tidak ada aktivitas Izin tersisa. Baris Sakit dan Hari Libur tidak disentuh pada tahap ini.

Hari libur nasional/cuti bersama tetap berasal dari kalender SKB; 461 aktivitas lama berkategori `Hari Libur` tidak dipindahkan ke DL. Audit menemukan 197 uraian berbeda dan 3 baris dengan lampiran, sehingga baris lama belum dihapus. PJLP yang bekerja saat libur tetap dapat mengisi kategori pekerjaan biasa. Impor Excel baru hanya menerima kategori yang terdaftar pada master seksi; kategori khusus `Hari Libur`, `Cuti`, `Sakit`, dan `Izin` tidak lagi disisipkan otomatis ke daftar yang diizinkan. Cuti/Sakit/Izin diajukan melalui DL. Audit lanjutan diperlukan sebelum menghapus penanda libur lama karena uraian seperti `libur piket` dan lampiran tidak cukup untuk memastikan apakah ada pekerjaan yang dilakukan.

Backup tambahan dibuat di `database/backups/ekinerja-before-izin-holiday-20261216-073221.dump`. Sembilan aktivitas `Izin` tidak memiliki pengajuan DL pada tanggal yang sama; semuanya disalin ke DL bertipe `IZIN` dalam satu transaksi dengan penanda asal pada keterangan. Dua aktivitas `Cuti` masih bertabrakan dengan pengajuan DL yang sudah ada; 91 dari 93 aktivitas Cuti/Sakit telah disalin pada tahap sebelumnya. Baris sumber belum dihapus. Sebanyak 461 aktivitas `Hari Libur` belum dipindahkan karena tabel DL belum memiliki tipe tersebut dan alur absensi perlu membedakannya dari pengajuan pribadi. Sejumlah uraian adalah penanda Sabtu/Minggu atau cuti bersama, tetapi ada 3 baris dengan lampiran sehingga seluruh baris perlu dipertahankan sampai pemetaan disepakati.

Pada database duplikat `ekinerja`, migrasi `2026_12_16_000001` menambah foreign key nullable `users.seksi_id`, `kategori_aktivitas.seksi_id`, dan `aktivitas.kategori_aktivitas_id`, lalu mengisi pasangan yang jelas. Seluruh 25 pengguna dan 32 kategori mendapat `seksi_id`; 565 dari 13.753 aktivitas tetap tanpa ID kategori: 93 Cuti/Sakit, 461 Hari Libur, 9 Izin, dan 2 Penugasan Langsung dari Kasi ASTIK. Migrasi `2026_12_16_000002` menambah unique constraint pada `(seksi_id, nama)` agar duplikat baru tidak masuk. Model pengguna, kategori, dan aktivitas mengisi ID terkait saat penyimpanan baru sambil mempertahankan kolom nama untuk kompatibilitas.

Sebanyak 91 aktivitas Cuti/Sakit disalin ke `dinas_luar` dalam satu transaksi dengan penanda `Migrasi aktivitas #ID` pada keterangan. Status Diterima/Disetujui menjadi Disetujui; Menunggu tetap Menunggu. Dua aktivitas Cuti yang tanggalnya sudah dicakup pengajuan DL lain dilewati. Baris aktivitas sumber belum dihapus agar lampiran, status, dan riwayat tetap dapat diaudit. Baris Hari Libur juga belum dihapus: harus dipisahkan antara penanda libur dan pekerjaan nyata. Jangan menjalankan skrip sisip ad hoc ini lagi tanpa pemeriksaan; penanda sumber dipakai untuk menghindari duplikasi dalam proses lanjutan.

Pada database duplikat `ekinerja`, dibuat backup `database/backups/ekinerja-before-normalization-20261216-072216.dump` sebelum perubahan. Dalam satu transaksi, 113 aktivitas `Graphic Motion` milik seksi KIP diubah menjadi `Desain Grafis`, dan 4 aktivitas `Helpdesk Aplikasi` milik seksi Astik diubah menjadi `Dukungan Teknis Aplikasi`. Sebanyak 19 kelompok kategori master dengan nama dan seksi identik dikonsolidasikan: baris ID terkecil dipertahankan dan 19 baris duplikat dihapus. Tabel aktivitas saat eksekusi masih menyimpan nama kategori, bukan ID kategori, sehingga penghapusan duplikat master tidak memutus foreign key aktivitas. Perubahan Cuti, Sakit, dan Hari Libur serta normalisasi foreign key seksi/kategori belum dijalankan; audit pemetaan lanjutan masih diperlukan.

## Audit normalisasi seksi (16 Desember 2026)

Database aktif `ekinerja` (PostgreSQL) memiliki master `seksi`: ASTIK, KIP, ID, Tata Usaha, dan Pimpinan. Kolom `users.seksi` masih teks: Astik (3), ID (7), KIP (10), Pimpinan (2), Tata Usaha (3). Kolom `kategori_aktivitas.seksi` juga teks: ASTIK (30), ID (13), KIP (8). Tabel `aktivitas` mengacu ke `users.id` dan menyimpan nama kategori sebagai teks; belum ada relasi ke baris master kategori.

Target skema: `users.seksi_id` dan `kategori_aktivitas.seksi_id` menjadi foreign key ke `seksi.id`. Nama `ASTIK` dan `Astik` dipetakan ke ID master yang sama. Untuk aktivitas, pertimbangkan `aktivitas.kategori_aktivitas_id` yang nullable selama masa transisi karena kategori lama mungkin tidak punya padanan unik dan sebagian kategori akan dipensiunkan. Kolom teks lama dipertahankan sampai seluruh query, ekspor, impor, dan histori terbukti memakai ID secara benar. Jangan memasang constraint `NOT NULL` sebelum semua nilai terpetakan dan kasus tanpa seksi ditangani.

Urutan teknis: audit pasangan kategori berdasarkan nama + seksi pengguna; tambah kolom ID nullable dan indeks; isi ID secara deterministik dengan laporan baris ambigu/tidak cocok; ubah input dan query agar memilih ID tetapi tetap membaca baris lama; verifikasi hitungan sebelum/sesudah; baru pertimbangkan constraint serta penghapusan kolom teks pada pekerjaan terpisah. Tidak ada migrasi skema atau data yang dijalankan dalam audit ini.

## Tujuan

Pindahkan catatan aktivitas lama berkategori `Cuti` dan `Sakit` ke alur pengajuan Dinas Luar (DL) yang kini menangani status tersebut. Tinjau catatan `Hari Libur` secara terpisah. Setelah seluruh referensi aman, rapikan kategori `Cuti`, `Hari Libur`, dan `Sakit` pada master kategori aktivitas.

## Aturan yang disepakati

- Libur nasional dan cuti bersama SKB berlaku sebagai hari libur PJLP.
- PJLP tetap boleh mengisi aktivitas kerja pada hari libur jika ditugaskan. Aktivitas kerja tersebut harus tetap menjadi catatan aktivitas.
- Baris `Hari Libur` yang hanya menandai tanggal libur tidak menjadi pengajuan DL; kalender SKB menjadi sumber status hari libur.
- Baris `Cuti` dan `Sakit` tidak boleh menghasilkan duplikat bila pengajuan DL untuk pengguna dan tanggal terkait sudah ada.
- Lampiran, uraian, identitas pengguna, tanggal, status validasi, dan jejak asal perlu diaudit sebelum perubahan atau penghapusan.

## Urutan kerja sesi berikutnya

1. Pastikan backup database dapat dibaca dan identifikasi lingkungan serta database target.
2. Audit baca saja: jumlah baris per kategori, pengguna, rentang tanggal, status, dan lampiran; temukan baris `Hari Libur` yang berisi pekerjaan nyata.
3. Cocokkan setiap `Cuti`/`Sakit` dengan pengajuan DL yang ada; tetapkan pemetaan status dan aturan konflik, rentang tanggal, serta lampiran.
4. Siapkan skrip migrasi yang aman diulang, transaksi, pratinjau perubahan, dan laporan baris yang dilewati atau perlu keputusan manual.
5. Tinjau hasil konkret sebelum menjalankan perubahan database. Migrasi dan penghapusan data hanya dilakukan setelah instruksi eksplisit untuk tindakan tersebut.
6. Setelah verifikasi, rapikan kategori master yang tidak lagi dipakai dan dokumentasikan hasilnya.

Catatan: jangan menganggap semua baris `Hari Libur` sebagai data DL atau menghapus aktivitas kerja pada tanggal libur.
