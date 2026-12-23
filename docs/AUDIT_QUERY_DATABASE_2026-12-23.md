# Audit query dan database — 23 Desember 2026

## Cakupan dan batas

Audit ini membaca kode Laravel, migrasi, indeks/constraint PostgreSQL, statistik tabel, dan agregat data pada database lokal `ekinerja` (PostgreSQL 18.6). Semua SQL dijalankan dalam transaksi `BEGIN READ ONLY`; `EXPLAIN` tanpa `ANALYZE`. Tidak ada test, migrasi, perbaikan data, atau perubahan database. Angka adalah snapshot database lokal, bukan klaim tentang production. Statistik `n_live_tup` adalah estimasi PostgreSQL.

## Kesimpulan

**Belum optimal sepenuhnya.** Relasi penting dan sejumlah indeks sudah tersedia, tetapi rekap bulanan menjalankan query per pegawai, beberapa filter tanggal memakai fungsi pada kolom, dan ada indeks yang bertumpuk. Integritas referensial utama tampak baik pada pemeriksaan ini; beberapa data historis memerlukan peninjauan aturan bisnis sebelum diperbaiki.

## Temuan query dan indeks

| Prioritas | Temuan dan bukti kode | Dampak dan rekomendasi |
|---|---|---|
| Tinggi | `AttendanceService::getMonthlyRecap()` mengambil seluruh PJLP, lalu memanggil `getMonthlyCalculation()` untuk tiap orang. Metode itu membaca `absensi`, `dinas_luar`, dan aktivitas libur per orang. Pemanggil ekspor di `AttendanceController` juga mencari `User::findOrFail()` per baris. | Jumlah query tumbuh seiring jumlah pegawai. Ambil data periode untuk semua PIN/user terpilih secara batch, kelompokkan di memori, lalu gunakan perhitungan yang sama. Hilangkan eager load `attendances` yang hanya dipakai untuk `records` bila data batch sudah tersedia. Ukur jumlah query dan waktu pada salinan terisolasi sebelum/sesudah perubahan. |
| Sedang | Filter `whereYear()`/`whereMonth()` pada aktivitas, absensi, dan reminder; `whereDate()` pada presensi harian. | Pada PostgreSQL, fungsi tanggal pada kolom dapat menghalangi pemakaian indeks btree tanggal biasa. Gunakan rentang `>= awal` dan `< awal periode berikutnya` (atau `=` untuk kolom `date`). Pastikan filter tahun tetap diterapkan pada query dashboard bulanan. |
| Sedang | Dashboard memuat seluruh kategori aktivitas yang pernah dipakai melalui `distinct()->pluck('kategori')` tanpa batas periode, lalu menggabungkannya dengan kategori master. Pencarian bebas memakai `LIKE '%...%'` pada beberapa kolom. | Volume baca meningkat dengan histori; pencarian substring tidak didukung indeks btree biasa. Batasi kategori sesuai kebutuhan filter/periode; bila pencarian besar, evaluasi `pg_trgm` dan indeks GIN setelah mengukur rencana query. |
| Rendah | Indeks `users(role,status_user)` merupakan prefiks dari `(role,status_user,seksi_id)`; indeks kategori `(seksi_id,nama)` menggandakan unique index dengan kolom sama. Ada pula indeks tunggal yang bertumpuk dengan beberapa indeks komposit. | Tinjau `pg_stat_user_indexes` dan rencana query pada beban nyata, lalu hapus indeks yang benar-benar tidak dipakai lewat migrasi terpisah. Jangan menghapus hanya berdasarkan kemiripan definisi. |

Contoh `EXPLAIN` untuk filter aktivitas satu user dalam satu tahun memilih `aktivitas_user_id_foreign` lalu memfilter tanggal/status. Ini hanya satu bentuk query dengan statistik saat ini, bukan pengukuran performa menyeluruh. `pg_stat_user_tables.last_analyze` kosong untuk tabel yang dilihat; pertimbangkan pemeriksaan konfigurasi autovacuum/analyze dan statistik setelah impor besar, dengan persetujuan operasi administrasi database yang sesuai.

## Temuan data

