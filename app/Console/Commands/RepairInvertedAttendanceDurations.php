<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\User;
use App\Services\Attendance\AttendanceCalculationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RepairInvertedAttendanceDurations extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'attendance:repair-durations
                            {--dry-run : Tampilkan jumlah baris yang akan diperbaiki tanpa mengubah database}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Perbaiki durasi absensi terbalik (>= 12:00:00) dan status ALPA yang sudah memiliki scan hadir';

    /**
     * Execute the console command.
     */
    public function handle(AttendanceCalculationService $calculator): int
    {
        $isDryRun = (bool) $this->option('dry-run');

        $usersByPin = User::whereNotNull('pin')
            ->get(['pin', 'jam_masuk', 'jam_pulang'])
            ->keyBy(fn (User $u) => trim((string) $u->pin));

        $rows = Attendance::query()
            ->where(function ($q) {
                $q->where('terlambat', '>=', '12:00:00')
                    ->orWhere('pulang_cepat', '>=', '12:00:00')
                    ->orWhere('waktu_kompensasi', '>=', '12:00:00')
                    ->orWhere(function ($sub) {
                        $sub->whereIn('keterangan', ['ALPA', 'Belum Ada Data', 'DL DITOLAK'])
                            ->where(function ($scanQ) {
                                $scanQ->whereNotNull('absen_masuk')
                                    ->orWhereNotNull('absen_pulang');
                            });
                    });
            })
            ->orderBy('id')
            ->get();

        if ($rows->isEmpty()) {
            $this->info('Tidak ditemukan rekaman absensi bermasalah (durasi terbalik atau ALPA dengan scan).');

            return Command::SUCCESS;
        }

        $fixedLate = 0;
        $fixedEarly = 0;
        $fixedComp = 0;
        $fixedStatus = 0;
        $updatedRows = 0;

        $applyUpdates = function () use ($rows, $usersByPin, $calculator, $isDryRun, &$fixedLate, &$fixedEarly, &$fixedComp, &$fixedStatus, &$updatedRows): void {
            foreach ($rows as $att) {
                $user = $usersByPin->get(trim((string) $att->pin));
                $scheduledIn = $user?->jam_masuk ?: '07:30:00';
                $scheduledOut = $user?->jam_pulang ?: '16:00:00';
                $dirty = false;

                if ($att->absen_masuk && $att->terlambat !== null && $att->terlambat >= '12:00:00') {
                    $recalculated = $calculator->calculateLate($att->absen_masuk, $scheduledIn);
                    if ($recalculated !== null && $recalculated < '12:00:00' && $recalculated !== $att->terlambat) {
                        $att->terlambat = $recalculated;
                        $fixedLate++;
                        $dirty = true;
                    }
                }

                if ($att->absen_pulang && $att->pulang_cepat !== null && $att->pulang_cepat >= '12:00:00') {
                    $recalculated = $calculator->calculateEarlyLeave($att->absen_pulang, $scheduledOut);
                    if ($recalculated !== null && $recalculated < '12:00:00' && $recalculated !== $att->pulang_cepat) {
                        $att->pulang_cepat = $recalculated;
                        $fixedEarly++;
                        $dirty = true;
                    }
                }

                if ($att->absen_pulang && $att->waktu_kompensasi !== null && $att->waktu_kompensasi >= '12:00:00') {
                    $recalculated = $calculator->calculateCompensation($att->absen_pulang, $scheduledOut);
                    if ($recalculated !== null && $recalculated < '12:00:00' && $recalculated !== $att->waktu_kompensasi) {
                        $att->waktu_kompensasi = $recalculated;
                        $fixedComp++;
                        $dirty = true;
                    }
                }

                if (
                    in_array($att->keterangan, ['ALPA', 'Belum Ada Data', 'DL DITOLAK'], true)
                    && (! empty($att->absen_masuk) || ! empty($att->absen_pulang))
                ) {
                    $att->keterangan = 'WFO';
                    $fixedStatus++;
                    $dirty = true;
                }

                if ($dirty) {
                    $updatedRows++;
                    if (! $isDryRun) {
                        $att->save();
                    }
                }
            }
        };

        if ($isDryRun) {
            $applyUpdates();
            $this->info("[DRY-RUN] Total kandidat: {$rows->count()} baris | Akan diperbarui: {$updatedRows} baris (terlambat: {$fixedLate}, pulang_cepat: {$fixedEarly}, waktu_kompensasi: {$fixedComp}, status_wfo: {$fixedStatus}).");

            return Command::SUCCESS;
        }

        DB::transaction($applyUpdates);

        $this->info("Berhasil memperbarui {$updatedRows} baris absensi (terlambat: {$fixedLate}, pulang_cepat: {$fixedEarly}, waktu_kompensasi: {$fixedComp}, status_wfo: {$fixedStatus}).");

        return Command::SUCCESS;
    }
}
