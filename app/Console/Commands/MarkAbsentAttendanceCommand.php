<?php

namespace App\Console\Commands;

use App\Services\Attendance\AttendanceService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class MarkAbsentAttendanceCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'attendance:mark-absent 
                            {--date= : Tanggal spesifik untuk evaluasi (format YYYY-MM-DD)} 
                            {--force : Paksa eksekusi mengabaikan batas jam 17:00}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Tandai pegawai PJLP yang tidak absen masuk dan tidak mengajukan DL sampai jam 17:00 sebagai Tidak Hadir (ALPA)';

    public function handle(AttendanceService $attendanceService): int
    {
        $date = $this->option('date') ?: Carbon::today()->toDateString();
        $force = (bool) $this->option('force');

        $this->info("Mengevaluasi kehadiran pegawai untuk tanggal: {$date}...");
        $count = $attendanceService->evaluateCutoffAttendance($date, $force);

        $this->info("Selesai. Sebanyak {$count} pegawai ditandai sebagai Tidak Hadir (ALPA).");

        return Command::SUCCESS;
    }
}
