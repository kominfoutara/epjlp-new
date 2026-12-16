<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Services\Attendance\AttendanceCalculationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RecalculateAttendanceDurations extends Command
{
    protected $signature = 'attendance:recalculate-durations {--dry-run : Tampilkan jumlah data tanpa menyimpan perubahan}';

    protected $description = 'Hitung ulang keterlambatan, pulang cepat, dan kompensasi absensi';

    public function handle(AttendanceCalculationService $calculator): int
    {
        $updated = 0;
        $dryRun = (bool) $this->option('dry-run');

        DB::transaction(function () use ($calculator, $dryRun, &$updated): void {
            Attendance::with('user')
                ->whereNotNull('absen_masuk')
                ->chunkById(500, function ($attendances) use ($calculator, $dryRun, &$updated): void {
                    foreach ($attendances as $attendance) {
                        if (! $attendance->user) {
                            continue;
                        }

                        $jamMasuk = $attendance->user->jam_masuk ?: '07:30:00';
                        $jamPulang = $attendance->user->jam_pulang ?: '16:00:00';
                        $attendance->terlambat = $calculator->calculateLate((string) $attendance->absen_masuk, $jamMasuk);

                        if ($attendance->absen_pulang) {
                            $attendance->pulang_cepat = $calculator->calculateEarlyLeave((string) $attendance->absen_pulang, $jamPulang);
                            $attendance->waktu_kompensasi = $calculator->calculateCompensation((string) $attendance->absen_pulang, $jamPulang);
                        }

                        if (! $dryRun) {
                            $attendance->save();
                        }

                        $updated++;
                    }
                });
        });

        $this->info(($dryRun ? 'Akan memperbarui ' : 'Berhasil memperbarui ') . $updated . ' data absensi.');

        return self::SUCCESS;
    }
}
