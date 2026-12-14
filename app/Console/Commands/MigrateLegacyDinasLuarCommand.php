<?php

namespace App\Console\Commands;

use App\Models\DinasLuar;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class MigrateLegacyDinasLuarCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'epjlp:migrate-legacy-dl {--source=c:\\Users\\andika\\epjlp-main : Path folder project sistem lama}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Migrasikan seluruh data dan berkas foto/dokumen Dinas Luar (DL) dari sistem lama ke sistem baru secara lengkap dan aman.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $sourcePath = rtrim($this->option('source'), '\\/');
        $this->info("Memulai sinkronisasi dan migrasi Dinas Luar dari: {$sourcePath}...");

        if (!File::isDirectory($sourcePath)) {
            $this->error("Folder sistem lama tidak ditemukan di: {$sourcePath}");
            return Command::FAILURE;
        }

        // 1. Sinkronisasi berkas foto Dinas Luar
        $sourceUploadDir = $sourcePath . DIRECTORY_SEPARATOR . 'upload' . DIRECTORY_SEPARATOR . 'dinas_luar';
        $targetStorageDir = storage_path('app/public/dinas_luar');
        $publicStorageDir = public_path('storage/dinas_luar');

        if (!File::isDirectory($targetStorageDir)) {
            File::makeDirectory($targetStorageDir, 0755, true);
        }
        if (!File::isDirectory($publicStorageDir)) {
            File::makeDirectory($publicStorageDir, 0755, true);
        }

        $copiedFiles = 0;
        if (File::isDirectory($sourceUploadDir)) {
            $files = File::files($sourceUploadDir);
            $this->info("Ditemukan " . count($files) . " berkas foto DL di folder sumber.");

            foreach ($files as $file) {
                $filename = $file->getFilename();
                $targetFile = $targetStorageDir . DIRECTORY_SEPARATOR . $filename;
                $publicFile = $publicStorageDir . DIRECTORY_SEPARATOR . $filename;

                if (!File::exists($targetFile)) {
                    File::copy($file->getPathname(), $targetFile);
                    $copiedFiles++;
                }
                if (!File::exists($publicFile)) {
                    File::copy($file->getPathname(), $publicFile);
                }
            }
            $this->info("Berhasil menyalin {$copiedFiles} berkas baru ke storage dinas_luar.");
        } else {
            $this->warn("Folder upload/dinas_luar tidak ditemukan di sumber, melanjutkan migrasi database...");
        }

        // 2. Baca SQL Dump jika ada
        $sqlDumpFile = $sourcePath . DIRECTORY_SEPARATOR . 'db_epjlp.sql';
        if (File::exists($sqlDumpFile)) {
            $this->info("Membaca data dinas_luar dari db_epjlp.sql...");
            $handle = fopen($sqlDumpFile, 'r');
            $inDlBlock = false;
            $dlRows = [];

            if ($handle) {
                while (($line = fgets($handle)) !== false) {
                    if (str_contains($line, 'INSERT INTO `dinas_luar`')) {
                        $inDlBlock = true;
                        continue;
                    }
                    if ($inDlBlock) {
                        $trimmed = trim($line);
                        if (str_starts_with($trimmed, '(')) {
                            $dlRows[] = $trimmed;
                        }
                        if (str_ends_with($trimmed, ';')) {
                            break;
                        }
                    }
                }
                fclose($handle);
            }

            $this->info("Ditemukan " . count($dlRows) . " baris data dinas_luar di db_epjlp.sql.");

            // Users cache for quick mapping
            $usersMap = User::pluck('id', 'id')->all();

            $importedOrUpdated = 0;
            foreach ($dlRows as $row) {
                // Parse SQL tuple: (id, user_id, tipe, keterangan, status_verifikasi, verified_by, verified_at, latitude, longitude, alamat, foto, waktu, created_at, updated_at)
                // We use regex tokenizer to safely extract values
                if (preg_match('/^\((\d+),\s*(\d+),\s*\'([^\']*)\',\s*\'(.*)\',\s*\'([^\']*)\',\s*(NULL|\d+),\s*(NULL|\'[^\']*\'),\s*(NULL|[-\d\.]+),\s*(NULL|[-\d\.]+),\s*\'(.*)\',\s*\'(.*)\',\s*\'([^\']*)\',\s*\'([^\']*)\',\s*\'([^\']*)\'/U', $row, $m)) {
                    $id = (int)$m[1];
                    $userId = (int)$m[2];
                    $rawTipe = $m[3];
                    $keterangan = stripslashes($m[4]);
                    $rawStatus = $m[5];
                    $verifiedBy = $m[6] === 'NULL' ? null : (int)$m[6];
                    $verifiedAt = $m[7] === 'NULL' ? null : trim($m[7], "'");
                    $latitude = $m[8] === 'NULL' ? null : (float)$m[8];
                    $longitude = $m[9] === 'NULL' ? null : (float)$m[9];
                    $alamat = stripslashes($m[10]);
                    $rawFoto = stripslashes($m[11]);
                    $waktu = $m[12];
                    $createdAt = $m[13];
                    $updatedAt = $m[14];

                    // Validasi user_id ada
                    if (!isset($usersMap[$userId])) {
                        continue;
                    }
                    if ($verifiedBy && !isset($usersMap[$verifiedBy])) {
                        $verifiedBy = null;
                    }

                    // Normalisasi tipe
                    $upperTipe = strtoupper($rawTipe);
                    if (str_contains($upperTipe, 'AWAL')) {
                        $tipe = 'DL AWAL';
                    } elseif (str_contains($upperTipe, 'AKHIR')) {
                        $tipe = 'DL AKHIR';
                    } else {
                        $tipe = 'DL PENUH';
                    }

                    // Normalisasi status
                    if ($rawStatus === 'Disetujui') {
                        $status = 'Disetujui';
                    } elseif ($rawStatus === 'Ditolak') {
                        $status = 'Ditolak';
                    } else {
                        $status = 'Menunggu';
                    }

                    // Normalisasi foto: simpan format standar dinas_luar/nama_file.jpg
                    $foto = $rawFoto;
                    if ($foto) {
                        $foto = str_replace('upload/dinas_luar/', '', $foto);
                        $foto = ltrim($foto, '/');
                        if (!str_starts_with($foto, 'dinas_luar/')) {
                            $foto = 'dinas_luar/' . $foto;
                        }
                    }

                    DB::table('dinas_luar')->updateOrInsert(
                        ['id' => $id],
                        [
                            'user_id' => $userId,
                            'tipe' => $tipe,
                            'keterangan' => $keterangan,
                            'status_verifikasi' => $status,
                            'verified_by' => $verifiedBy,
                            'verified_at' => $verifiedAt,
                            'latitude' => $latitude,
                            'longitude' => $longitude,
                            'alamat' => $alamat,
                            'foto' => $foto,
                            'waktu' => $waktu,
                            'created_at' => $createdAt,
                            'updated_at' => $updatedAt,
                        ]
                    );

                    $importedOrUpdated++;
                }
            }

            $this->info("Berhasil mengimpor / memperbarui {$importedOrUpdated} data dinas_luar dari SQL dump.");
        }

        // 3. Normalisasi semua record yang ada di database saat ini agar path foto selalu memiliki prefix 'dinas_luar/'
        $updatedPrefix = DB::table('dinas_luar')
            ->whereNotNull('foto')
            ->where('foto', '!=', '')
            ->where('foto', 'not like', 'dinas_luar/%')
            ->update([
                'foto' => DB::raw("CONCAT('dinas_luar/', REPLACE(foto, 'upload/dinas_luar/', ''))")
            ]);

        $this->info("Normalisasi prefix 'dinas_luar/' selesai: {$updatedPrefix} record diperbarui.");

        $totalDl = DB::table('dinas_luar')->count();
        $this->info("Total data Dinas Luar aktif di sistem saat ini: {$totalDl} data.");

        return Command::SUCCESS;
    }
}
