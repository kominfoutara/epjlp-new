<?php

namespace App\Console\Commands;

use App\Models\ActivityCategory;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class MigrateLegacyActivityCategoriesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'epjlp:migrate-categories {--source=c:\\Users\\andika\\epjlp-main : Path folder project sistem lama}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Migrasikan seluruh data kategori aktivitas dari database sistem lama ke sistem baru secara lengkap dan aman.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $sourcePath = rtrim($this->option('source'), '\\/');
        $this->info("Memulai migrasi Kategori Aktivitas dari sistem lama di: {$sourcePath}...");

        $sqlPath = $sourcePath . DIRECTORY_SEPARATOR . 'db_epjlp.sql';
        if (!File::exists($sqlPath)) {
            $this->error("Berkas database SQL tidak ditemukan di: {$sqlPath}");
            return Command::FAILURE;
        }

        // 1. Parse kategori_aktivitas dari berkas SQL
        $categoriesFromSql = $this->parseCategoriesFromSql($sqlPath);
        $this->info("Ditemukan " . count($categoriesFromSql) . " kategori aktivitas resmi dari berkas dump SQL.");

        if (empty($categoriesFromSql)) {
            $this->warn("Tidak ada data kategori yang berhasil diekstrak dari SQL. Menggunakan master dataset cadangan...");
            $categoriesFromSql = $this->getFallbackCategories();
        }

        // 2. Tambahkan kategori 'Tugas dan Arahan Pimpinan' untuk Seksi KIP dan Seksi ID jika belum ada
        // agar seluruh seksi memiliki opsi penugasan langsung pimpinan
        $additionalCategories = [
            [
                'nama' => 'Tugas dan Arahan Pimpinan',
                'seksi' => 'Seksi KIP',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'nama' => 'Tugas dan Arahan Pimpinan',
                'seksi' => 'Seksi ID',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ];

        $mergedList = array_merge($categoriesFromSql, $additionalCategories);

        $insertedCount = 0;
        $updatedCount = 0;

        DB::beginTransaction();
        try {
            foreach ($mergedList as $item) {
                $item['seksi_id'] = \App\Models\Seksi::idForName($item['seksi'] ?? null);
                if (!$item['seksi_id']) {
                    throw new \RuntimeException('Seksi kategori lama tidak ditemukan pada master.');
                }
                $category = ActivityCategory::where('nama', $item['nama'])
                    ->where('seksi_id', $item['seksi_id'])
                    ->first();

                if ($category) {
                    $category->update([
                        'updated_at' => $item['updated_at'] ?? now(),
                    ]);
                    $updatedCount++;
                } else {
                    ActivityCategory::create([
                        'nama' => $item['nama'],
                        'seksi_id' => $item['seksi_id'],
                        'created_at' => $item['created_at'] ?? now(),
                        'updated_at' => $item['updated_at'] ?? now(),
                    ]);
                    $insertedCount++;
                }
            }
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error("Gagal melakukan migrasi kategori: " . $e->getMessage());
            return Command::FAILURE;
        }

        $this->info("Migrasi berhasil! Ditambahkan: {$insertedCount}, Diperbarui: {$updatedCount}");

        // 3. Tampilkan ringkasan kategori per seksi
        $allCategories = ActivityCategory::orderBy('seksi_id')->orderBy('nama')->get();
        $this->newLine();
        $this->info("Daftar Kategori Aktivitas Terkini di Sistem (" . $allCategories->count() . " Total Data):");

        $tableData = [];
        foreach ($allCategories as $idx => $cat) {
            $tableData[] = [
                'No' => $idx + 1,
                'ID' => $cat->id,
                'Seksi' => $cat->seksi,
                'Nama Kategori' => $cat->nama,
            ];
        }

        $this->table(['No', 'ID', 'Seksi', 'Nama Kategori'], $tableData);

        return Command::SUCCESS;
    }

    /**
     * Parse INSERT statements for kategori_aktivitas from the SQL file.
     */
    private function parseCategoriesFromSql(string $filePath): array
    {
        $handle = fopen($filePath, 'r');
        if (!$handle) {
            return [];
        }

        $categories = [];
        $inTargetTable = false;

        while (($line = fgets($handle)) !== false) {
            if (strpos($line, "INSERT INTO `kategori_aktivitas`") !== false) {
                $inTargetTable = true;
            }

            if ($inTargetTable) {
                if (preg_match_all("/\((\d+),\s*'([^']+)',\s*'([^']+)',\s*'([^']*)',\s*'([^']*)'\)/", $line, $matches, PREG_SET_ORDER)) {
                    foreach ($matches as $m) {
                        $categories[] = [
                            'legacy_id' => (int) $m[1],
                            'nama' => trim($m[2]),
                            'seksi' => trim($m[3]),
                            'created_at' => $m[4] ?: now(),
                            'updated_at' => $m[5] ?: now(),
                        ];
                    }
                }

                if (strpos($line, ';') !== false && strpos($line, "INSERT INTO `kategori_aktivitas`") === false) {
                    $inTargetTable = false;
                }
            }
        }

        fclose($handle);
        return $categories;
    }

    /**
     * Fallback predefined categories if parsing fails.
     */
    private function getFallbackCategories(): array
    {
        return [
            // ASTIK (16)
            ['nama' => 'Update modul/website/microsite', 'seksi' => 'Seksi ASTIK'],
            ['nama' => 'Monitoring Server', 'seksi' => 'Seksi ASTIK'],
            ['nama' => 'Dukungan Teknis Aplikasi', 'seksi' => 'Seksi ASTIK'],
            ['nama' => 'Fasilitasi Zoom Meeting / Live Streaming', 'seksi' => 'Seksi ASTIK'],
            ['nama' => 'Statistik Sektoral', 'seksi' => 'Seksi ASTIK'],
            ['nama' => 'Satu Data Indonesia', 'seksi' => 'Seksi ASTIK'],
            ['nama' => 'Penerbitan Sertifikat Elektronik', 'seksi' => 'Seksi ASTIK'],
            ['nama' => 'Instalasi Antivirus', 'seksi' => 'Seksi ASTIK'],
            ['nama' => 'Insiden Siber', 'seksi' => 'Seksi ASTIK'],
            ['nama' => 'Kontra Pengindraan', 'seksi' => 'Seksi ASTIK'],
            ['nama' => 'Fasilitasi Email JakGo', 'seksi' => 'Seksi ASTIK'],
            ['nama' => 'Diseminasi Keamanan Informasi', 'seksi' => 'Seksi ASTIK'],
            ['nama' => 'Survey Indeks Kepuasan Layanan Persandian', 'seksi' => 'Seksi ASTIK'],
            ['nama' => 'Tugas dan Arahan Pimpinan', 'seksi' => 'Seksi ASTIK'],
            ['nama' => 'Update, backup, dan pemulihan (restore) source code serta basis data secara periodik', 'seksi' => 'Seksi ASTIK'],
            ['nama' => 'Manajemen Resiko SPBE', 'seksi' => 'Seksi ASTIK'],

            // KIP (8)
            ['nama' => 'Dokumentasi', 'seksi' => 'Seksi KIP'],
            ['nama' => 'Liputan', 'seksi' => 'Seksi KIP'],
            ['nama' => 'Edit Video', 'seksi' => 'Seksi KIP'],
            ['nama' => 'Desain Grafis', 'seksi' => 'Seksi KIP'],
            ['nama' => 'Membuat Konten', 'seksi' => 'Seksi KIP'],
            ['nama' => 'Edit Berita', 'seksi' => 'Seksi KIP'],
            ['nama' => 'Graphic Motion', 'seksi' => 'Seksi KIP'],
            ['nama' => 'Aproval Publikasi', 'seksi' => 'Seksi KIP'],

            // ID (7)
            ['nama' => 'Melakukan pengecekan dan pemeliharaan sistem komputer dan jaringan', 'seksi' => 'Seksi ID'],
            ['nama' => 'Mendiagnosis dan memecahkan masalah (troubleshooting) sistem, jaringan dan hardware yang rumit/kompleks', 'seksi' => 'Seksi ID'],
            ['nama' => 'Melakukan instalasi/re-instalasi jaringan (crimping, splicing dan testing)', 'seksi' => 'Seksi ID'],
            ['nama' => 'Melaksanakan penataan sarana dan prasarana perangkat jaringan', 'seksi' => 'Seksi ID'],
            ['nama' => 'Melakukan konfigurasi pada perangkat jaringan', 'seksi' => 'Seksi ID'],
            ['nama' => 'Melakukan pemeriksaan keamanan kelistrikan pada peralatan jaringan', 'seksi' => 'Seksi ID'],
            ['nama' => 'Memfasilitasi serta melakukan pendampingan teknis penggunaan peralatan teknologi multimedia', 'seksi' => 'Seksi ID'],
        ];
    }
}
