<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Attendance;
use App\Models\DinasLuar;
use App\Models\Seksi;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $today = Carbon::today()->toDateString();
        $currentMonth = Carbon::now()->format('Y-m');

        // Evaluasi kehadiran (cutoff jam 5 sore untuk absensi/DL)
        app(\App\Services\Attendance\AttendanceService::class)->evaluateCutoffAttendance();

        if ($user->isSuperadmin()) {
            return $this->dashboardSuperadmin($user, $today, $currentMonth);
        }

        if ($user->isPjlp()) {
            return $this->dashboardPjlp($user, $request, $today, $currentMonth);
        }

        return $this->dashboardAdmin($user, $today, $currentMonth);
    }

    protected function dashboardPjlp(User $user, Request $request, string $today, string $currentMonth): Response
    {
        $year = (int) $request->input('tahun', Carbon::now()->year);
        // Jika parameter bulan ada (bisa 'all' atau '1'..'12'). Jika belum di-filter, default ke bulan berjalan saat ini.
        $hasMonthParam = $request->has('bulan');
        $month = $hasMonthParam ? $request->input('bulan') : (string) Carbon::now()->month;

        // Absensi hari ini
        $todayAttendance = Attendance::where('pin', $user->pin)
            ->where('tanggal', $today)
            ->first();

        // Rekap absensi sesuai filter periode
        $attendanceQuery = Attendance::where('pin', $user->pin)
            ->whereBetween('tanggal', ["{$year}-01-01", "{$year}-12-31"]);

        if ($month && $month !== 'all') {
            $mFormatted = sprintf('%02d', (int) $month);
            $attendanceQuery->whereMonth('tanggal', (int) $mFormatted);
        }
        $monthlyAttendances = $attendanceQuery->get(['keterangan']);

        $attendanceStats = [
            'total_hadir' => $monthlyAttendances->where('keterangan', 'WFO')->count(),
            'total_dl' => $monthlyAttendances->filter(fn($a) => str_starts_with($a->keterangan ?? '', 'DL'))->count(),
            'total_sakit' => $monthlyAttendances->where('keterangan', 'SAKIT')->count(),
            'total_cuti' => $monthlyAttendances->where('keterangan', 'CUTI')->count(),
            'total_izin' => $monthlyAttendances->filter(fn($a) => str_starts_with($a->keterangan ?? '', 'IZIN'))->count(),
            'total_alpa' => $monthlyAttendances->where('keterangan', 'ALPA')->count(),
        ];

        // Base Query Aktivitas Tahunan untuk PJLP ini (agregasi langsung di SQL tanpa hydrasi ribuan model)
        $yearAggRows = Activity::where('user_id', $user->id)
            ->whereBetween('tanggal', ["{$year}-01-01", "{$year}-12-31"])
            ->toBase()
            ->selectRaw('DATE(tanggal) as tanggal_day, status_validasi, COUNT(*) as total')
            ->groupByRaw('DATE(tanggal), status_validasi')
            ->get();

        $monthlyBuckets = [];
        for ($m = 1; $m <= 12; $m++) {
            $monthlyBuckets[$m] = ['total' => 0, 'disetujui' => 0, 'menunggu' => 0, 'ditolak' => 0];
        }
        foreach ($yearAggRows as $row) {
            $m = (int) substr((string) $row->tanggal_day, 5, 2);
            if ($m < 1 || $m > 12) continue;
            $cnt = (int) $row->total;
            $monthlyBuckets[$m]['total'] += $cnt;
            if (in_array($row->status_validasi, ['Disetujui', 'Diterima'], true)) {
                $monthlyBuckets[$m]['disetujui'] += $cnt;
            } elseif ($row->status_validasi === 'Menunggu') {
                $monthlyBuckets[$m]['menunggu'] += $cnt;
            } elseif ($row->status_validasi === 'Ditolak') {
                $monthlyBuckets[$m]['ditolak'] += $cnt;
            }
        }

        // Data 12 bulan untuk perbandingan atau distribusi diagram batang
        $monthLabels = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $monthFullNames = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

        $pjlpMonthlyStats = [];
        for ($m = 1; $m <= 12; $m++) {
            $b = $monthlyBuckets[$m];
            $pjlpMonthlyStats[] = [
                'bulan' => $m,
                'label' => $monthLabels[$m - 1],
                'nama' => $monthFullNames[$m - 1],
                'total' => $b['total'],
                'disetujui' => $b['disetujui'],
                'menunggu' => $b['menunggu'],
                'ditolak' => $b['ditolak'],
            ];
        }

        // Filter aktivitas sesuai pilihan bulan
        if ($month && $month !== 'all') {
            $mInt = (int) $month;
            $b = $monthlyBuckets[$mInt] ?? ['total' => 0, 'disetujui' => 0, 'menunggu' => 0, 'ditolak' => 0];
            $totalActs = $b['total'];
            $disetujuiActs = $b['disetujui'];
            $menungguActs = $b['menunggu'];
            $ditolakActs = $b['ditolak'];
            $monthName = $monthFullNames[$mInt - 1] ?? 'Bulan ' . $month;
            $currentMonthLabel = "{$monthName} {$year}";
        } else {
            $totalActs = array_sum(array_column($monthlyBuckets, 'total'));
            $disetujuiActs = array_sum(array_column($monthlyBuckets, 'disetujui'));
            $menungguActs = array_sum(array_column($monthlyBuckets, 'menunggu'));
            $ditolakActs = array_sum(array_column($monthlyBuckets, 'ditolak'));
            $currentMonthLabel = "Tahun {$year} (Semua Bulan)";
        }

        $activityStats = [
            'total' => $totalActs,
            'disetujui' => $disetujuiActs,
            'menunggu' => $menungguActs,
            'ditolak' => $ditolakActs,
            'persen_disetujui' => $totalActs > 0 ? round(($disetujuiActs / $totalActs) * 100, 1) : 0,
            'persen_menunggu' => $totalActs > 0 ? round(($menungguActs / $totalActs) * 100, 1) : 0,
            'persen_ditolak' => $totalActs > 0 ? round(($ditolakActs / $totalActs) * 100, 1) : 0,
        ];

        // Aktivitas terbaru
        $recentActivities = Activity::where('user_id', $user->id)
            ->orderBy('tanggal', 'desc')
            ->orderBy('jam_mulai', 'desc')
            ->limit(5)
            ->get();

        // Riwayat DL terbaru
        $recentDinasLuar = DinasLuar::where('user_id', $user->id)
            ->orderBy('waktu', 'desc')
            ->limit(5)
            ->get();

        // Hitung pengajuan Dinas Luar berstatus Menunggu untuk PJLP ini
        $pendingDinasLuarCount = DinasLuar::where('user_id', $user->id)->menunggu()->count();
        $totalDinasLuarUser = DinasLuar::where('user_id', $user->id)->count();

        // Available years
        $dbYears = Activity::where('user_id', $user->id)
            ->selectRaw('DISTINCT EXTRACT(YEAR FROM tanggal) AS year')
            ->pluck('year')->map(fn ($value) => (int) $value)->all();

        $currentYr = Carbon::now()->year;
        $availableYears = collect(array_merge([$currentYr - 2, $currentYr - 1, $currentYr, $currentYr + 1], $dbYears))
            ->unique()
            ->sort()
            ->values()
            ->all();

        return Inertia::render('Dashboard', [
            'role' => 'PJLP',
            'todayAttendance' => $todayAttendance,
            'attendanceStats' => $attendanceStats,
            'activityStats' => $activityStats,
            'pjlpMonthlyStats' => $pjlpMonthlyStats,
            'recentActivities' => $recentActivities,
            'recentDinasLuar' => $recentDinasLuar,
            'pendingDinasLuarCount' => $pendingDinasLuarCount,
            'totalDinasLuarUser' => $totalDinasLuarUser,
            'currentMonthLabel' => $currentMonthLabel,
            'filters' => [
                'tahun' => (int) $year,
                'bulan' => (string) $month,
            ],
            'availableYears' => $availableYears,
        ]);
    }

    protected function dashboardAdmin(User $user, string $today, string $currentMonth): Response
    {
        $year = (int) request('tahun', Carbon::now()->year);
        $month = request('bulan'); // 'all', '1'..'12', or null
        $status = request('status'); // 'all', 'Menunggu', 'Disetujui', 'Ditolak', or null
        $selectedUserId = request('user_id');
        $selectedCategory = request('kategori');
        $selectedSeksi = request('seksi');
        $search = request('search');

        $isKasi = $user->isKasi();
        $isKasudin = $user->isKasudin();
        $pjlpQuery = User::pjlp()->active();

        if ($isKasi && $user->seksi) {
            $pjlpQuery->seksi($user->seksi);
        } elseif ($selectedSeksi && $selectedSeksi !== 'all') {
            $cleanSeksi = trim(preg_replace('/^(seksi|subbagian)\s+/i', '', $selectedSeksi));
            $pjlpQuery->where('seksi', 'like', "%{$cleanSeksi}%");
        }

        $pjlpUsers = $pjlpQuery->get(['id', 'pin', 'nama_lengkap', 'seksi', 'posisi_pekerjaan']);
        $totalPjlp = $pjlpUsers->count();
        $pjlpUserIds = $pjlpUsers->pluck('id')->values();

        $allSeksi = Seksi::where('is_active', true)
            ->where('nama', '!=', 'Pimpinan')
            ->orderBy('id')
            ->get();

        // 1. Absensi Hari Ini untuk Seluruh PJLP (per Seksi & Realtime)
        $todayPjlpPool = ! $isKasi && (! $selectedSeksi || $selectedSeksi === 'all')
            ? $pjlpUsers
            : User::pjlp()->active()->get(['id', 'pin', 'nama_lengkap', 'seksi', 'posisi_pekerjaan']);
        if ($isKasi && $user->seksi) {
            $cleanKasiSeksi = trim(preg_replace('/^(seksi|subbagian)\s+/i', '', $user->seksi));
            $todayPjlpPool = $todayPjlpPool->filter(function ($u) use ($cleanKasiSeksi) {
                return stripos($u->seksi, $cleanKasiSeksi) !== false;
            });
        }

        $todayPins = $todayPjlpPool->pluck('pin')->filter()->values();
        $todayUserIds = $todayPjlpPool->pluck('id')->values();

        $todayAttendances = Attendance::whereIn('pin', $todayPins)
            ->where('tanggal', $today)
            ->get(['pin', 'keterangan', 'absen_masuk', 'absen_pulang'])
            ->keyBy('pin');

        $todayDl = DinasLuar::whereIn('user_id', $todayUserIds)
            ->coversDate($today)
            ->whereIn('status_verifikasi', ['Disetujui', 'Menunggu'])
            ->latest('waktu')
            ->get(['user_id', 'tipe', 'status_verifikasi', 'waktu'])
            ->groupBy('user_id');

        $todayList = $todayPjlpPool->map(function ($u) use ($todayAttendances, $todayDl) {
            $att = $todayAttendances->get($u->pin);
            $userDl = $todayDl->get($u->id)?->first();

            $ket = 'BELUM HADIR';
            if ($att?->absen_masuk) {
                $ket = 'WFO';
            } elseif ($att?->keterangan && !in_array($att->keterangan, ['Belum Ada Data', 'WFO'])) {
                $ket = $att->keterangan;
            } elseif ($userDl) {
                if ($userDl->status_verifikasi === 'Menunggu') {
                    $ket = $userDl->tipe . ' (Menunggu)';
                } else {
                    $ket = $userDl->tipe;
                }
            } elseif ($att) {
                $ket = $att->keterangan ?? 'WFO';
            }

            return [
                'id' => $u->id,
                'nama_lengkap' => $u->nama_lengkap,
                'posisi' => $u->posisi_pekerjaan,
                'seksi' => $u->seksi,
                'pin' => $u->pin,
                'status' => $ket,
                'masuk' => $att ? ($att->absen_masuk ?? '--:--:--') : '--:--:--',
                'pulang' => $att ? ($att->absen_pulang ?? '--:--:--') : '--:--:--',
            ];
        });

        // Rekap Presensi Realtime per Seksi (WFO, DL, Sakit, Izin, Cuti, Belum Hadir)
        $isWfo = fn($status) => $status === 'WFO';
        $isDl = fn($status) => str_starts_with($status, 'DL');
        $isSakit = fn($status) => str_starts_with($status, 'SAKIT');
        $isIzin = fn($status) => str_starts_with($status, 'IZIN');
        $isCuti = fn($status) => str_starts_with($status, 'CUTI');
        $isBelumHadir = fn($status) => $status === 'BELUM HADIR' || $status === 'ALPA';

        $bySeksiPresensi = $allSeksi->map(function ($s) use ($todayList, $isWfo, $isDl, $isSakit, $isIzin, $isCuti, $isBelumHadir) {
            $rawSeksi = $s->nama;
            $cleanSeksi = trim(preg_replace('/^(seksi|subbagian)\s+/i', '', $rawSeksi));
            $normSeksi = User::normalizeSeksi($rawSeksi);

            $members = $todayList->filter(function ($item) use ($rawSeksi, $cleanSeksi, $normSeksi) {
                $userS = $item['seksi'] ?? '';
                return $userS === $rawSeksi
                    || $userS === $cleanSeksi
                    || $userS === 'Seksi ' . $cleanSeksi
                    || $userS === $normSeksi
                    || (stripos($userS, $cleanSeksi) !== false);
            });

            $total = $members->count();
            $wfo = $members->filter(fn($item) => $isWfo($item['status']))->count();
            $dl = $members->filter(fn($item) => $isDl($item['status']))->count();
            $sakit = $members->filter(fn($item) => $isSakit($item['status']))->count();
            $izin = $members->filter(fn($item) => $isIzin($item['status']))->count();
            $cuti = $members->filter(fn($item) => $isCuti($item['status']))->count();
            $cutiSakit = $sakit + $izin + $cuti;
            $belumHadir = $members->filter(fn($item) => $isBelumHadir($item['status']))->count();
            $hadirCount = $wfo + $dl;
            $persenHadir = $total > 0 ? round(($hadirCount / $total) * 100, 1) : 0;

            return [
                'id' => $s->id,
                'nama' => $s->nama,
                'seksi' => $s->nama,
                'kode' => $s->kode,
                'deskripsi' => $s->deskripsi,
                'total_pjlp' => $total,
                'wfo' => $wfo,
                'dl' => $dl,
                'sakit' => $sakit,
                'izin' => $izin,
                'cuti' => $cuti,
                'cuti_sakit' => $cutiSakit,
                'belum_hadir' => $belumHadir,
                'hadir_count' => $hadirCount,
                'persen_hadir' => $persenHadir,
                'list' => $members->values(),
            ];
        });

        if ($isKasi && $user->seksi) {
            $cleanKasiSeksi = trim(preg_replace('/^(seksi|subbagian)\s+/i', '', $user->seksi));
            $bySeksiPresensi = $bySeksiPresensi->filter(function ($item) use ($cleanKasiSeksi) {
                return stripos($item['nama'], $cleanKasiSeksi) !== false;
            });
        }

        $todayStats = [
            'total_pjlp' => $todayList->count(),
            'total_hadir' => $todayList->filter(fn($item) => $isWfo($item['status']))->count(),
            'total_dl' => $todayList->filter(fn($item) => $isDl($item['status']))->count(),
            'total_sakit' => $todayList->filter(fn($item) => $isSakit($item['status']))->count(),
            'total_izin' => $todayList->filter(fn($item) => $isIzin($item['status']))->count(),
            'total_cuti' => $todayList->filter(fn($item) => $isCuti($item['status']))->count(),
            'total_cuti_sakit' => $todayList->filter(fn($item) => $isSakit($item['status']) || $isIzin($item['status']) || $isCuti($item['status']))->count(),
            'total_belum_hadir' => $todayList->filter(fn($item) => $isBelumHadir($item['status']))->count(),
            'by_seksi' => $bySeksiPresensi->values(),
            'list' => $todayList->values(),
        ];

        // 2. Base Query Aktivitas Tahunan dalam Seksi
        $baseActivitiesQuery = Activity::whereIn('user_id', $pjlpUserIds)
            ->whereBetween('tanggal', ["{$year}-01-01", "{$year}-12-31"]);

        if ($selectedUserId) {
            $baseActivitiesQuery->where('user_id', $selectedUserId);
        }
        if ($selectedCategory && $selectedCategory !== 'all') {
            $baseActivitiesQuery->where('kategori', $selectedCategory);
        }

        // Statistik Bulanan (1..12) untuk Chart (agregasi di SQL tanpa hydrasi ribuan model Eloquent)
        $yearAggRows = (clone $baseActivitiesQuery)
            ->toBase()
            ->selectRaw('DATE(tanggal) as tanggal_day, status_validasi, COUNT(*) as total')
            ->groupByRaw('DATE(tanggal), status_validasi')
            ->get();

        $monthlyBuckets = [];
        for ($m = 1; $m <= 12; $m++) {
            $monthlyBuckets[$m] = ['total' => 0, 'diterima' => 0, 'menunggu' => 0, 'ditolak' => 0];
        }
        foreach ($yearAggRows as $row) {
            $m = (int) substr((string) $row->tanggal_day, 5, 2);
            if ($m < 1 || $m > 12) continue;
            $cnt = (int) $row->total;
            $monthlyBuckets[$m]['total'] += $cnt;
            if (in_array($row->status_validasi, ['Disetujui', 'Diterima'], true)) {
                $monthlyBuckets[$m]['diterima'] += $cnt;
            } elseif ($row->status_validasi === 'Menunggu') {
                $monthlyBuckets[$m]['menunggu'] += $cnt;
            } elseif ($row->status_validasi === 'Ditolak') {
                $monthlyBuckets[$m]['ditolak'] += $cnt;
            }
        }

        $monthLabels = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $monthFullNames = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

        $monthlyStats = [];
        for ($m = 1; $m <= 12; $m++) {
            $b = $monthlyBuckets[$m];
            $monthlyStats[] = [
                'bulan' => $m,
                'label' => $monthLabels[$m - 1],
                'nama' => $monthFullNames[$m - 1],
                'total' => $b['total'],
                'diterima' => $b['diterima'],
                'menunggu' => $b['menunggu'],
                'ditolak' => $b['ditolak'],
            ];
        }

        // Highlight insight teks
        $highestMonth = collect($monthlyStats)->sortByDesc('total')->first();
        $secondMonth = collect($monthlyStats)->sortByDesc('total')->skip(1)->first();
        $insightText = $highestMonth && $highestMonth['total'] > 0
            ? "Puncak volume pelaporan tertinggi tercatat pada bulan {$highestMonth['nama']} ({$highestMonth['total']})" . ($secondMonth && $secondMonth['total'] > 0 ? " dan {$secondMonth['nama']} ({$secondMonth['total']})." : ".")
            : "Data pelaporan aktivitas tersinkronisasi dengan target KAK.";

        // KPI Keseluruhan (Tergantung filter bulan jika ada)
        if ($month && $month !== 'all') {
            $b = $monthlyBuckets[(int) $month] ?? ['total' => 0, 'diterima' => 0, 'menunggu' => 0, 'ditolak' => 0];
            $totalKpi = $b['total'];
            $diterimaKpi = $b['diterima'];
            $menungguKpi = $b['menunggu'];
            $ditolakKpi = $b['ditolak'];
        } else {
            $totalKpi = array_sum(array_column($monthlyBuckets, 'total'));
            $diterimaKpi = array_sum(array_column($monthlyBuckets, 'diterima'));
            $menungguKpi = array_sum(array_column($monthlyBuckets, 'menunggu'));
            $ditolakKpi = array_sum(array_column($monthlyBuckets, 'ditolak'));
        }

        $kpiStats = [
            'total' => $totalKpi,
            'diterima' => $diterimaKpi,
            'menunggu' => $menungguKpi,
            'ditolak' => $ditolakKpi,
            'persen_diterima' => $totalKpi > 0 ? round(($diterimaKpi / $totalKpi) * 100, 1) : 0,
            'persen_menunggu' => $totalKpi > 0 ? round(($menungguKpi / $totalKpi) * 100, 1) : 0,
            'persen_ditolak' => $totalKpi > 0 ? round(($ditolakKpi / $totalKpi) * 100, 1) : 0,
            'target_tahunan' => 4460,
            'persen_target' => min(100, round(($totalKpi / max(1, 4460)) * 100, 1)),
            'insight_text' => $insightText,
        ];

        // 2b. Detail Status Aktivitas per Seksi (Khusus untuk Kasudin sebagai pimpinan pemantau seluruh seksi)
        $periodStart = ($month && $month !== 'all')
            ? Carbon::create($year, (int) $month, 1)->startOfMonth()->toDateString()
            : "{$year}-01-01";
        $periodEnd = ($month && $month !== 'all')
            ? Carbon::create($year, (int) $month, 1)->endOfMonth()->toDateString()
            : "{$year}-12-31";

        $seksiActivityStats = [];
        if ($isKasudin) {
            $seksiAggRows = Activity::join('users', 'aktivitas.user_id', '=', 'users.id')
                ->whereBetween('aktivitas.tanggal', [$periodStart, $periodEnd])
                ->toBase()
                ->selectRaw('users.seksi, aktivitas.status_validasi, COUNT(*) as total')
                ->groupBy('users.seksi', 'aktivitas.status_validasi')
                ->get();

            $seksiActivityStats = $allSeksi->map(function ($s) use ($seksiAggRows, $todayPjlpPool) {
                $rawSeksi = $s->nama;
                $cleanSeksi = trim(preg_replace('/^(seksi|subbagian)\s+/i', '', $rawSeksi));
                $normSeksi = User::normalizeSeksi($rawSeksi);

                $total = 0;
                $menunggu = 0;
                $disetujui = 0;
                $ditolak = 0;

                foreach ($seksiAggRows as $item) {
                    $userS = $item->seksi ?? '';
                    $isMatch = $userS === $rawSeksi
                        || $userS === $cleanSeksi
                        || $userS === 'Seksi ' . $cleanSeksi
                        || $userS === $normSeksi
                        || (stripos($userS, $cleanSeksi) !== false);

                    if (! $isMatch) continue;

                    $cnt = (int) $item->total;
                    $total += $cnt;
                    if ($item->status_validasi === 'Menunggu') {
                        $menunggu += $cnt;
                    } elseif (in_array($item->status_validasi, ['Disetujui', 'Diterima'], true)) {
                        $disetujui += $cnt;
                    } elseif ($item->status_validasi === 'Ditolak') {
                        $ditolak += $cnt;
                    }
                }

                $pjlpCount = $todayPjlpPool->filter(function ($pjlp) use ($rawSeksi, $cleanSeksi, $normSeksi) {
                    $seksi = $pjlp->seksi ?? '';
                    return $seksi === $rawSeksi
                        || $seksi === $cleanSeksi
                        || $seksi === 'Seksi ' . $cleanSeksi
                        || $seksi === $normSeksi
                        || stripos($seksi, $cleanSeksi) !== false;
                })->count();

                return [
                    'id' => $s->id,
                    'nama' => $s->nama,
                    'seksi' => $s->nama,
                    'kode' => $s->kode,
                    'deskripsi' => $s->deskripsi,
                    'pjlp_count' => $pjlpCount,
                    'menunggu' => $menunggu,
                    'disetujui' => $disetujui,
                    'ditolak' => $ditolak,
                    'total' => $total,
                    'persen_disetujui' => $total > 0 ? round(($disetujui / $total) * 100, 1) : 0,
                ];
            })->values();
        }

        // 3. Work Queue Tabel Aktivitas
        $tableQuery = Activity::with(['user:id,nama_lengkap,seksi,posisi_pekerjaan,pin'])
            ->whereIn('user_id', $pjlpUserIds)
            ->whereBetween('tanggal', [$periodStart, $periodEnd]);
        if ($status && $status !== 'all') {
            $tableQuery->whereIn('status_validasi', in_array($status, ['Diterima', 'Disetujui'], true) ? ['Diterima', 'Disetujui'] : [$status]);
        }
        if ($selectedSeksi && $selectedSeksi !== 'all') {
            $cleanSeksi = trim(preg_replace('/^(seksi|subbagian)\s+/i', '', $selectedSeksi));
            $tableQuery->whereHas('user', function ($qu) use ($cleanSeksi) {
                $qu->where('seksi', 'like', "%{$cleanSeksi}%");
            });
        }
        if ($selectedUserId) {
            $tableQuery->where('user_id', $selectedUserId);
        }
        if ($selectedCategory && $selectedCategory !== 'all') {
            $tableQuery->where('kategori', $selectedCategory);
        }
        if ($search) {
            $tableQuery->where(function ($q) use ($search) {
                $q->where('uraian', 'like', "%{$search}%")
                  ->orWhere('kategori', 'like', "%{$search}%")
                  ->orWhere('lokasi', 'like', "%{$search}%")
                  ->orWhere('no', 'like', "%{$search}%")
                  ->orWhereHas('user', function ($qu) use ($search) {
                      $qu->where('nama_lengkap', 'like', "%{$search}%")
                         ->orWhere('pin', 'like', "%{$search}%");
                  });
            });
        }

        $activities = $tableQuery->orderBy('tanggal', 'desc')
            ->orderBy('jam_mulai', 'desc')
            ->paginate(10)
            ->onEachSide(1)
            ->withQueryString();

        // 4. Pending Dinas Luar
        $pendingDinasLuar = DinasLuar::with('user:id,nama_lengkap,seksi,posisi_pekerjaan')
            ->whereIn('user_id', $pjlpUserIds)
            ->where('status_verifikasi', 'Menunggu')
            ->orderBy('waktu', 'desc')
            ->limit(10)
            ->get();

        if ($isKasi && $user->seksi) {
            $cleanKasiSeksi = trim(preg_replace('/^(seksi|subbagian)\s+/i', '', $user->seksi));
            $masterCategories = \App\Models\ActivityCategory::where(function ($q) use ($user, $cleanKasiSeksi) {
                $q->where('seksi', $user->seksi)
                  ->orWhere('seksi', $cleanKasiSeksi)
                  ->orWhere('seksi', 'Seksi ' . $cleanKasiSeksi)
                  ->orWhere('seksi', 'Seksi ' . strtoupper($cleanKasiSeksi))
                  ->orWhere('seksi', 'like', '%' . $cleanKasiSeksi . '%');
            })->pluck('nama')->toArray();
        } else {
            $masterCategories = \App\Models\ActivityCategory::pluck('nama')->toArray();
        }

        $usedCategories = Activity::whereIn('user_id', $pjlpUserIds)
            ->whereNotNull('kategori')
            ->distinct()
            ->pluck('kategori')
            ->toArray();

        $categories = collect(array_merge($masterCategories, $usedCategories))
            ->filter()
            ->unique()
            ->sort()
            ->values();

        // Data Analitik Dashboard (agregasi SQL GROUP BY agar tidak memuat ribuan model Eloquent ke PHP)
        $trendQuery = Activity::join('users', 'aktivitas.user_id', '=', 'users.id')
            ->whereIn('aktivitas.user_id', $pjlpUserIds)
            ->whereBetween('aktivitas.tanggal', [$periodStart, $periodEnd]);

        if ($selectedUserId) {
            $trendQuery->where('aktivitas.user_id', $selectedUserId);
        }

        $trendAggRows = $trendQuery->toBase()
            ->selectRaw('users.seksi, aktivitas.kategori, aktivitas.status_validasi, COUNT(*) as total')
            ->groupBy('users.seksi', 'aktivitas.kategori', 'aktivitas.status_validasi')
            ->get();

        $totalTrendActivities = 0;
        $catCounts = [];
        $vDisetujui = 0;
        $vDitolak = 0;
        $vMenunggu = 0;

        foreach ($trendAggRows as $act) {
            $cnt = (int) $act->total;
            $totalTrendActivities += $cnt;

            $k = trim($act->kategori ?? '');
            if ($k === '') $k = 'Tanpa Kategori';
            $catCounts[$k] = ($catCounts[$k] ?? 0) + $cnt;

            if (in_array($act->status_validasi, ['Disetujui', 'Diterima'], true)) {
                $vDisetujui += $cnt;
            } elseif ($act->status_validasi === 'Ditolak') {
                $vDitolak += $cnt;
            } elseif ($act->status_validasi === 'Menunggu') {
                $vMenunggu += $cnt;
            }
        }
        arsort($catCounts);

        $categoryDistribution = [];
        $topCategories = [];
        $cRank = 1;
        foreach ($catCounts as $cName => $cCount) {
            $pct = $totalTrendActivities > 0 ? round(($cCount / $totalTrendActivities) * 100, 1) : 0;
            $catItem = [
                'rank' => $cRank,
                'nama' => $cName,
                'total' => $cCount,
                'persentase' => $pct,
            ];
            $categoryDistribution[] = $catItem;
            if ($cRank <= 5) {
                $topCategories[] = $catItem;
            }
            $cRank++;
        }

        // 2. Status Validasi (Card 3)
        $vLainnya = max(0, $totalTrendActivities - ($vDisetujui + $vDitolak + $vMenunggu));

        $validationStats = [
            'total' => $totalTrendActivities,
            'disetujui' => $vDisetujui,
            'persen_disetujui' => $totalTrendActivities > 0 ? round(($vDisetujui / $totalTrendActivities) * 100, 1) : 0,
            'ditolak' => $vDitolak,
            'persen_ditolak' => $totalTrendActivities > 0 ? round(($vDitolak / $totalTrendActivities) * 100, 1) : 0,
            'menunggu' => $vMenunggu,
            'persen_menunggu' => $totalTrendActivities > 0 ? round(($vMenunggu / $totalTrendActivities) * 100, 1) : 0,
            'lainnya' => $vLainnya,
            'persen_lainnya' => $totalTrendActivities > 0 ? round(($vLainnya / $totalTrendActivities) * 100, 1) : 0,
        ];

        // 3. Top 5 Seksi (Card 5)
        $allKnownSeksi = ['KIP', 'Astik', 'ID', 'Pimpinan', 'Tata Usaha'];
        $dbSeksiNames = $allSeksi->pluck('nama')->toArray();
        $mergedSeksiNames = collect(array_merge($allKnownSeksi, $dbSeksiNames))->unique()->values();

        $seksiCounts = [];
        foreach ($mergedSeksiNames as $sName) {
            $cleanS = trim(preg_replace('/^(seksi|subbagian)\s+/i', '', $sName));
            $normS = User::normalizeSeksi($sName);

            $sumS = 0;
            foreach ($trendAggRows as $item) {
                $uS = $item->seksi ?? '';
                if ($uS === $sName
                    || $uS === $cleanS
                    || $uS === 'Seksi ' . $cleanS
                    || $uS === $normS
                    || (stripos($uS, $cleanS) !== false)) {
                    $sumS += (int) $item->total;
                }
            }
            $seksiCounts[$sName] = $sumS;
        }
        arsort($seksiCounts);

        $topSeksi = [];
        $sRank = 1;
        foreach ($seksiCounts as $sName => $sCount) {
            if ($sRank > 5) break;
            $topSeksi[] = [
                'rank' => $sRank,
                'nama' => $sName,
                'total' => $sCount,
            ];
            $sRank++;
        }

        // Tren Kategori per Seksi (ASTIK, KIP, ID)
        $seksiCategoryTrends = $allSeksi->map(function ($s) use ($trendAggRows, $user) {
            $rawSeksi = $s->nama;
            $cleanSeksi = trim(preg_replace('/^(seksi|subbagian)\s+/i', '', $rawSeksi));
            $normSeksi = User::normalizeSeksi($rawSeksi);

            $totalSeksi = 0;
            $catCounts = [];
            foreach ($trendAggRows as $act) {
                $userS = $act->seksi ?? '';
                $isMatch = $userS === $rawSeksi
                    || $userS === $cleanSeksi
                    || $userS === 'Seksi ' . $cleanSeksi
                    || $userS === $normSeksi
                    || (stripos($userS, $cleanSeksi) !== false);

                if (! $isMatch) continue;

                $cnt = (int) $act->total;
                $totalSeksi += $cnt;

                $k = trim($act->kategori ?? '');
                if ($k === '') continue;
                $catCounts[$k] = ($catCounts[$k] ?? 0) + $cnt;
            }

            arsort($catCounts);

            $topCategory = null;
            $rankedList = [];
            $rank = 1;

            foreach ($catCounts as $catName => $count) {
                $pct = $totalSeksi > 0 ? round(($count / $totalSeksi) * 100, 1) : 0;
                $item = [
                    'rank' => $rank,
                    'nama' => $catName,
                    'total' => $count,
                    'persentase' => $pct,
                ];
                if ($rank === 1) {
                    $topCategory = $item;
                }
                if ($rank <= 5) {
                    $rankedList[] = $item;
                }
                $rank++;
            }

            $isMySeksi = false;
            if ($user->seksi) {
                $cleanUserSeksi = trim(preg_replace('/^(seksi|subbagian)\s+/i', '', $user->seksi));
                $isMySeksi = (stripos($rawSeksi, $cleanUserSeksi) !== false);
            }

            return [
                'id' => $s->id,
                'nama' => $s->nama,
                'kode' => $s->kode,
                'deskripsi' => $s->deskripsi,
                'total_aktivitas' => $totalSeksi,
                'top_kategori' => $topCategory,
                'kategori_list' => $rankedList,
                'is_my_seksi' => $isMySeksi,
            ];
        })->filter(function ($item) {
            return $item['total_aktivitas'] > 0 || in_array($item['kode'] ?? '', ['ASTIK', 'KIP', 'ID']);
        })->values();

        $periodLabel = is_numeric($month) && (int) $month >= 1 && (int) $month <= 12
            ? $monthFullNames[(int) $month - 1] . " {$year}"
            : "Tahun {$year}";

        return Inertia::render('Dashboard', [
            'role' => $user->role,
            'isKasudin' => $isKasudin,
            'canValidate' => !$isKasudin && ($user->isKasi() || $user->isSuperadmin()),
            'userSeksi' => $user->seksi,
            'currentMonthLabel' => $periodLabel,
            'filters' => [
                'tahun' => $year,
                'bulan' => $month ?? 'all',
                'status' => $status ?? 'all',
                'seksi' => $selectedSeksi ?? 'all',
                'user_id' => $selectedUserId,
                'kategori' => $selectedCategory ?? 'all',
                'search' => $search ?? '',
            ],
            'kpiStats' => $kpiStats,
            'seksiActivityStats' => $seksiActivityStats,
            'seksiCategoryTrends' => $seksiCategoryTrends,
            'categoryDistribution' => $categoryDistribution,
            'topCategories' => $topCategories,
            'validationStats' => $validationStats,
            'topSeksi' => $isKasudin ? $topSeksi : [],
            'seksiList' => $isKasudin ? $allSeksi->pluck('nama')->values() : [],
            'monthlyStats' => $monthlyStats,
            'todayStats' => $todayStats,
            'activities' => $activities,
            'pjlpList' => $pjlpUsers->map(fn($p) => [
                'id' => $p->id,
                'nama_lengkap' => $p->nama_lengkap,
                'seksi' => $p->seksi,
                'posisi' => $p->posisi_pekerjaan,
            ]),
            'categories' => $categories,
            'pendingDinasLuar' => $pendingDinasLuar,
            'pendingDinasLuarCount' => $pendingDinasLuar->count(),
            'totalPjlp' => $totalPjlp,
            'systemStatus' => [
                'is_live' => true,
                'server_time' => Carbon::now()->toIso8601String(),
                'server_time_formatted' => Carbon::now()->translatedFormat('l, d F Y - H:i:s') . ' WIB',
            ],
        ]);
    }

    protected function dashboardSuperadmin(User $user, string $today, string $currentMonth): Response
    {
        $allUsers = User::query()->get(['id', 'role', 'status_user', 'seksi', 'pin', 'nama_lengkap']);
        $totalUsers = $allUsers->count();
        $activeUsers = $allUsers->where('status_user', 'Aktif')->count();
        $inactiveUsers = $totalUsers - $activeUsers;

        $countId = $allUsers->filter(function ($u) {
            $s = trim($u->seksi ?? '');
            return $s === 'Seksi ID' || $s === 'ID' || preg_match('/\bID\b/i', $s);
        })->count();

        $countAstik = $allUsers->filter(function ($u) {
            $s = trim($u->seksi ?? '');
            return $s === 'Seksi ASTIK' || $s === 'ASTIK' || stripos($s, 'ASTIK') !== false;
        })->count();

        $countKip = $allUsers->filter(function ($u) {
            $s = trim($u->seksi ?? '');
            return $s === 'Seksi KIP' || $s === 'KIP' || stripos($s, 'KIP') !== false;
        })->count();

        $userBreakdown = [
            'total' => $totalUsers,
            'active' => $activeUsers,
            'inactive' => $inactiveUsers,
            'superadmin' => $allUsers->where('role', 'Superadmin')->count(),
            'kasudin' => $allUsers->where('role', 'Kasudin')->count(),
            'kasi' => $allUsers->where('role', 'Kasi')->count(),
            'pjlp' => $allUsers->where('role', 'PJLP')->count(),
            'id' => $countId,
            'astik' => $countAstik,
            'kip' => $countKip,
        ];

        // PJLP Presence Today (Fetched early for cross-referencing per Seksi)
        $pjlpUsers = $allUsers->where('role', 'PJLP');
        $pjlpPins = $pjlpUsers->pluck('pin')->filter()->values();
        $todayAttendances = Attendance::whereIn('pin', $pjlpPins)
            ->where('tanggal', $today)
            ->get(['pin', 'keterangan'])
            ->keyBy('pin');

        $todayPresence = [
            'total_pjlp' => $pjlpUsers->count(),
            'wfo' => 0,
            'dl' => 0,
            'sakit_cuti' => 0,
            'belum_hadir' => 0,
        ];

        foreach ($pjlpUsers as $pjlp) {
            $att = $todayAttendances->get($pjlp->pin);
            if (!$att) {
                $todayPresence['belum_hadir']++;
            } else {
                $ket = strtoupper($att->keterangan ?? 'WFO');
                if (str_starts_with($ket, 'DL')) {
                    $todayPresence['dl']++;
                } elseif (in_array($ket, ['SAKIT', 'CUTI', 'IZIN'])) {
                    $todayPresence['sakit_cuti']++;
                } else {
                    $todayPresence['wfo']++;
                }
            }
        }

        // Seksi Overview with Attendance per Seksi
        $allSeksi = Seksi::orderBy('nama')->get();
        $seksiOverview = $allSeksi->map(function ($s) use ($allUsers, $todayAttendances) {
            $members = $allUsers->where('seksi', $s->nama);
            $pjlpMembers = $members->where('role', 'PJLP');
            $pjlpCount = $pjlpMembers->count();
            $kasi = $members->firstWhere('role', 'Kasi');

            $hadirCount = 0;
            foreach ($pjlpMembers as $pjlp) {
                if ($pjlp->pin && $todayAttendances->has($pjlp->pin)) {
                    $hadirCount++;
                }
            }

            return [
                'id' => $s->id,
                'nama' => $s->nama,
                'seksi' => $s->nama,
                'kode' => $s->kode,
                'deskripsi' => $s->deskripsi,
                'is_active' => (bool)$s->is_active,
                'total_anggota' => $members->count(),
                'total_pjlp' => $pjlpCount,
                'hadir_hari_ini' => $hadirCount,
                'nama_kasi' => $kasi ? $kasi->nama_lengkap : 'Belum Ditugaskan',
            ];
        });

        // Activities Overview
        $monthStart = Carbon::createFromFormat('!Y-m', $currentMonth);
        $activitiesThisMonth = Activity::whereBetween('tanggal', [$monthStart->toDateString(), $monthStart->copy()->endOfMonth()->toDateString()])
            ->get(['status_validasi']);
        $allActivitiesCount = Activity::count();
        $activityStats = [
            'total_all_time' => $allActivitiesCount,
            'total_month' => $activitiesThisMonth->count(),
            'disetujui' => $activitiesThisMonth->whereIn('status_validasi', ['Disetujui', 'Diterima'])->count(),
            'menunggu' => $activitiesThisMonth->where('status_validasi', 'Menunggu')->count(),
            'ditolak' => $activitiesThisMonth->where('status_validasi', 'Ditolak')->count(),
        ];

        // Recent Registered/Updated Users with Official Government Employee Attributes
        $recentUsers = User::orderBy('updated_at', 'desc')
            ->limit(10)
            ->get([
                'id',
                'nama_lengkap',
                'username',
                'nik',
                'pin',
                'no_registrasi',
                'email',
                'role',
                'seksi',
                'posisi_pekerjaan',
                'status_user',
                'updated_at',
            ]);

        // Recent Activities Across Sudin
        $recentActivities = Activity::with(['user:id,nama_lengkap,seksi,posisi_pekerjaan,pin'])
            ->orderBy('tanggal', 'desc')
            ->orderBy('jam_mulai', 'desc')
            ->limit(8)
            ->get();

        // System telemetry
        $systemInfo = [
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'server_os' => PHP_OS,
            'database' => config('database.default'),
            'app_env' => config('app.env'),
            'current_time' => Carbon::now()->translatedFormat('l, d F Y - H:i:s') . ' WIB',
        ];

        return Inertia::render('Dashboard', [
            'role' => 'Superadmin',
            'userSeksi' => $user->seksi ?? 'Subbagian Tata Usaha',
            'currentMonthLabel' => Carbon::now()->translatedFormat('F Y'),
            'superadminData' => [
                'userBreakdown' => $userBreakdown,
                'seksiOverview' => $seksiOverview,
                'todayPresence' => $todayPresence,
                'activityStats' => $activityStats,
                'recentUsers' => $recentUsers,
                'recentActivities' => $recentActivities,
                'systemInfo' => $systemInfo,
            ],
        ]);
    }
}
