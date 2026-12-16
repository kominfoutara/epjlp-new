<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\Seksi;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;

class ImportLegacyPostgres extends Command
{
    protected $signature = 'legacy:import-postgres {--file=database/epjlp_old.sql} {--apply : Cadangkan database lalu impor data yang belum ada}';
    protected $description = 'Impor tambahan dump MySQL lama ke PostgreSQL tanpa menghapus atau menimpa baris aktif.';

    public function handle(): int
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->error('Target harus PostgreSQL.');
            return self::FAILURE;
        }
        $file = base_path($this->option('file'));
        if (! is_file($file)) {
            $this->error('File dump tidak ditemukan.');
            return self::FAILURE;
        }
        $parser = new Process(['node', base_path('scripts/legacy-dump-rows.cjs'), $file]);
        $parser->setTimeout(120);
        $parser->run();
        if (! $parser->isSuccessful()) {
            $this->error('Parser dump gagal: ' . $parser->getErrorOutput());
            return self::FAILURE;
        }
        $source = [];
        foreach (explode("\n", trim($parser->getOutput())) as $line) {
            if (! $line) continue;
            $item = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            $source[$item['table']][] = $item['row'];
        }
        $requiredTables = ['user', 'absensi', 'aktivitas', 'dinas_luar', 'kategori_aktivitas', 'laporan_bulanan_aktivitas'];
        foreach ($requiredTables as $table) {
            if (! isset($source[$table])) {
                $this->error("Tabel sumber {$table} tidak ditemukan; impor dibatalkan.");
                return self::FAILURE;
            }
        }

        $users = DB::table('users')->get(['id', 'username', 'pin', 'nama_lengkap', 'email', 'seksi_id', 'role'])->keyBy('username');
        $userMap = [];
        $differentExisting = array_fill_keys($requiredTables, 0);
        $differentFields = [];
        foreach ($source['user'] as $row) {
            $target = $users->get($row['username']);
            if (! $target || (string) ($target->pin ?? '') !== (string) ($row['pin'] ?? '')) {
                $this->error("Akun lama #{$row['id']} belum cocok berdasarkan username dan PIN. Tidak ada data yang ditulis.");
                return self::FAILURE;
            }
            $userMap[$row['id']] = $target->id;
            if (trim((string) $target->nama_lengkap) !== trim((string) $row['nama_lengkap'])
                || trim((string) $target->email) !== trim((string) $row['email'])
                || (int) $target->seksi_id !== (int) Seksi::idForName($row['seksi'] ?? null)
                || $target->role !== $row['role']) $differentExisting['user']++;
        }

        $attendanceKeys = DB::table('absensi')->get(['pin', 'tanggal', 'absen_masuk', 'absen_pulang', 'keterangan'])
            ->keyBy(fn ($r) => ($r->pin ?? '') . '|' . $r->tanggal);
        $activityById = DB::table('aktivitas')->get(['id', 'user_id', 'no', 'tanggal', 'jam_mulai', 'jam_selesai', 'uraian', 'status_validasi', 'lampiran'])->keyBy('id');
        $activitySignatures = $activityById->mapWithKeys(fn ($r) => [$this->activityKey((array) $r) => $r]);
        $dlById = DB::table('dinas_luar')->get(['id', 'user_id', 'tipe', 'waktu', 'keterangan'])->keyBy('id');
        $dlSignatures = $dlById->mapWithKeys(fn ($r) => [$this->dlKey((array) $r) => true]);
        $categoryKeys = DB::table('kategori_aktivitas')->get(['nama', 'seksi_id'])
            ->keyBy(fn ($r) => $r->nama . '|' . $r->seksi_id);
        $reportKeys = DB::table('laporan_bulanan_aktivitas')->get(['user_id', 'periode'])
            ->keyBy(fn ($r) => $r->user_id . '|' . $r->periode);
        $plan = array_fill_keys($requiredTables, []);
        $photosToCopy = [];
        $missingPhotos = 0;
        $seenAttendance = [];
        foreach ($source['absensi'] as $row) {
            $key = ($row['pin'] ?? '') . '|' . $row['tanggal'];
            if (isset($seenAttendance[$key])) {
                $this->error('Dump memuat PIN dan tanggal absensi duplikat; impor dibatalkan.');
                return self::FAILURE;
            }
            $seenAttendance[$key] = true;
            $existing = $attendanceKeys->get($key);
            if (! $existing) $plan['absensi'][] = $row;
            else {
                $scanDiff = substr((string) $existing->absen_masuk, 0, 8) !== substr((string) $row['absen_masuk'], 0, 8)
                    || substr((string) $existing->absen_pulang, 0, 8) !== substr((string) $row['absen_pulang'], 0, 8);
                $statusDiff = (string) $existing->keterangan !== (string) $row['keterangan'];
                if ($scanDiff || $statusDiff) $differentExisting['absensi']++;
                if ($scanDiff) $differentFields['absensi_scan'] = ($differentFields['absensi_scan'] ?? 0) + 1;
                if ($statusDiff) $differentFields['absensi_status'] = ($differentFields['absensi_status'] ?? 0) + 1;
            }
        }
        foreach ($source['aktivitas'] as $row) {
            if (! isset($userMap[$row['user_id']])) return $this->missingUser('aktivitas', $row['id']);
            $row['user_id'] = $userMap[$row['user_id']];
            $key = $this->activityKey($row);
            if (! $activitySignatures->has($key)) {
                $plan['aktivitas'][] = $row;
                $activitySignatures->put($key, true);
            } elseif (is_object($activitySignatures->get($key))) {
                $existing = $activitySignatures->get($key);
                $statusDiff = $existing->status_validasi !== $row['status_validasi'];
                $attachmentDiff = (string) $existing->lampiran !== (string) $row['lampiran'];
                if ($statusDiff || $attachmentDiff) $differentExisting['aktivitas']++;
                if ($statusDiff) $differentFields['aktivitas_status'] = ($differentFields['aktivitas_status'] ?? 0) + 1;
                if ($attachmentDiff) $differentFields['aktivitas_lampiran'] = ($differentFields['aktivitas_lampiran'] ?? 0) + 1;
            }
        }
        foreach ($source['dinas_luar'] as $row) {
            if (! isset($userMap[$row['user_id']])) return $this->missingUser('dinas_luar', $row['id']);
            $row['user_id'] = $userMap[$row['user_id']];
            if ($row['verified_by'] !== null) {
                if (! isset($userMap[$row['verified_by']])) return $this->missingUser('dinas_luar.verified_by', $row['id']);
                $row['verified_by'] = $userMap[$row['verified_by']];
            }
            $row['tipe'] = $this->normalizeDlType($row['tipe']);
            $key = $this->dlKey($row);
            if (! $dlSignatures->has($key)) {
                if ($row['foto']) {
                    $name = basename(str_replace('\\', '/', $row['foto']));
                    $sourcePhoto = public_path('upload/dinas_luar/' . $name);
                    $row['foto'] = 'dinas_luar/' . $name;
                    if (is_file($sourcePhoto)) $photosToCopy[$name] = $sourcePhoto;
                    else $missingPhotos++;
                }
                $plan['dinas_luar'][] = $row;
                $dlSignatures->put($key, true);
            }
        }
        foreach ($source['kategori_aktivitas'] as $row) {
            $row['seksi_id'] = Seksi::idForName($row['seksi'] ?? null);
            if (!$row['seksi_id']) {
                $this->error("Seksi kategori lama #{$row['id']} tidak ditemukan pada master; impor dibatalkan.");
                return self::FAILURE;
            }
            if (Schema::hasColumn('kategori_aktivitas', 'seksi')) {
                $row['seksi'] = Seksi::withTrashed()->find($row['seksi_id'])->nama;
            } else {
                unset($row['seksi']);
            }
            $key = $row['nama'] . '|' . $row['seksi_id'];
            if (! $categoryKeys->has($key)) {
                $plan['kategori_aktivitas'][] = $row;
                $categoryKeys->put($key, true);
            }
        }
        foreach ($source['laporan_bulanan_aktivitas'] as $row) {
            if (! isset($userMap[$row['user_id']])) return $this->missingUser('laporan_bulanan_aktivitas', $row['id']);
            $row['user_id'] = $userMap[$row['user_id']];
            $key = $row['user_id'] . '|' . $row['periode'];
            if (! $reportKeys->has($key)) {
                $plan['laporan_bulanan_aktivitas'][] = $row;
                $reportKeys->put($key, true);
            }
        }

        foreach ($requiredTables as $table) {
            $this->line(sprintf('%s: sumber %d, cocok/sudah ada %d, akan ditambah %d', $table, count($source[$table]), count($source[$table]) - count($plan[$table]), count($plan[$table])));
        }
        $this->line('Baris yang sudah ada dengan beberapa nilai berbeda (dipertahankan): ' . json_encode(array_filter($differentExisting)));
        $this->line('Rincian perbedaan: ' . json_encode($differentFields));
        $this->line('Foto DL tersedia untuk disalin: ' . count($photosToCopy) . '; foto DL tidak tersedia: ' . $missingPhotos . '.');
        $this->warn('Berkas lampiran aktivitas tidak terkandung di file SQL; referensinya akan dipertahankan.');
        if (! $this->option('apply')) {
            $this->info('Audit selesai. Gunakan --apply untuk impor tambahan setelah meninjau jumlah di atas.');
            return self::SUCCESS;
        }

        $backup = $this->backupDatabase();
        if ($backup === null) return self::FAILURE;
        $photoDirectory = storage_path('app/public/dinas_luar');
        if (! is_dir($photoDirectory) && ! mkdir($photoDirectory, 0755, true) && ! is_dir($photoDirectory)) {
            $this->error('Direktori foto DL tidak dapat dibuat. Database belum diubah.');
            return self::FAILURE;
        }
        $copiedPhotos = 0;
        foreach ($photosToCopy as $name => $sourcePhoto) {
            $targetPhoto = $photoDirectory . DIRECTORY_SEPARATOR . $name;
            if (is_file($targetPhoto)) continue;
            if (! copy($sourcePhoto, $targetPhoto)) {
                $this->error('Penyalinan foto DL gagal. Database belum diubah.');
                return self::FAILURE;
            }
            $copiedPhotos++;
        }
        try {
            DB::transaction(function () use ($plan) {
                foreach (['kategori_aktivitas', 'absensi', 'aktivitas', 'dinas_luar', 'laporan_bulanan_aktivitas'] as $table) {
                    DB::selectOne("SELECT setval(pg_get_serial_sequence('{$table}', 'id'), COALESCE((SELECT MAX(id) FROM {$table}), 1), EXISTS(SELECT 1 FROM {$table}))");
                }
                foreach ($plan['kategori_aktivitas'] as $row) {
                    unset($row['id']);
                    DB::table('kategori_aktivitas')->insert($row);
                }
                foreach ($plan['absensi'] as $row) {
                    unset($row['id']);
                    DB::table('absensi')->insert($row);
                }
                foreach ($plan['aktivitas'] as $row) {
                    unset($row['id']);
                    DB::table('aktivitas')->insert($row);
                }
                foreach ($plan['dinas_luar'] as $row) {
                    unset($row['id']);
                    DB::table('dinas_luar')->insert($row);
                }
                foreach ($plan['laporan_bulanan_aktivitas'] as $row) {
                    unset($row['id']);
                    DB::table('laporan_bulanan_aktivitas')->insert($row);
                }
            });
        } catch (\Throwable $e) {
            $this->error('Impor dibatalkan dan transaksi dikembalikan: ' . $e->getMessage());
            $this->line('Cadangan tetap tersedia: ' . $backup);
            return self::FAILURE;
        }
        $this->info('Impor tambahan selesai. Foto DL disalin: ' . $copiedPhotos . '. Cadangan: ' . $backup);
        return self::SUCCESS;
    }

    private function missingUser(string $table, string $id): int
    {
        $this->error("Referensi pengguna pada {$table} #{$id} tidak ditemukan; tidak ada data yang ditulis.");
        return self::FAILURE;
    }

    private function activityKey(array $row): string
    {
        return implode('|', [$row['user_id'], $row['no'] ?? '', $row['tanggal'], substr((string) $row['jam_mulai'], 0, 8), substr((string) $row['jam_selesai'], 0, 8), trim((string) $row['uraian'])]);
    }

    private function dlKey(array $row): string
    {
        return implode('|', [$row['user_id'], $this->normalizeDlType($row['tipe']), $row['waktu'] ?? '', trim((string) ($row['keterangan'] ?? ''))]);
    }

    private function normalizeDlType(string $type): string
    {
        return match (strtoupper(trim($type))) {
            'DL AWAL' => 'DL AWAL', 'DL AKHIR' => 'DL AKHIR', 'DL PENUH' => 'DL PENUH',
            'CUTI' => 'CUTI', 'SAKIT' => 'SAKIT', 'IZIN' => 'IZIN',
            default => throw new \RuntimeException('Tipe dinas luar lama tidak dikenal: ' . $type),
        };
    }

    private function backupDatabase(): ?string
    {
        $config = config('database.connections.pgsql');
        $directory = storage_path('app/backups');
        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            $this->error('Direktori cadangan tidak dapat dibuat.');
            return null;
        }
        $path = $directory . '/before_legacy_import_' . now()->format('Ymd_His') . '.dump';
        $process = new Process(['pg_dump', '--format=custom', '--no-owner', '--host=' . $config['host'], '--port=' . $config['port'], '--username=' . $config['username'], '--file=' . $path, $config['database']], null, ['PGPASSWORD' => $config['password']]);
        $process->setTimeout(300);
        $process->run();
        if (! $process->isSuccessful() || ! is_file($path) || filesize($path) === 0) {
            $this->error('Cadangan database gagal: ' . $process->getErrorOutput());
            return null;
        }
        return $path;
    }
}
