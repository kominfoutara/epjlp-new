<?php

namespace App\Services\Attendance;

use App\Models\Attendance;
use App\Models\Activity;
use App\Models\DinasLuar;
use App\Models\User;
use App\Services\Fingerprint\FingerprintSoapService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AttendanceService
{
    private array $monthlyCalculationCache = [];
    private array $monthlyBatch = [];

    public function __construct(
        protected FingerprintSoapService $soapService,
        protected AttendanceCalculationService $calculator,
        protected NationalHolidayService $nationalHolidays
    ) {}

    /**
     * Sinkronisasi data log mesin ke tabel absensi lokal dengan filter bulan dan tahun opsional.
     */
    public function syncFromMachine(?string $ip = null, ?string $bulan = null, ?string $tahun = null): array
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(180);

        try {
            $rawLogs = $this->soapService->fetchAttendanceLogs($ip);
        } catch (\Exception $e) {
            Log::error('Sinkronisasi absensi error saat mengambil data dari mesin: ' . $e->getMessage());

            return [
                'success' => false,
                'count' => 0,
                'message' => 'Gagal terhubung ke mesin fingerprint: ' . $e->getMessage(),
            ];
        }

        if (empty($rawLogs)) {
            $lastErr = $this->soapService->getLastError();
            if ($lastErr) {
                return [
                    'success' => false,
                    'count' => 0,
                    'message' => $lastErr,
                ];
            }

            return [
                'success' => true,
                'count' => 0,
                'message' => 'Tidak ada data log baru dari mesin fingerprint.',
            ];
        }

        // Normalisasi filter Bulan & Tahun (Mendukung nama bulan dan angka)
        $monthMap = [
            'januari' => '01', 'februari' => '02', 'maret' => '03', 'april' => '04',
            'mei' => '05', 'juni' => '06', 'juli' => '07', 'agustus' => '08',
            'september' => '09', 'oktober' => '10', 'november' => '11', 'desember' => '12',
            'jan' => '01', 'feb' => '02', 'mar' => '03', 'apr' => '04',
            'may' => '05', 'jun' => '06', 'jul' => '07', 'aug' => '08',
            'sep' => '09', 'oct' => '10', 'nov' => '11', 'dec' => '12',
        ];

        $filterMonth = null;
        if (!empty($bulan) && $bulan !== 'all' && $bulan !== 'semua') {
            $lowerBulan = strtolower(trim((string) $bulan));
            if (isset($monthMap[$lowerBulan])) {
                $filterMonth = $monthMap[$lowerBulan];
            } elseif (is_numeric($bulan)) {
                $intMonth = (int) $bulan;
                if ($intMonth >= 1 && $intMonth <= 12) {
                    $filterMonth = str_pad((string) $intMonth, 2, '0', STR_PAD_LEFT);
                }
            }
        }

        $filterYear = null;
        if (!empty($tahun) && $tahun !== 'all' && $tahun !== 'semua') {
            if (is_numeric($tahun)) {
                $filterYear = (string) (int) $tahun;
            }
        }

        // Ambil mapping PIN user PJLP
        $validPjlpUsers = User::pjlp()->whereNotNull('pin')->get()->keyBy(function ($u) {
            return trim((string) $u->pin);
        });

        // Grouping berdasarkan PIN dan Tanggal dengan klasifikasi jam masuk & pulang
        $groupedLogs = [];
        foreach ($rawLogs as $log) {
            $pin = trim((string) $log['pin']);
            if (! isset($validPjlpUsers[$pin])) {
                continue; // Lewati PIN yang bukan PJLP terdaftar
            }

            $timestamp = strtotime($log['datetime']);
            if ($timestamp === false) {
                continue;
            }

            $logYear = date('Y', $timestamp);
            $logMonth = date('m', $timestamp);

            // Filter berdasarkan Tahun jika ditentukan
            if ($filterYear !== null && $logYear !== $filterYear) {
                continue;
            }

            // Filter berdasarkan Bulan jika ditentukan
            if ($filterMonth !== null && $logMonth !== $filterMonth) {
                continue;
            }

            $date = date('Y-m-d', $timestamp);
            $time = date('H:i:s', $timestamp);
            $key = $pin . '_' . $date;

            if (! isset($groupedLogs[$key])) {
                $groupedLogs[$key] = [
                    'pin' => $pin,
                    'tanggal' => $date,
                    'masuk' => null,
                    'pulang' => null,
                ];
            }

            // Standar ZKTeco/Solution: klasifikasi jam masuk & pulang (diadopsi dari epjlp-main)
            $rawStatus = strtolower(trim((string) ($log['status'] ?? '')));
            $isExplicitExit = in_array($rawStatus, ['1', '2', '5', 'out', 'keluar'], true);
            $isExplicitEntry = in_array($rawStatus, ['0', 'in', 'masuk'], true);

            if ($isExplicitExit && $time >= '10:00:00') {
                if ($groupedLogs[$key]['pulang'] === null || $time > $groupedLogs[$key]['pulang']) {
                    $groupedLogs[$key]['pulang'] = $time;
                }
            } elseif ($isExplicitEntry && $time < '14:00:00') {
                if ($groupedLogs[$key]['masuk'] === null || $time < $groupedLogs[$key]['masuk']) {
                    $groupedLogs[$key]['masuk'] = $time;
                }
            } elseif ($time < '12:00:00') {
                if ($groupedLogs[$key]['masuk'] === null || $time < $groupedLogs[$key]['masuk']) {
                    $groupedLogs[$key]['masuk'] = $time;
                }
            } else {
                if ($groupedLogs[$key]['pulang'] === null || $time > $groupedLogs[$key]['pulang']) {
                    $groupedLogs[$key]['pulang'] = $time;
                }
            }
        }

        $monthNames = [
            '01' => 'Januari', '02' => 'Februari', '03' => 'Maret',
            '04' => 'April', '05' => 'Mei', '06' => 'Juni',
            '07' => 'Juli', '08' => 'Agustus', '09' => 'September',
            '10' => 'Oktober', '11' => 'November', '12' => 'Desember',
        ];

        $periodLabel = 'seluruh periode';
        if ($filterMonth !== null && $filterYear !== null) {
            $namaBulan = $monthNames[$filterMonth] ?? $filterMonth;
            $periodLabel = "periode {$namaBulan} {$filterYear}";
        } elseif ($filterMonth !== null) {
            $namaBulan = $monthNames[$filterMonth] ?? $filterMonth;
            $periodLabel = "periode bulan {$namaBulan}";
        } elseif ($filterYear !== null) {
            $periodLabel = "periode tahun {$filterYear}";
        }

        if (empty($groupedLogs)) {
            return [
                'success' => true,
                'count' => 0,
                'message' => "Tidak ada rekaman log presensi dari mesin untuk {$periodLabel}. (Catatan: mesin fingerprint kantor menyimpan data dari 15 Desember 2025 s/d November 2026).",
            ];
        }

        $processedCount = 0;

        DB::beginTransaction();
        try {
            $pins = array_unique(array_column($groupedLogs, 'pin'));
            $dates = array_unique(array_column($groupedLogs, 'tanggal'));

            $existingMap = Attendance::whereIn('pin', $pins)
                ->whereIn('tanggal', $dates)
                ->get()
                ->keyBy(function ($a) {
                    $tgl = $a->tanggal instanceof \Carbon\CarbonInterface
                        ? $a->tanggal->format('Y-m-d')
                        : substr((string) $a->tanggal, 0, 10);
                    return trim((string) $a->pin) . '_' . $tgl;
                });

            foreach ($groupedLogs as $record) {
                $pin = trim((string) $record['pin']);
                $date = substr((string) $record['tanggal'], 0, 10);
                $firstScan = $record['masuk'];
                $lastScan = $record['pulang'];

                $user = $validPjlpUsers[$pin];
                $scheduledIn = $user->jam_masuk ?: '07:30:00';
                $scheduledOut = $user->jam_pulang ?: '16:00:00';

                $compositeKey = $pin . '_' . $date;
                $attendance = $existingMap->get($compositeKey) ?? Attendance::firstOrNew([
                    'pin' => $pin,
                    'tanggal' => $date,
                ]);

                // Tentukan absen masuk & pulang
                if ($firstScan && (! $attendance->absen_masuk || $firstScan < $attendance->absen_masuk)) {
                    $attendance->absen_masuk = $firstScan;
                }

                if ($lastScan && (! $attendance->absen_pulang || $lastScan > $attendance->absen_pulang)) {
                    $attendance->absen_pulang = $lastScan;
                }

                // Kalkulasi keterlambatan & pulang cepat jika hadir
                if ($attendance->absen_masuk) {
                    $attendance->terlambat = $this->calculator->calculateLate($attendance->absen_masuk, $scheduledIn);
                }

                if ($attendance->absen_pulang) {
                    $attendance->pulang_cepat = $this->calculator->calculateEarlyLeave($attendance->absen_pulang, $scheduledOut);
                    $attendance->waktu_kompensasi = $this->calculator->calculateCompensation($attendance->absen_pulang, $scheduledOut);
                }

                if (empty($attendance->keterangan) || in_array($attendance->keterangan, ['ALPA', 'Belum Ada Data', 'DL DITOLAK'], true)) {
                    $attendance->keterangan = 'WFO';
                }

                $attendance->save();
                $processedCount++;
            }

            DB::commit();

            return [
                'success' => true,
                'count' => $processedCount,
                'message' => "Berhasil memproses {$processedCount} rekaman absensi untuk {$periodLabel}.",
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Sinkronisasi absensi error: ' . $e->getMessage());

            return [
                'success' => false,
                'count' => 0,
                'message' => 'Gagal menyimpan data absensi: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Hitung rekap bulanan untuk seorang user atau seluruh seksi.
     */
    public function getMonthlyRecap(string $monthYear, ?int $userId = null, ?string $seksi = null): Collection
    {
        $holidayDates = $this->nationalHolidays->forYearOrPull((int) substr($monthYear, 0, 4))['dates'] ?? [];
        $query = User::pjlp()->active()->with('seksiData');

        if ($userId) {
            $query->where('id', $userId);
        }

        if ($seksi) {
            $query->seksi($seksi);
        }

        $users = $query->get();
        if ($users->isEmpty()) return collect();

        $start = Carbon::createFromFormat('!Y-m', $monthYear)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $ids = $users->pluck('id');
        $pins = $users->pluck('pin')->filter()->unique();
        $attendances = $pins->isEmpty() ? collect() : Attendance::whereIn('pin', $pins)
            ->whereBetween('tanggal', [$start->toDateString(), $end->toDateString()])->get()->groupBy('pin');
        $requests = DinasLuar::whereIn('user_id', $ids)
            ->overlapsDates($start->toDateString(), $end->toDateString())
            ->whereIn('status_verifikasi', ['Disetujui', 'Menunggu'])
            ->orderByRaw("CASE WHEN status_verifikasi = 'Disetujui' THEN 0 ELSE 1 END")
            ->get()->groupBy('user_id');
        $activities = $holidayDates === [] ? collect() : Activity::whereIn('user_id', $ids)
            ->whereBetween('tanggal', [$start->toDateString(), $end->toDateString()])
            ->whereIn('status_validasi', ['Disetujui', 'Diterima'])
            ->whereNotNull('kategori_aktivitas_id')
            ->get(['user_id', 'tanggal', 'jam_mulai', 'jam_selesai'])->groupBy('user_id');
        $this->monthlyBatch[$monthYear] = compact('ids', 'attendances', 'requests', 'activities');

        return $users->map(function ($user) use ($holidayDates, $monthYear, $attendances) {
            $records = $attendances->get($user->pin, collect())
                ->reject(fn ($attendance) => isset($holidayDates[$attendance->tanggal->toDateString()]));
            $days = collect($this->getMonthlyCalculation($monthYear, $user)['days'])->reject(fn ($day) => $day['is_holiday']);

            return [
                'user_id' => $user->id,
                'nama_lengkap' => $user->nama_lengkap,
                'pin' => $user->pin,
                'seksi' => $user->seksi,
                'posisi' => $user->posisi_pekerjaan,
                'total_hadir' => $days->filter(fn ($day) => $day['status_code'] === 'WFO' && ($day['scan_in'] || $day['scan_out']))->count(),
                'total_dl' => $days->filter(fn ($day) => in_array($day['status_code'], ['DL AWAL', 'DL AKHIR', 'DL PENUH'], true))->count(),
                'total_sakit' => $days->where('status_code', 'SAKIT')->count(),
                'total_cuti' => $days->where('status_code', 'CUTI')->count(),
                'total_izin' => $days->filter(fn ($day) => str_starts_with($day['status_code'] ?? '', 'IZIN') && !str_ends_with($day['status_code'], ' (Menunggu)'))->count(),
                'total_alpa' => $days->filter(fn ($day) => $day['is_missing'])->count(),
                'records' => $records,
            ];
        });
    }

    /** Perhitungan harian dibatasi sampai hari ini agar tanggal mendatang tidak menjadi alpa. */
    public function getMonthlyCalculation(string $monthYear, User $user): array
    {
        $cacheKey = $monthYear . ':' . $user->id;
        if (isset($this->monthlyCalculationCache[$cacheKey])) {
            return $this->monthlyCalculationCache[$cacheKey];
        }
        $start = Carbon::createFromFormat('!Y-m', $monthYear)->startOfMonth();
        $end = $start->copy()->endOfMonth()->min(Carbon::today());
        $batch = $this->monthlyBatch[$monthYear] ?? null;
        if ($batch && ! $batch['ids']->contains($user->id)) $batch = null;
        $records = $batch
            ? $batch['attendances']->get($user->pin, collect())->filter(fn ($a) => $a->tanggal->toDateString() <= $end->toDateString())->keyBy(fn ($a) => $a->tanggal->toDateString())
            : ($user->pin ? Attendance::where('pin', $user->pin)->whereBetween('tanggal', [$start->toDateString(), $end->toDateString()])->get()->keyBy(fn ($a) => $a->tanggal->toDateString()) : collect());
        $requests = $batch ? $batch['requests']->get($user->id, collect()) : DinasLuar::where('user_id', $user->id)
            ->overlapsDates($start->toDateString(), $end->toDateString())
            ->whereIn('status_verifikasi', ['Disetujui', 'Menunggu'])
            ->orderByRaw("CASE WHEN status_verifikasi = 'Disetujui' THEN 0 ELSE 1 END")
            ->get();
        $requestsByDate = [];
        foreach ($requests as $request) {
            for ($date = $request->waktu->copy()->startOfDay(), $last = ($request->tanggal_selesai ?? $request->waktu)->copy()->startOfDay(); $date->lte($last) && $date->lte($end); $date->addDay()) {
                if ($date->gte($start)) $requestsByDate[$date->toDateString()][] = $request;
            }
        }
        $requests = collect($requestsByDate)->map(fn ($items) => collect($items));
        $holidayDates = $this->nationalHolidays->forYearOrPull($start->year)['dates'] ?? [];
        $approvedHolidayActivities = $holidayDates === [] ? collect() : ($batch ? $batch['activities']->get($user->id, collect()) : Activity::where('user_id', $user->id)
            ->whereBetween('tanggal', [$start->toDateString(), $end->toDateString()])
            ->whereIn('status_validasi', ['Disetujui', 'Diterima'])
            ->whereNotNull('kategori_aktivitas_id')
            ->get(['tanggal', 'jam_mulai', 'jam_selesai']))
            ->groupBy(fn ($activity) => $activity->tanggal->toDateString());
        $days = [];
        $totals = ['work_days' => 0, 'complete' => 0, 'incomplete' => 0, 'missing' => 0, 'holidays' => 0, 'late' => 0, 'early' => 0, 'compensation' => 0, 'compensation_used' => 0, 'compensation_balance' => 0, 'time_deduction' => 0, 'absence_deduction' => 0, 'total_deduction' => 0, 'scheduled_seconds' => 0];
        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $attendance = $records->get($day->toDateString());
            $nationalHoliday = $holidayDates[$day->toDateString()] ?? null;
            $holiday = $day->isWeekend() || $nationalHoliday !== null;
            $in = $user->jam_masuk ?: '07:30:00';
            $out = $user->jam_pulang ?: '16:00:00';
            $scheduled = max(0, strtotime($out) - strtotime($in));
            $dayRequests = $requests->get($day->toDateString());
            $approvedRequest = $dayRequests?->firstWhere('status_verifikasi', 'Disetujui');
            $pendingRequest = $dayRequests?->firstWhere('status_verifikasi', 'Menunggu');
            $hasScan = (bool) ($attendance?->absen_masuk || $attendance?->absen_pulang);
            $status = $attendance?->keterangan;
            if ($approvedRequest) {
                $status = $approvedRequest->tipe;
            } elseif ($hasScan && (!$status || in_array($status, ['ALPA', 'Belum Ada Data', 'DL DITOLAK'], true))) {
                $status = 'WFO';
            } elseif (!$hasScan && $pendingRequest && (!$status || in_array($status, ['WFO', 'ALPA', 'Belum Ada Data', 'DL DITOLAK'], true))) {
                $status = $pendingRequest->tipe . ' (Menunggu)';
            }
            $excused = in_array($status, ['DL AWAL', 'DL AKHIR', 'DL PENUH', 'SAKIT', 'CUTI', 'IZIN', 'IZIN AWAL', 'IZIN AKHIR', 'IZIN PENUH', 'WFH'], true)
                || ($pendingRequest && str_ends_with($status ?? '', ' (Menunggu)'));
            // Hitung dari scan asli agar nilai durasi lama yang salah tidak ikut ke rekap.
            $late = $holiday || $excused || !$attendance?->absen_masuk ? 0 : $this->durationSeconds($this->calculator->calculateLate($attendance->absen_masuk, $in));
            $early = $holiday || $excused || !$attendance?->absen_pulang ? 0 : $this->durationSeconds($this->calculator->calculateEarlyLeave($attendance->absen_pulang, $out));
            $compensation = $holiday || $excused || !$attendance?->absen_masuk || !$attendance?->absen_pulang ? 0 : $this->durationSeconds($this->calculator->calculateCompensation($attendance->absen_pulang, $out));
            if ($nationalHoliday !== null) {
                $hasCompleteScan = $attendance?->absen_masuk && $attendance?->absen_pulang;
                $approvedDl = $approvedRequest && in_array($approvedRequest->tipe, ['DL AWAL', 'DL AKHIR', 'DL PENUH'], true);
                if ($hasCompleteScan) {
                    $compensation = min(8 * 3600, max(0, strtotime($attendance->absen_pulang) - strtotime($attendance->absen_masuk)));
                } elseif ($approvedDl) {
                    $compensation = 8 * 3600;
                } elseif ($approvedRequest) {
                    $compensation = 0;
                } else {
                    $compensation = $this->approvedActivitySeconds($approvedHolidayActivities->get($day->toDateString(), collect()));
                }
            }
            $missing = !$holiday && !$excused && !$hasScan;
            $incomplete = !$holiday && !$excused && !$missing && (!$attendance?->absen_masuk || !$attendance?->absen_pulang);
            $absence = $missing ? $scheduled : 0;
            $totals['holidays'] += (int) $holiday;
            $totals['work_days'] += (int) !$holiday;
            $totals['complete'] += (int) (!$holiday && !$excused && !$missing && !$incomplete);
            $totals['incomplete'] += (int) $incomplete;
            $totals['missing'] += (int) $missing;
            foreach (['late' => $late, 'early' => $early, 'compensation' => $compensation, 'absence_deduction' => $absence] as $key => $seconds) $totals[$key] += $seconds;
            if (!$holiday) $totals['scheduled_seconds'] += $scheduled;
            $days[] = ['date' => $day->toDateString(), 'schedule' => "$in - $out", 'scan_in' => $attendance?->absen_masuk, 'scan_out' => $attendance?->absen_pulang, 'status' => $nationalHoliday ?: ($holiday ? 'Hari Libur Akhir Pekan' : ($status ?: ($missing ? 'Belum ada data absensi' : 'WFO'))), 'status_code' => $status, 'is_holiday' => $holiday, 'is_missing' => $missing, 'late' => $this->formatDuration($late), 'early' => $this->formatDuration($early), 'compensation' => $this->formatDuration($compensation), 'compensation_used' => '00:00:00', 'compensation_balance' => '00:00:00', 'time_deduction' => '00:00:00', 'absence_deduction' => $this->formatDuration($absence)];
        }
        // Saldo direset tiap bulan, lalu seluruh lembur periode ini dialokasikan ke
        // keterlambatan periode yang sama, termasuk keterlambatan sebelum tanggal lembur.
        $balance = $totals['compensation'];
        foreach ($days as &$daily) {
            $late = $this->durationSeconds($daily['late']);
            $early = $this->durationSeconds($daily['early']);
            $used = min($balance, $late);
            $balance -= $used;
            $timeDeduction = $late - $used + $early;
            $daily['compensation_used'] = $this->formatDuration($used);
            $daily['compensation_balance'] = $this->formatDuration($balance);
            $daily['time_deduction'] = $this->formatDuration($timeDeduction);
            $totals['compensation_used'] += $used;
            $totals['time_deduction'] += $timeDeduction;
        }
        unset($daily);
        $totals['compensation_balance'] = $balance;
        $totals['total_deduction'] = $totals['time_deduction'] + $totals['absence_deduction'];
        $totals['day_equivalent'] = $totals['scheduled_seconds'] ? round($totals['total_deduction'] / $totals['scheduled_seconds'], 4) : 0;
        return $this->monthlyCalculationCache[$cacheKey] = ['totals' => $totals, 'days' => $days];
    }

    /** Gabungkan rentang aktivitas yang beririsan agar menit kerja tidak dihitung dua kali. */
    private function approvedActivitySeconds(Collection $activities): int
    {
        $intervals = [];
        foreach ($activities as $activity) {
            $start = strtotime((string) $activity->jam_mulai);
            $end = strtotime((string) $activity->jam_selesai);
            if ($start === false || $end === false || $end <= $start) continue;
            $intervals[] = [$start, $end];
        }
        usort($intervals, fn ($a, $b) => $a[0] <=> $b[0]);
        $seconds = 0;
        $currentEnd = 0;
        foreach ($intervals as [$start, $end]) {
            $seconds += max(0, $end - max($start, $currentEnd));
            $currentEnd = max($currentEnd, $end);
        }
        return min(8 * 3600, $seconds);
    }

    private function durationSeconds(?string $duration): int
    {
        if (!$duration || !preg_match('/^(\d{1,3}):(\d{2}):(\d{2})$/', $duration, $parts)) return 0;
        return (int) $parts[1] * 3600 + (int) $parts[2] * 60 + (int) $parts[3];
    }

    public function formatDuration(int $seconds): string
    {
        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }

    public function getCalculator(): AttendanceCalculationService
    {
        return $this->calculator;
    }

    /**
     * Evaluasi batas waktu kehadiran (Cutoff Jam 5 Sore / 17:00 WIB).
     * Jika pegawai tidak melakukan absensi masuk melalui fingerprint/presensi atau mengajukan DL sampai jam 17:00,
     * maka absensi dianggap Tidak Hadir (ALPA).
     */
    public function evaluateCutoffAttendance(?string $date = null, bool $force = false): int
    {
        $targetDate = $date ?: Carbon::today()->toDateString();
        $carbonDate = Carbon::parse($targetDate);

        // Jangan proses hari Sabtu & Minggu (hari libur) kecuali dipaksa
        if (!$force && ($carbonDate->isWeekend() || $this->nationalHolidays->isHoliday($carbonDate))) {
            return 0;
        }

        $today = Carbon::today()->toDateString();
        $isToday = ($targetDate === $today);
        $nowHour = (int) Carbon::now()->format('H');

        // Untuk hari ini: sebelum jam 17:00 pegawai masih berkesempatan absen masuk atau mengajukan DL
        if (!$force && $isToday && $nowHour < 17) {
            return 0;
        }

        $pjlpUsers = User::pjlp()->active()->whereNotNull('pin')->get(['id', 'pin']);
        if ($pjlpUsers->isEmpty()) {
            return 0;
        }

        $attendances = Attendance::whereIn('pin', $pjlpUsers->pluck('pin'))
            ->where('tanggal', $targetDate)
            ->get()
            ->keyBy('pin');
        $dlUserIds = \App\Models\DinasLuar::whereIn('user_id', $pjlpUsers->pluck('id'))
            ->coversDate($targetDate)
            ->whereIn('status_verifikasi', ['Menunggu', 'Disetujui'])
            ->distinct()
            ->pluck('user_id')
            ->flip();
        $markedCount = 0;

        foreach ($pjlpUsers as $user) {
            $attendance = $attendances->get($user->pin);

            // 1. Jika sudah ada absen masuk (fingerprint atau presensi mandiri), user hadir
            if ($attendance && (!empty($attendance->absen_masuk) || !empty($attendance->absen_pulang))) {
                continue;
            }

            // 2. Jika sudah ada status kehadiran resmi (WFO, SAKIT, IZIN, CUTI, DL)
            if ($attendance && in_array($attendance->keterangan, [
                'WFO', 'DL AWAL', 'DL AKHIR', 'DL PENUH', 'SAKIT', 'CUTI', 'IZIN', 'IZIN AWAL', 'IZIN AKHIR', 'IZIN PENUH', 'WFH'
            ])) {
                continue;
            }

            // 3. Cek apakah ada permohonan Dinas Luar (termasuk SAKIT & IZIN) yang diajukan untuk tanggal ini
            // Status yang membebaskan dari ALPA adalah 'Menunggu' atau 'Disetujui'
            if ($dlUserIds->has($user->id)) {
                continue;
            }

            // 4. Pegawai tidak absen masuk dan tidak mengajukan DL sampai jam 5 sore -> Dianggap Tidak Hadir (ALPA)
            if (!$attendance) {
                $attendance = new Attendance([
                    'pin' => $user->pin,
                    'tanggal' => $targetDate,
                ]);
            }

            if ($attendance->keterangan !== 'ALPA') {
                $attendance->absen_masuk = null;
                $attendance->absen_pulang = null;
                $attendance->keterangan = 'ALPA';
                $attendance->save();
                $markedCount++;
            }
        }

        return $markedCount;
    }

    /**
     * Pastikan data presensi hari ini dievaluasi.
     */
    public function ensureTodayAttendance(?Collection $users = null): void
    {
        $this->evaluateCutoffAttendance();
    }

    /**
     * Dapatkan statistik ringkasan kehadiran realtime untuk tanggal tertentu.
     */
    public function getRealtimeStats(string $date, ?string $seksi = null): array
    {
        $usersQuery = User::pjlp()->active();
        if ($seksi) {
            $usersQuery->seksi($seksi);
        }
        $users = $usersQuery->with('seksiData')->get(['id', 'pin', 'seksi_id']);
        $totalPjlp = $users->count();
        $pins = $users->pluck('pin')->filter()->values();
        $userIds = $users->pluck('id')->values();

        // Absensi harian (pada tanggal spesifik $date)
        $attendances = Attendance::whereIn('pin', $pins)->where('tanggal', $date)->get()->keyBy('pin');
        $dinasLuars = \App\Models\DinasLuar::whereIn('user_id', $userIds)
            ->coversDate($date)
            ->where('status_verifikasi', 'Disetujui')
            ->latest('waktu')
            ->get()
            ->groupBy('user_id');

        $hadirMasuk = 0;
        $hadirPulang = 0;
        $sedangBekerja = 0;
        $terlambat = 0;
        $sakitHariIni = 0;
        $izinHariIni = 0;
        $cutiHariIni = 0;
        $totalDl = 0;
        $dlAwal = 0;
        $dlAkhir = 0;
        $dlPenuh = 0;

        foreach ($users as $u) {
            $att = $attendances->get($u->pin);
            $dl = $dinasLuars->get($u->id)?->first();

            $isMasuk = !empty($att?->absen_masuk);
            $isPulang = !empty($att?->absen_pulang);

            if ($isMasuk) {
                $hadirMasuk++;
                if (!$isPulang) {
                    $sedangBekerja++;
                }
            }
            if ($isPulang) {
                $hadirPulang++;
            }
            if ($isMasuk && !empty($att?->terlambat) && $att->terlambat !== '00:00:00') {
                $terlambat++;
            }

            // Status Kehadiran Hari Ini (Sakit, Izin, Cuti, DL)
            if ($isMasuk || $isPulang) {
                continue;
            }
            $ket = $dl?->tipe ?? ($att?->keterangan ?? '');

            if ($ket === 'SAKIT') {
                $sakitHariIni++;
            } elseif (str_starts_with($ket, 'IZIN')) {
                $izinHariIni++;
            } elseif ($ket === 'CUTI') {
                $cutiHariIni++;
            } elseif (in_array($ket, ['DL AWAL', 'DL AKHIR', 'DL PENUH'], true)) {
                $totalDl++;
                if ($ket === 'DL AWAL') $dlAwal++;
                elseif ($ket === 'DL AKHIR') $dlAkhir++;
                else $dlPenuh++;
            }
        }

        $cutiSakitIzinHariIni = $sakitHariIni + $izinHariIni + $cutiHariIni;
        $belumHadir = max(0, $totalPjlp - $hadirMasuk - $totalDl - $cutiSakitIzinHariIni);

        return [
            'total_pjlp' => $totalPjlp,
            'hadir_masuk' => $hadirMasuk,
            'hadir_pulang' => $hadirPulang,
            'sedang_bekerja' => $sedangBekerja,
            'terlambat' => $terlambat,
            'belum_hadir' => $belumHadir,
            'total_sakit' => $sakitHariIni,
            'total_izin' => $izinHariIni,
            'total_cuti' => $cutiHariIni,
            'sakit' => $sakitHariIni,
            'izin' => $izinHariIni,
            'cuti' => $cutiHariIni,
            'sakit_hari_ini' => $sakitHariIni,
            'izin_hari_ini' => $izinHariIni,
            'cuti_hari_ini' => $cutiHariIni,
            'cuti_sakit_izin' => $cutiSakitIzinHariIni,
            'total_dl' => $totalDl,
            'dl_awal' => $dlAwal,
            'dl_akhir' => $dlAkhir,
            'dl_penuh' => $dlPenuh,
        ];
    }
}