| Pemeriksaan baca saja | Hasil | Penilaian |
|---|---:|---|
| Aktivitas dengan `jam_selesai <= jam_mulai` | 22 dari sekitar 13.191 | Perlu ditinjau. Seluruhnya bertanggal 2026. Perhitungan kredit aktivitas libur menolak rentang tidak valid; pastikan apakah ada kerja lintas tengah malam atau kesalahan input. |
| Presensi hanya memiliki scan pulang | 209 dari sekitar 3.844 | Data tidak lengkap, bukan otomatis korup. Rekap menandainya hadir tidak lengkap. Selidiki sumber sinkronisasi fingerprint dan tanggal terkait sebelum koreksi. |
| DL disetujui tanpa `verified_by` dan `verified_at` | 147 dari 355 | Kemungkinan data impor/historis; jejak persetujuan tidak lengkap. Jangan mengisi verifier rekaan. Cocokkan arsip sumber dan aturan audit. |
| Pengguna tanpa `seksi_id`, PIN pengguna duplikat, absensi dengan PIN kosong/tidak dikenal, scan pulang sebelum masuk, akhir DL sebelum awal, aktivitas dengan kategori ID kosong atau kategori/seksi tidak cocok | 0 untuk masing-masing | Tidak ditemukan pada snapshot dan pemeriksaan yang disebut. Ini bukan jaminan untuk seluruh jenis inkonsistensi. |
| Absensi `ALPA` dengan scan, `WFO` tanpa scan, atau `ALPA` yang bertumpang tindih dengan DL disetujui | 0 untuk masing-masing | Konsisten menurut aturan pemeriksaan ini. |

Status aktivitas saat audit: `Diterima` 12.499 dan `Menunggu` 692. Semua 355 DL berstatus `Disetujui`. Distribusi tersebut bisa berasal dari impor historis; validasi terhadap arsip sumber diperlukan sebelum menyimpulkan statusnya salah. Constraint FK melindungi aktivitas→pengguna/kategori dan DL→pengguna/verifier. Absensi menggunakan PIN teks sebagai penghubung ke pengguna, tanpa FK; perubahan PIN dapat membuat histori tidak terhubung meskipun saat ini tidak ditemukan PIN asing.

## Urutan tindak lanjut

1. Tinjau 22 aktivitas tidak valid, 209 scan pulang saja, dan 147 metadata persetujuan kosong bersama pemilik data. Simpan keputusan koreksi dan bukti sumber; jangan melakukan pembaruan massal otomatis.
2. Refaktor rekap bulanan menjadi pembacaan per periode secara batch. Pertahankan aturan status, libur, kompensasi, batas waktu, dan otorisasi yang berlaku.
3. Ganti filter tanggal berbasis fungsi dengan rentang yang setara, lalu bandingkan rencana query dan waktu pada salinan data terisolasi setelah ada izin pengujian.
4. Kumpulkan metrik query nyata dan penggunaan indeks sebelum menambah/menghapus indeks. Evaluasi penghubung `absensi` ke identitas pengguna yang stabil dalam desain skema terpisah.

Tidak ada perubahan aplikasi atau database yang diterapkan oleh audit ini. Seluruh rekomendasi implementasi dan perbaikan data masih **direncanakan**, belum diverifikasi melalui test atau benchmark.

## Tindak lanjut kode — 23 Desember 2026

Poin 2 dan 3 diterapkan setelah audit awal. `AttendanceService::getMonthlyRecap()` tetap memilih hanya PJLP aktif sesuai `user_id`/seksi, kemudian membaca absensi, DL, dan aktivitas disetujui untuk periode itu dalam tiga query batch. Perhitungan harian, prioritas DL disetujui atas menunggu, pengecualian libur, dan alokasi kompensasi masih memakai `getMonthlyCalculation()` yang sama. Pemanggilan metode tersebut secara mandiri tetap memakai pembacaan per pengguna. Ekspor PDF rekap mengambil pengguna terkait sekali untuk perhitungan dan identitas penandatangan. Filter bulan/tanggal pada controller aktivitas, presensi, dashboard, reminder, serta log memakai rentang tanggal atau kesetaraan langsung pada kolom `date`; batas bulan tetap inklusif dan `created_at` memakai batas atas eksklusif.

### Metrik PostgreSQL lokal

