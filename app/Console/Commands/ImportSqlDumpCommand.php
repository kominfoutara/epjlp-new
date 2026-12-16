<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\Seksi;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class ImportSqlDumpCommand extends Command
{
    protected $signature = 'epjlp:import-sql-dump {file} {--dry-run}';
    protected $description = 'Merge dump SQL MySQL legacy ke database PostgreSQL aplikasi.';

    public function handle(): int
    {
        $file = $this->argument('file');
        if (!is_file($file)) {
            $this->error("File tidak ditemukan: {$file}");
            return self::FAILURE;
        }
        $data = $this->readInserts(file_get_contents($file));
        foreach ($data as $table => $rows) {
            $this->line("{$table}: " . count($rows) . ' baris');
        }
        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        DB::transaction(function () use ($data): void {
            $this->users($data['user'] ?? []);
            $this->categories($data['kategori_aktivitas'] ?? []);
            foreach ($data['absensi'] ?? [] as $r) {
                $this->upsert('absensi', [
                    'id' => (int) $r['id'], 'pin' => $r['pin'] ?: null,
                    'tanggal' => $this->date($r['tanggal']), 'absen_masuk' => $r['absen_masuk'] ?: null,
                    'absen_pulang' => $r['absen_pulang'] ?: null, 'terlambat' => $r['terlambat'] ?: null,
                    'pulang_cepat' => $r['pulang_cepat'] ?: null, 'waktu_kompensasi' => $r['waktu_kompensasi'] ?: null,
                    'keterangan' => $this->attendance($r['keterangan'] ?? null),
                    'created_at' => $this->stamp($r['created_at'] ?? null), 'updated_at' => $this->stamp($r['updated_at'] ?? null),
                ]);
            }
            foreach ($data['aktivitas'] ?? [] as $r) {
                if (!$this->userExists($r['user_id'])) continue;
                $status = ($r['status_validasi'] ?? '') === 'Diterima' ? 'Disetujui' : ($r['status_validasi'] ?? 'Menunggu');
                $this->upsert('aktivitas', [
                    'id' => (int) $r['id'], 'user_id' => (int) $r['user_id'], 'no' => $r['no'] ?: null,
                    'tanggal' => $this->date($r['tanggal']), 'jam_mulai' => $r['jam_mulai'] ?: '00:00:00',
                    'jam_selesai' => $r['jam_selesai'] ?: '00:00:00', 'kategori' => $r['kategori'] ?: 'Aktivitas Harian',
                    'lokasi' => $r['lokasi'] ?: null, 'nama_unit' => $r['nama_unit'] ?: null,
                    'uraian' => $r['uraian'] ?: '-', 'lampiran' => $r['lampiran'] ?: null,
                    'status_validasi' => in_array($status, ['Disetujui', 'Ditolak'], true) ? $status : 'Menunggu',
                    'catatan' => $r['catatan'] ?: null, 'created_at' => $this->stamp($r['created_at'] ?? null),
                    'updated_at' => $this->stamp($r['updated_at'] ?? null),
                ]);
            }
            foreach ($data['dinas_luar'] ?? [] as $r) {
                if (!$this->userExists($r['user_id'])) continue;
                $type = strtoupper((string) ($r['tipe'] ?? 'DL PENUH'));
                $type = str_contains($type, 'AWAL') ? 'DL AWAL' : (str_contains($type, 'AKHIR') ? 'DL AKHIR' : 'DL PENUH');
                $status = ($r['status_verifikasi'] ?? '') === 'Disetujui' ? 'Disetujui' : (($r['status_verifikasi'] ?? '') === 'Ditolak' ? 'Ditolak' : 'Menunggu');
                $foto = ltrim((string) ($r['foto'] ?? ''), '/');
                $this->upsert('dinas_luar', [
                    'id' => (int) $r['id'], 'user_id' => (int) $r['user_id'], 'tipe' => $type,
                    'keterangan' => $r['keterangan'] ?: null, 'status_verifikasi' => $status,
                    'verified_by' => !empty($r['verified_by']) && $this->userExists($r['verified_by']) ? (int) $r['verified_by'] : null,
                    'verified_at' => $this->stamp($r['verified_at'] ?? null), 'latitude' => $r['latitude'] ?: null,
                    'longitude' => $r['longitude'] ?: null, 'alamat' => $r['alamat'] ?: null,
                    'foto' => $foto ? (str_starts_with($foto, 'dinas_luar/') ? $foto : 'dinas_luar/' . basename($foto)) : null,
                    'berkas_pdf' => null, 'waktu' => $this->stamp($r['waktu'] ?? null),
                    'created_at' => $this->stamp($r['created_at'] ?? null), 'updated_at' => $this->stamp($r['updated_at'] ?? null),
                ]);
            }
            foreach ($data['laporan_bulanan_aktivitas'] ?? [] as $r) {
                if (!$this->userExists($r['user_id'])) continue;
                $this->upsert('laporan_bulanan_aktivitas', [
                    'id' => (int) $r['id'], 'user_id' => (int) $r['user_id'], 'periode' => $r['periode'],
                    'analisa_kesimpulan' => $r['analisa_kesimpulan'] ?: null, 'rekomendasi' => $r['rekomendasi'] ?: null,
                    'created_at' => $this->stamp($r['created_at'] ?? null), 'updated_at' => $this->stamp($r['updated_at'] ?? null),
                ]);
            }
            foreach (['users', 'kategori_aktivitas', 'absensi', 'aktivitas', 'dinas_luar', 'laporan_bulanan_aktivitas'] as $table) {
                DB::statement("SELECT setval(pg_get_serial_sequence('{$table}', 'id'), GREATEST(COALESCE((SELECT MAX(id) FROM {$table}), 1), 1), true)");
            }
        });
        $this->info('Migrasi selesai; data aplikasi tidak dihapus.');
        return self::SUCCESS;
    }

    private function users(array $rows): void
    {
        foreach ($rows as $r) {
            $username = trim((string) ($r['username'] ?? ''));
            if ($username === '') continue;
            $seksiId = Seksi::idForName($r['seksi'] ?? null);
            if (!empty($r['seksi']) && !$seksiId) {
                throw new \RuntimeException("Seksi pengguna impor tidak ditemukan pada master: {$username}");
            }
            $data = [
                'name' => $r['nama_lengkap'] ?: $username, 'nama_lengkap' => $r['nama_lengkap'] ?: $username,
                'nik' => $r['nik'] ?: null, 'no_wa' => $r['no_wa'] ?: null, 'email' => $r['email'] ?: null,
                'jenis_kelamin' => $r['jenis_kelamin'] ?: null, 'tanggal_lahir' => $this->date($r['tanggal_lahir'] ?? null),
                'tempat_lahir' => $r['tempat_lahir'] ?: null, 'mulai_bekerja' => $this->date($r['mulai_bekerja'] ?? null),
                'pendidikan_terakhir' => $r['pendidikan_terakhir'] ?: null, 'nama_instansi' => $r['nama_instansi'] ?: null,
                'status_pernikahan' => $r['status_pernikahan'] ?: null,
                'seksi_id' => $seksiId,
                'posisi_pekerjaan' => $r['posisi_pekerjaan'] ?: null, 'jam_masuk' => $this->workTime($r['jam_masuk'] ?? null, '07:30:00'),
                'jam_pulang' => $this->workTime($r['jam_pulang'] ?? null, '16:00:00'), 'foto' => $r['foto'] ?: null,
                'role' => in_array($r['role'] ?? null, ['Superadmin', 'Kasudin', 'Kasi', 'PJLP', 'Temporary'], true) ? $r['role'] : 'PJLP',
                'status_user' => in_array($r['status_user'] ?? null, ['Aktif', 'Menunggu', 'Suspend'], true) ? $r['status_user'] : 'Aktif',
                'no_registrasi' => $r['no_registrasi'] ?: null, 'pin' => $r['pin'] ?: null, 'jabatan' => $r['jabatan'] ?: null,
                'nrk' => $r['nrk'] ?: null, 'created_at' => $this->stamp($r['created_at'] ?? null) ?: now(),
                'updated_at' => $this->stamp($r['updated_at'] ?? null) ?: now(),
            ];
            if (Schema::hasColumn('users', 'seksi')) {
                $data['seksi'] = $seksiId ? Seksi::withTrashed()->find($seksiId)->nama : null;
            }
            $existing = DB::table('users')->where('username', $username)->first();
            if ($existing) {
                DB::table('users')->where('id', $existing->id)->update($data);
            } else {
                DB::table('users')->insert($data + ['id' => (int) $r['id'], 'username' => $username, 'password' => $r['password'] ?: Hash::make('password')]);
            }
        }
    }

    private function categories(array $rows): void
    {
        foreach ($rows as $r) {
            if (empty($r['nama'])) continue;
            $seksiId = Seksi::idForName($r['seksi'] ?? null);
            if (!$seksiId) {
                throw new \RuntimeException("Seksi kategori impor tidak ditemukan pada master: {$r['nama']}");
            }
            $categoryData = ['created_at' => $this->stamp($r['created_at'] ?? null) ?: now(), 'updated_at' => $this->stamp($r['updated_at'] ?? null) ?: now()];
            if (Schema::hasColumn('kategori_aktivitas', 'seksi')) {
                $categoryData['seksi'] = Seksi::withTrashed()->find($seksiId)->nama;
            }
            DB::table('kategori_aktivitas')->updateOrInsert(
                ['nama' => $r['nama'], 'seksi_id' => $seksiId],
                $categoryData
            );
        }
    }

    private function upsert(string $table, array $data): void
    {
        DB::table($table)->updateOrInsert(['id' => $data['id']], $data);
    }

    private function userExists(mixed $id): bool
    {
        return DB::table('users')->where('id', (int) $id)->exists();
    }

    private function date(?string $value): ?string
    {
        return !$value || str_starts_with($value, '0000-00-00') ? null : $value;
    }

    private function stamp(?string $value): ?string
    {
        return $this->date($value);
    }

    private function workTime(?string $value, string $fallback): string
    {
        return !$value || in_array($value, ['00:00:07', '00:00:16'], true) ? $fallback : $value;
    }

    private function attendance(?string $value): ?string
    {
        $valid = ['WFO', 'IZIN AWAL', 'IZIN AKHIR', 'IZIN PENUH', 'SAKIT', 'CUTI', 'ALPA', 'DL AWAL', 'DL AKHIR', 'DL PENUH', 'WFH', 'DL DITOLAK'];
        return $value && in_array($value, $valid, true) ? $value : null;
    }

    private function readInserts(string $sql): array
    {
        $out = [];
        preg_match_all('/INSERT INTO \x60([^\x60]+)\x60\s*\(([^)]*)\)\s*VALUES\s*/s', $sql, $m, PREG_OFFSET_CAPTURE);
        foreach ($m[0] as $i => $header) {
            $table = $m[1][$i][0];
            $columns = array_map(fn ($c) => trim($c, " \x60\r\n\t"), explode(',', $m[2][$i][0]));
            $start = $header[1] + strlen($header[0]);
            $end = $this->statementEnd($sql, $start);
            foreach ($this->tuples(substr($sql, $start, $end - $start)) as $fields) {
                if (count($fields) === count($columns)) $out[$table][] = array_combine($columns, $fields);
            }
        }
        return $out;
    }

    private function statementEnd(string $sql, int $start): int
    {
        $quoted = false; $escaped = false;
        for ($i = $start, $n = strlen($sql); $i < $n; $i++) {
            $c = $sql[$i];
            if ($quoted && $c === '\\' && !$escaped) { $escaped = true; continue; }
            if ($c === "'" && !$escaped) $quoted = !$quoted;
            if ($c === ';' && !$quoted) return $i;
            $escaped = false;
        }
        return strlen($sql);
    }

    private function tuples(string $values): array
    {
        $out = []; $n = strlen($values);
        for ($i = 0; $i < $n; $i++) {
            if ($values[$i] !== '(') continue;
            $fields = []; $field = ''; $quoted = false; $escaped = false;
            for ($i++; $i < $n; $i++) {
                $c = $values[$i];
                if ($quoted && $c === '\\' && !$escaped) { $escaped = true; $field .= $c; continue; }
                if ($c === "'" && !$escaped) { $quoted = !$quoted; $field .= $c; }
                elseif ($c === ',' && !$quoted) { $fields[] = $this->value($field); $field = ''; }
                elseif ($c === ')' && !$quoted) { $fields[] = $this->value($field); $out[] = $fields; break; }
                else $field .= $c;
                $escaped = false;
            }
        }
        return $out;
    }

    private function value(string $value): mixed
    {
        $value = trim($value);
        if (strcasecmp($value, 'NULL') === 0) return null;
        if (strlen($value) >= 2 && $value[0] === "'" && $value[-1] === "'") {
            return strtr(substr($value, 1, -1), ["\\0" => "\0", "\\n" => "\n", "\\r" => "\r", "\\Z" => "\x1a", "\\'" => "'", '\\"' => '"', "\\\\" => "\\"]);
        }
        return $value;
    }
}
