<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\DinasLuar;
use App\Models\User;
use App\Services\Attendance\NationalHolidayService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReminderController extends Controller
{
    public function __construct(private NationalHolidayService $nationalHolidays) {}

    /**
     * Tampilan utama kalender reminder aktivitas dan ulang tahun pegawai.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $request->validate(['month' => ['sometimes', 'integer', 'between:1,12'], 'year' => ['sometimes', 'integer', 'between:2000,2100']]);

        // Logika default bulan & tahun dari sistem lama:
        // Jika tanggal saat ini < 4, maka default ke bulan lalu, sebaliknya bulan ini.
        if ($request->filled('month') && $request->filled('year')) {
            $month = (int) $request->input('month');
            $year = (int) $request->input('year');
        } else {
            if (Carbon::today()->day < 4) {
                $month = Carbon::today()->subMonth()->month;
                $year = Carbon::today()->subMonth()->year;
            } else {
                $month = Carbon::today()->month;
                $year = Carbon::today()->year;
            }
        }

        $dataAktivitasSudahValidasi = [];
        $dataAktivitasBelumValidasi = [];
        $dataAstik = [];
        $dataKip = [];
        $dataId = [];
        $dataTu = [];
        $dataAstikBelum = [];
        $dataKipBelum = [];
        $dataIdBelum = [];
        $dataTuBelum = [];

        // 1. Data Aktivitas Berdasarkan Peran (Role)
        if ($user->role === 'PJLP') {
            $sudah = Activity::query()
                ->where('user_id', $user->id)
                ->whereIn('status_validasi', ['Disetujui', 'Diterima'])
                ->whereYear('tanggal', $year)
                ->whereMonth('tanggal', $month)
                ->selectRaw('DATE(tanggal) as tanggal, COUNT(*) as jumlah_aktivitas')
                ->groupByRaw('DATE(tanggal)')
                ->orderByRaw('DATE(tanggal) asc')
                ->toBase()
                ->get()
                ->all();

            $belum = Activity::query()
                ->where('user_id', $user->id)
                ->where('status_validasi', 'Menunggu')
                ->whereYear('tanggal', $year)
                ->whereMonth('tanggal', $month)
                ->selectRaw('DATE(tanggal) as tanggal, COUNT(*) as jumlah_aktivitas')
                ->groupByRaw('DATE(tanggal)')
                ->orderByRaw('DATE(tanggal) asc')
                ->toBase()
                ->get()
                ->all();

            $dataAktivitasSudahValidasi = $this->hitung_aktivitas($sudah, $month, $year);
            $dataAktivitasBelumValidasi = $this->hitung_aktivitas($belum, $month, $year);

        } elseif ($user->role === 'Kasi') {
            $seksiNorm = User::normalizeSeksi($user->seksi);

            $sudah = Activity::query()
                ->join('users', 'users.id', '=', 'aktivitas.user_id')
                ->where(function ($q) use ($user, $seksiNorm) {
                    $q->where('users.seksi', $user->seksi)
                      ->orWhere('users.seksi', $seksiNorm)
                      ->orWhere('users.seksi', 'Seksi ' . $seksiNorm);
                })
                ->whereIn('aktivitas.status_validasi', ['Disetujui', 'Diterima'])
                ->whereYear('aktivitas.tanggal', $year)
                ->whereMonth('aktivitas.tanggal', $month)
                ->selectRaw('DATE(aktivitas.tanggal) as tanggal, COUNT(*) as jumlah_aktivitas')
                ->groupByRaw('DATE(aktivitas.tanggal)')
                ->orderByRaw('DATE(aktivitas.tanggal) asc')
                ->toBase()
                ->get()
                ->all();

            $belum = Activity::query()
                ->join('users', 'users.id', '=', 'aktivitas.user_id')
                ->where(function ($q) use ($user, $seksiNorm) {
                    $q->where('users.seksi', $user->seksi)
                      ->orWhere('users.seksi', $seksiNorm)
                      ->orWhere('users.seksi', 'Seksi ' . $seksiNorm);
                })
                ->where('aktivitas.status_validasi', 'Menunggu')
                ->whereYear('aktivitas.tanggal', $year)
                ->whereMonth('aktivitas.tanggal', $month)
                ->selectRaw('DATE(aktivitas.tanggal) as tanggal, COUNT(*) as jumlah_aktivitas')
                ->groupByRaw('DATE(aktivitas.tanggal)')
                ->orderByRaw('DATE(aktivitas.tanggal) asc')
                ->toBase()
                ->get()
                ->all();

            $dataAktivitasSudahValidasi = $this->hitung_aktivitas($sudah, $month, $year);
            $dataAktivitasBelumValidasi = $this->hitung_aktivitas($belum, $month, $year);

        } elseif (in_array($user->role, ['Superadmin', 'Kasudin'])) {
            $querySeksi = function (string $seksi, array $status) use ($month, $year) {
                return Activity::query()
                    ->join('users', 'users.id', '=', 'aktivitas.user_id')
                    ->where(function ($q) use ($seksi) {
                        $q->where('users.seksi', $seksi)
                          ->orWhere('users.seksi', 'Seksi ' . $seksi)
                          ->orWhere('users.seksi', 'Subbagian ' . $seksi);
                    })
                    ->whereIn('aktivitas.status_validasi', $status)
                    ->whereYear('aktivitas.tanggal', $year)
                    ->whereMonth('aktivitas.tanggal', $month)
                    ->selectRaw('DATE(aktivitas.tanggal) as tanggal, COUNT(*) as jumlah_aktivitas')
                    ->groupByRaw('DATE(aktivitas.tanggal)')
                    ->orderByRaw('DATE(aktivitas.tanggal) asc')
                    ->toBase()
                    ->get()
                    ->all();
            };

            $astikRaw = $querySeksi('Astik', ['Disetujui', 'Diterima']);
            $kipRaw   = $querySeksi('KIP', ['Disetujui', 'Diterima']);
            $idRaw    = $querySeksi('ID', ['Disetujui', 'Diterima']);
            $tuRaw    = $querySeksi('Tata Usaha', ['Disetujui', 'Diterima']);

            $astikBelumRaw = $querySeksi('Astik', ['Menunggu']);
            $kipBelumRaw   = $querySeksi('KIP', ['Menunggu']);
            $idBelumRaw    = $querySeksi('ID', ['Menunggu']);
            $tuBelumRaw    = $querySeksi('Tata Usaha', ['Menunggu']);

            $dataAstik = $this->hitung_aktivitas($astikRaw, $month, $year);
            $dataKip   = $this->hitung_aktivitas($kipRaw, $month, $year);
            $dataId    = $this->hitung_aktivitas($idRaw, $month, $year);
            $dataTu    = $this->hitung_aktivitas($tuRaw, $month, $year);

            $dataAstikBelum = $this->hitung_aktivitas($astikBelumRaw, $month, $year);
            $dataKipBelum   = $this->hitung_aktivitas($kipBelumRaw, $month, $year);
            $dataIdBelum    = $this->hitung_aktivitas($idBelumRaw, $month, $year);
            $dataTuBelum    = $this->hitung_aktivitas($tuBelumRaw, $month, $year);
        }

        // 2. Data Ulang Tahun Pegawai
        $dataUltahRaw = User::active()
            ->whereNotNull('tanggal_lahir')
            ->where('tanggal_lahir', '!=', '2024-01-01')
            ->get(['id', 'nama_lengkap', 'foto', 'seksi', 'posisi_pekerjaan', 'no_wa', 'tanggal_lahir'])
            ->sortBy(fn ($u) => $u->tanggal_lahir ? Carbon::parse($u->tanggal_lahir)->format('m-d') : '99-99')
            ->values();

        $today = Carbon::today();
        $reminderList = [];

        $dataUltah = $dataUltahRaw->map(function ($u) use ($today, &$reminderList, $year) {
            $tglLahir = Carbon::parse($u->tanggal_lahir);
            $bulanTanggal = $tglLahir->format('m-d');
            $umur = $today->year - $tglLahir->year;
            
            // Format photo url
            $fotoUrl = null;
            if ($u->foto) {
                if (file_exists(public_path('upload/foto/' . $u->foto))) {
                    $fotoUrl = asset('upload/foto/' . $u->foto);
                } elseif (file_exists(public_path('storage/avatars/' . $u->foto))) {
                    $fotoUrl = asset('storage/avatars/' . $u->foto);
                } else {
                    $fotoUrl = asset('upload/foto/' . $u->foto);
                }
            }

            // Cek reminder hari ini dan H-1
            $birthdayYear = $today->year;
            $birthdayDay = $tglLahir->month === 2 && $tglLahir->day === 29 && ! Carbon::create($birthdayYear, 1, 1)->isLeapYear() ? 28 : $tglLahir->day;
            $nextBirthday = Carbon::create($birthdayYear, $tglLahir->month, $birthdayDay)->startOfDay();
            if ($nextBirthday->lt($today)) {
                $birthdayYear++;
                $birthdayDay = $tglLahir->month === 2 && $tglLahir->day === 29 && ! Carbon::create($birthdayYear, 1, 1)->isLeapYear() ? 28 : $tglLahir->day;
                $nextBirthday = Carbon::create($birthdayYear, $tglLahir->month, $birthdayDay)->startOfDay();
            }
            $diffInDays = (int) $today->diffInDays($nextBirthday);
            $umur = $birthdayYear - $tglLahir->year;

            if ($diffInDays === 0) {
                $reminderList[] = [
                    'tipe' => 'Reminder Hari Ini',
                    'pesan' => "Hari Ini Ultah {$u->nama_lengkap}! 🎂",
                    'nama_lengkap' => $u->nama_lengkap,
                    'foto' => $fotoUrl,
                    'seksi' => $u->seksi,
                    'posisi_pekerjaan' => $u->posisi_pekerjaan,
                    'no_wa' => $u->no_wa,
                    'is_today' => true,
                    'umur' => $umur,
                ];
            } elseif ($diffInDays === 1) {
                $reminderList[] = [
                    'tipe' => 'Reminder H-1',
                    'pesan' => "Besok Ultah {$u->nama_lengkap}! 🎉",
                    'nama_lengkap' => $u->nama_lengkap,
                    'foto' => $fotoUrl,
                    'seksi' => $u->seksi,
                    'posisi_pekerjaan' => $u->posisi_pekerjaan,
                    'no_wa' => $u->no_wa,
                    'is_today' => false,
                    'umur' => $umur,
                ];
            }

            return [
                'id' => $u->id,
                'nama_lengkap' => $u->nama_lengkap,
                'foto' => $fotoUrl,
                'seksi' => $u->seksi,
                'posisi_pekerjaan' => $u->posisi_pekerjaan,
                'no_wa' => $u->no_wa,
                'tanggal_lahir' => $tglLahir->format('Y-m-d'),
                'bulan_tanggal' => $bulanTanggal,
                'umur' => $umur,
            ];
        });

        // 3. Pesan Cutoff PJLP
        $lastDayOfMonth = Carbon::create($year, $month, 1)->endOfMonth()->day;
        $pjlpCutoffMessage = "Harap input semua aktivitas paling lambat tanggal {$lastDayOfMonth} pukul 23:59 agar akun tidak tersuspend.";
        $monthStart = Carbon::create($year, $month, 1)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();
        $leaveQuery = DinasLuar::with('user:id,nama_lengkap,seksi')->overlapsDates($monthStart->toDateString(), $monthEnd->toDateString());
        if ($user->isPjlp()) $leaveQuery->where('user_id', $user->id);
        elseif ($user->isKasi()) $leaveQuery->whereHas('user', fn ($query) => $user->seksi ? $query->seksi($user->seksi) : $query->whereRaw('1 = 0'));
        elseif (! $user->isSuperadmin() && ! $user->isKasudin()) $leaveQuery->whereRaw('1 = 0');
        $leaveRequests = $leaveQuery->whereIn('status_verifikasi', ['Menunggu', 'Disetujui'])->orderBy('waktu')->get()
            ->flatMap(function ($item) use ($monthStart, $monthEnd) {
                $days = [];
                for ($day = $item->waktu->copy()->startOfDay(), $last = ($item->tanggal_selesai ?? $item->waktu)->copy()->startOfDay(); $day->lte($last) && $day->lte($monthEnd); $day->addDay()) {
                    if ($day->lt($monthStart)) continue;
                    $days[] = ['id' => $item->id, 'date' => $day->toDateString(), 'name' => $item->user?->nama_lengkap, 'type' => $item->tipe, 'status' => $item->status_verifikasi];
                }
                return $days;
            })->values();
        $holidayCalendar = $this->nationalHolidays->forReminder($year);

        return Inertia::render('Reminder/Index', [
            'role' => $user->role,
            'seksi' => $user->seksi,
            'selectedMonth' => $month,
            'selectedYear' => $year,
            'dataAktivitasSudahValidasi' => $dataAktivitasSudahValidasi,
            'dataAktivitasBelumValidasi' => $dataAktivitasBelumValidasi,
            'dataAstik' => $dataAstik,
            'dataKip' => $dataKip,
            'dataId' => $dataId,
            'dataTu' => $dataTu,
            'dataAstikBelum' => $dataAstikBelum,
            'dataKipBelum' => $dataKipBelum,
            'dataIdBelum' => $dataIdBelum,
            'dataTuBelum' => $dataTuBelum,
            'dataUltah' => $dataUltah,
            'reminderList' => $reminderList,
            'pjlpCutoffMessage' => $pjlpCutoffMessage,
            'holidayDates' => $holidayCalendar['dates'] ?? [],
            'holidayPulledAt' => $holidayCalendar['pulled_at'] ?? null,
            'leaveRequests' => $leaveRequests,
        ]);
    }

    /**
     * Menghitung dan memetakan tanggal kerja (Senin-Jumat) dan akhir pekan yang memiliki aktivitas
     * sesuai fungsi logika persis dari sistem lama (ReminderController.php).
     */
    public function hitung_aktivitas(array $data_aktivitas, int $month, int $year): array
    {
        $bulan_ini = sprintf('%04d-%02d', $year, $month);
        $jumlah_hari = Carbon::create($year, $month, 1)->endOfMonth()->day;

        $tanggal_bulan_ini = [];
        $weekend = [];

        for ($i = 1; $i <= $jumlah_hari; $i++) {
            $tanggal = $bulan_ini . '-' . sprintf('%02d', $i);
            $hari = date('N', strtotime($tanggal));

            // Hari kerja: Senin (1) s/d Jumat (5)
            if ($hari != 6 && $hari != 7) {
                $tanggal_bulan_ini[] = $tanggal;
            } else {
                $weekend[] = $tanggal;
            }
        }

        // Peta jumlah aktivitas per tanggal
        $countsByDate = [];
        foreach ($data_aktivitas as $aktivitas) {
            $tgl = is_array($aktivitas) ? $aktivitas['tanggal'] : $aktivitas->tanggal;
            $cnt = is_array($aktivitas) ? $aktivitas['jumlah_aktivitas'] : $aktivitas->jumlah_aktivitas;
            $tglRaw = (string) $tgl;
            if (str_contains($tglRaw, 'T') || str_ends_with($tglRaw, 'Z')) {
                $tglStr = Carbon::parse($tglRaw)->timezone(config('app.timezone', 'Asia/Jakarta'))->format('Y-m-d');
            } else {
                $tglStr = substr($tglRaw, 0, 10);
            }
            $countsByDate[$tglStr] = ($countsByDate[$tglStr] ?? 0) + (int) $cnt;
        }

        $hasil_akhir = [];

        // 1. Hari kerja selalu dimasukkan ke dalam daftar kalender
        foreach ($tanggal_bulan_ini as $tanggal) {
            $hasil_akhir[] = [
                'tanggal' => $tanggal,
                'jumlah_aktivitas' => $countsByDate[$tanggal] ?? 0,
            ];
        }

        // 2. Akhir pekan (Sabtu-Minggu) hanya dimasukkan jika ada aktivitas yang dicatat
        foreach ($weekend as $tanggal) {
            $cnt = $countsByDate[$tanggal] ?? 0;
            if ($cnt > 0) {
                $hasil_akhir[] = [
                    'tanggal' => $tanggal,
                    'jumlah_aktivitas' => $cnt,
                ];
            }
        }

        // Urutkan tanggal secara kronologis (ascending)
        usort($hasil_akhir, fn ($a, $b) => strcmp($a['tanggal'], $b['tanggal']));

        return $hasil_akhir;
    }
}