Snapshot `pg_stat_user_tables` menunjukkan `aktivitas`: 17 sequential scan, 286 index scan, sekitar 13.191 baris; `absensi`: 9, 484, sekitar 3.844 baris; `dinas_luar`: 23, 175, sekitar 355 baris. `pg_stat_user_indexes` mencatat pemakaian `aktivitas_user_tanggal_status_index` 139 scan, `absensi_tanggal_keterangan_index` 187 scan, dan `absensi_pin_tanggal_unique` 154 scan. `kategori_aktivitas_seksi_nama_index` dan beberapa indeks lain menunjukkan 0 scan pada snapshot ini. Statistik bersifat kumulatif sejak reset statistik dan mencakup proses lain, sehingga **tidak dapat dikaitkan langsung** dengan halaman rekap. `pg_stat_statements` belum terpasang; metrik waktu query nyata per pola SQL tidak tersedia. Autoanalyze terakhir tercatat 23 Desember 2026 untuk tiga tabel besar; kolom `last_analyze` kosong berarti belum ada ANALYZE manual, bukan berarti tidak pernah dianalisis.

Perbandingan **waktu** sebelum/sesudah belum dilakukan: pengukuran eksekusi pada salinan data terisolasi memerlukan izin pengujian terpisah sesuai kebijakan proyek. `EXPLAIN` tanpa `ANALYZE` sebelumnya hanya menunjukkan rencana untuk satu filter aktivitas dan bukan pembandingan waktu. Belum ada indeks yang ditambah atau dihapus.

### Rancangan identitas stabil untuk `absensi` (belum diterapkan)

Usulan skema: tambah `absensi.user_id` nullable dengan FK ke `users.id`, pertahankan `pin` sebagai snapshot PIN mesin. Lakukan pemetaan historis hanya untuk PIN yang unik dan memiliki pemilik yang dapat dibuktikan pada tanggal presensi. PIN yang pernah dipakai ulang atau tidak punya bukti kepemilikan harus masuk daftar peninjauan, bukan ditebak. Setelah validasi hasil pemetaan, alur sinkronisasi menulis `user_id` dari pemetaan PIN aktif dalam transaksi yang sama dengan presensi; alur baca dapat beralih bertahap sambil tetap mendukung baris historis tanpa `user_id`. Baru setelah semua jalur baca/ekspor dan aturan penghapusan pengguna disepakati, pertimbangkan constraint tambahan serta indeks `(user_id, tanggal)`. Rancangan ini memerlukan migrasi, perubahan kode, dan proses backfill terpisah dengan persetujuan; **tidak ada perubahan database sekarang**.

Pemeriksaan statis `php -l` pada enam file PHP yang diubah berhasil. Test, benchmark, dan verifikasi perilaku runtime belum dijalankan.

## Temuan lanjutan: Tarik Mesin

Log lokal 23 Desember 2026 pukul 08:59–09:01 menunjukkan sinkronisasi gagal dengan `duplicate key` pada primary key `absensi`. Audit baca saja menemukan `MAX(absensi.id)=3845`, sedangkan sequence identity yang **terikat ke kolom** adalah `public.absensi_id_seq2` dengan `last_value=6` dan `is_called=true`. Sequence lama `absensi_id_seq` bernilai 3784 tetapi tidak terikat ke kolom; memperbaiki sequence lama tidak akan memperbaiki Tarik Mesin. Alur `syncFromMachine()` membungkus semua penyimpanan dalam transaksi, sehingga percobaan yang gagal dibatalkan.

Perbaikan ada di [`scripts/repair-absensi-sequence.sql`](../scripts/repair-absensi-sequence.sql). Skrip mengunci tabel selama pembacaan `MAX(id)` dan menaikkan sequence identity ke nilai aman tanpa mengubah baris absensi; ia tidak menurunkan sequence yang sudah lebih maju. Jika target berbeda dari database lokal ini, periksa sequence dan `MAX(id)` pada target sebelum eksekusi.

### Eksekusi setelah persetujuan

Setelah persetujuan pengguna, backup lokal dibuat di `storage/app/backups/ekinerja-before-absensi-sequence-20261223-090336.dump` (836.235 byte). Skrip dijalankan pada database lokal `ekinerja` dan selesai dengan `COMMIT`. Pemeriksaan baca saja sesudahnya: sequence terikat `public.absensi_id_seq2` bernilai 3846 dengan `is_called=false`, sehingga ID berikutnya 3846; `MAX(absensi.id)` tetap 3845 dan jumlah baris tetap 3.844. **Perbaikan sequence telah dieksekusi hanya pada database lokal ini.** Sinkronisasi Tarik Mesin belum dicoba ulang, sehingga keberhasilan alur end-to-end belum terverifikasi. Perbaikan ini tidak menyelaraskan sequence pada database lain.
