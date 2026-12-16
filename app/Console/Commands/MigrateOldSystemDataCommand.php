<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MigrateOldSystemDataCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'epjlp:migrate-old-data {--source-db=epjlp_old_temp : Nama database temporer sumber migrasi}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Migrasi data asli aktivitas harian, absensi (presensi), dinas luar, dan laporan bulanan dari sistem lama serta menghapus data dummy.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->error('Perintah migrasi lama ini khusus MySQL dan tidak boleh dijalankan pada PostgreSQL.');
            return self::FAILURE;
        }

        $sourceDb = $this->option('source-db');

        $this->info("Memulai migrasi data asli dari database sumber: {$sourceDb}...");

        // Pastikan database sumber ada
        $dbCheck = DB::select("SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ?", [$sourceDb]);
        if (empty($dbCheck)) {
            $this->error("Database sumber '{$sourceDb}' tidak ditemukan di MySQL!");
            return Command::FAILURE;
        }

        try {
            // Disable foreign key checks for clean atomic migration
            DB::statement('SET FOREIGN_KEY_CHECKS = 0');

            // 1. Bersihkan & Migrasi Tabel Absensi (Presensi)
            $this->info("1. Mengosongkan data absensi dummy dan memigrasikan data presensi asli...");
            DB::statement("DELETE FROM epjlp.absensi");

            // Insert data absensi asli dari sistem lama
            // Normalisasi keterangan: jika kosong/null dan ada absen_masuk, set 'WFO'
            DB::statement("
                INSERT INTO epjlp.absensi (id, pin, tanggal, absen_masuk, absen_pulang, terlambat, pulang_cepat, waktu_kompensasi, keterangan, created_at, updated_at)
                SELECT 
                    id, 
                    pin, 
                    tanggal, 
                    absen_masuk, 
                    absen_pulang, 
                    terlambat, 
                    pulang_cepat, 
                    waktu_kompensasi,
                    CASE 
                        WHEN keterangan = 'DL AWAL' THEN 'DL AWAL'
                        WHEN keterangan = 'DL AKHIR' THEN 'DL AKHIR'
                        WHEN keterangan = 'DL PENUH' THEN 'DL PENUH'
                        WHEN keterangan = 'DL DITOLAK' THEN 'DL DITOLAK'
                        WHEN keterangan IN ('IZIN AWAL', 'IZIN AKHIR', 'IZIN PENUH', 'SAKIT', 'CUTI', 'ALPA', 'WFH') THEN keterangan
                        WHEN (keterangan IS NULL OR keterangan = '') AND (absen_masuk IS NOT NULL OR absen_pulang IS NOT NULL) THEN 'WFO'
                        ELSE NULL
                    END as keterangan,
                    created_at, 
                    updated_at
                FROM `{$sourceDb}`.absensi
            ");
            $absCount = DB::table('absensi')->count();
            $this->info("   -> Berhasil memigrasikan {$absCount} data absensi asli.");

            // 2. Migrasi Tabel Aktivitas Harian
            $this->info("2. Mengosongkan data aktivitas dummy dan memigrasikan aktivitas harian asli...");
            DB::statement("DELETE FROM epjlp.aktivitas");

            // Insert data aktivitas asli dari sistem lama
            // Status aktivitas yang diterima memakai nilai Diterima.
            DB::statement("
                INSERT INTO epjlp.aktivitas (id, user_id, no, tanggal, jam_mulai, jam_selesai, kategori, lokasi, nama_unit, uraian, lampiran, status_validasi, catatan, created_at, updated_at)
                SELECT 
                    id, 
                    user_id, 
                    no, 
                    tanggal, 
                    jam_mulai, 
                    jam_selesai, 
                    kategori, 
                    lokasi, 
                    nama_unit, 
                    uraian, 
                    lampiran,
                    CASE 
                        WHEN status_validasi = 'Diterima' THEN 'Diterima'
                        WHEN status_validasi = 'Disetujui' THEN 'Diterima'
                        WHEN status_validasi = 'Ditolak' THEN 'Ditolak'
                        ELSE 'Menunggu'
                    END as status_validasi,
                    COALESCE(catatan, '') as catatan,
                    created_at, 
                    updated_at
                FROM `{$sourceDb}`.aktivitas
            ");
            $actCount = DB::table('aktivitas')->count();
            $this->info("   -> Berhasil memigrasikan {$actCount} data aktivitas harian asli.");

            // 3. Migrasi Tabel Dinas Luar
            $this->info("3. Memigrasikan data dinas luar asli...");
            DB::statement("DELETE FROM epjlp.dinas_luar");

            // Normalisasi tipe: 'DL Penuh' -> 'DL PENUH', 'DL Awal' -> 'DL AWAL', 'DL Akhir' -> 'DL AKHIR'
            // Normalisasi foto: hilangkan prefix 'upload/dinas_luar/' jika ada
            DB::statement("
                INSERT INTO epjlp.dinas_luar (id, user_id, tipe, keterangan, status_verifikasi, verified_by, verified_at, latitude, longitude, alamat, foto, berkas_pdf, waktu, created_at, updated_at)
                SELECT 
                    id, 
                    user_id, 
                    CASE 
                        WHEN UPPER(tipe) LIKE '%AWAL%' THEN 'DL AWAL'
                        WHEN UPPER(tipe) LIKE '%AKHIR%' THEN 'DL AKHIR'
                        ELSE 'DL PENUH'
                    END as tipe,
                    keterangan, 
                    CASE 
                        WHEN status_verifikasi = 'Disetujui' THEN 'Disetujui'
                        WHEN status_verifikasi = 'Ditolak' THEN 'Ditolak'
                        ELSE 'Menunggu'
                    END as status_verifikasi,
                    verified_by, 
                    verified_at, 
                    latitude, 
                    longitude, 
                    alamat, 
                    CASE 
                        WHEN foto LIKE 'upload/dinas_luar/%' THEN CONCAT('dinas_luar/', SUBSTRING(foto, 19))
                        WHEN foto NOT LIKE 'dinas_luar/%' AND foto IS NOT NULL THEN CONCAT('dinas_luar/', foto)
                        ELSE foto
                    END as foto,
                    NULL as berkas_pdf,
                    waktu, 
                    created_at, 
                    updated_at
                FROM `{$sourceDb}`.dinas_luar
            ");
            $dlCount = DB::table('dinas_luar')->count();
            $this->info("   -> Berhasil memigrasikan {$dlCount} data dinas luar asli.");

            // 4. Migrasi Laporan Bulanan Aktivitas
            $this->info("4. Memigrasikan data laporan bulanan aktivitas asli...");
            DB::statement("DELETE FROM epjlp.laporan_bulanan_aktivitas");

            DB::statement("
                INSERT INTO epjlp.laporan_bulanan_aktivitas (id, user_id, periode, analisa_kesimpulan, rekomendasi, created_at, updated_at)
                SELECT 
                    id, 
                    user_id, 
                    periode, 
                    analisa_kesimpulan, 
                    rekomendasi, 
                    created_at, 
                    updated_at
                FROM `{$sourceDb}`.laporan_bulanan_aktivitas
            ");
            $lbCount = DB::table('laporan_bulanan_aktivitas')->count();
            $this->info("   -> Berhasil memigrasikan {$lbCount} data laporan bulanan aktivitas asli.");

            DB::statement('SET FOREIGN_KEY_CHECKS = 1');

            $this->info("\n=== MIGRASI DATA ASLI BERHASIL SEPENUHNYA ===");
            $this->info("Ringkasan Data Asli yang Dimigrasi:");
            $this->info("- Aktivitas Harian  : {$actCount} data");
            $this->info("- Absensi (Presensi): {$absCount} data");
            $this->info("- Dinas Luar (DL)   : {$dlCount} data");
            $this->info("- Laporan Bulanan   : {$lbCount} data");

            return Command::SUCCESS;
        } catch (\Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            DB::statement('SET FOREIGN_KEY_CHECKS = 1');
            $this->error("Gagal melakukan migrasi: " . $e->getMessage());
            return Command::FAILURE;
        }
    }
}
