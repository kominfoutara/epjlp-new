<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

class AuditLegacyPostgres extends Command
{
    protected $signature = 'legacy:audit-postgres {--file=database/epjlp_old.sql}';
    protected $description = 'Audit baca-saja data dump MySQL lama terhadap PostgreSQL tanpa menulis data.';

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
        $process = new Process(['node', base_path('scripts/legacy-dump-rows.cjs'), $file]);
        $process->setTimeout(120);
        $process->run();
        if (! $process->isSuccessful()) {
            $this->error('Parser dump gagal: ' . $process->getErrorOutput());
            return self::FAILURE;
        }
        $rows = [];
        foreach (explode("\n", trim($process->getOutput())) as $line) {
            if (!$line) continue;
            $item = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            $rows[$item['table']][] = $item['row'];
        }

        $currentUsers = DB::table('users')->get()->keyBy('id');
        $usersByUsername = $currentUsers->keyBy('username');
        $userMap = [];
        $stats = [];
        foreach ($rows['user'] ?? [] as $old) {
            $existing = $usersByUsername->get($old['username']);
            if ($existing) {
                $userMap[$old['id']] = $existing->id;
                $stats['user']['matched'] = ($stats['user']['matched'] ?? 0) + 1;
                if ((string) ($existing->pin ?? '') !== (string) ($old['pin'] ?? '')) {
                    $stats['user']['pin_conflict'] = ($stats['user']['pin_conflict'] ?? 0) + 1;
                }
            } elseif ($currentUsers->has($old['id'])) {
                $stats['user']['id_conflict'] = ($stats['user']['id_conflict'] ?? 0) + 1;
            } else {
                $stats['user']['missing'] = ($stats['user']['missing'] ?? 0) + 1;
            }
        }

        foreach (['absensi', 'aktivitas', 'dinas_luar', 'kategori_aktivitas', 'laporan_bulanan_aktivitas'] as $table) {
            $existingById = DB::table($table)->get()->keyBy('id');
            $existingByKey = $table === 'absensi'
                ? DB::table($table)->get()->keyBy(fn ($r) => ($r->pin ?? '') . '|' . $r->tanggal)
                : ($table === 'kategori_aktivitas'
                    ? DB::table($table)->get()->keyBy(fn ($r) => $r->nama . '|' . $r->seksi_id)
                    : ($table === 'laporan_bulanan_aktivitas'
                        ? DB::table($table)->get()->keyBy(fn ($r) => $r->user_id . '|' . $r->periode)
                        : collect()));
            foreach ($rows[$table] ?? [] as $old) {
                $mappedUser = isset($old['user_id']) ? ($userMap[$old['user_id']] ?? null) : null;
                if (isset($old['user_id']) && !$mappedUser) {
                    $stats[$table]['user_unmapped'] = ($stats[$table]['user_unmapped'] ?? 0) + 1;
                    continue;
                }
                $key = match ($table) {
                    'absensi' => ($old['pin'] ?? '') . '|' . $old['tanggal'],
                    'kategori_aktivitas' => $old['nama'] . '|' . \App\Models\Seksi::idForName($old['seksi'] ?? null),
                    'laporan_bulanan_aktivitas' => $mappedUser . '|' . $old['periode'],
                    default => null,
                };
                $byKey = $key !== null ? $existingByKey->get($key) : null;
                $byId = $existingById->get($old['id']);
                if ($byKey) {
                    $stats[$table]['matched_key'] = ($stats[$table]['matched_key'] ?? 0) + 1;
                    if ($byId && $byId->id !== $byKey->id) {
                        $stats[$table]['id_conflict'] = ($stats[$table]['id_conflict'] ?? 0) + 1;
                    }
                    continue;
                }
                if ($byId) {
                    $same = $table === 'aktivitas'
                        ? $byId->user_id === $mappedUser && (string) $byId->tanggal === $old['tanggal'] && trim((string) $byId->uraian) === trim((string) $old['uraian'])
                        : ($table === 'dinas_luar'
                            ? $byId->user_id === $mappedUser && substr((string) $byId->waktu, 0, 10) === substr((string) $old['waktu'], 0, 10)
                            : false);
                    $field = $same ? 'matched_id' : 'id_conflict';
                    $stats[$table][$field] = ($stats[$table][$field] ?? 0) + 1;
                } else {
                    $stats[$table]['missing'] = ($stats[$table]['missing'] ?? 0) + 1;
                }
            }
        }
        foreach ($rows as $table => $items) {
            $this->line($table . ': source=' . count($items) . ', target=' . DB::table($table === 'user' ? 'users' : $table)->count() . ', audit=' . json_encode($stats[$table] ?? []));
        }
        return self::SUCCESS;
    }
}
