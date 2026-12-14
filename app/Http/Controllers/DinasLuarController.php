<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\AppNotification;
use App\Models\DinasLuar;
use App\Models\User;
use App\Services\DinasLuar\DinasLuarService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DinasLuarController extends Controller
{
    public function __construct(
        protected DinasLuarService $dinasLuarService
    ) {}

    /**
     * Tampilkan data riwayat & permohonan dinas luar.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_if($user->isKasi() && ! $user->seksi, 403);
        $rawMonth = $request->input('bulan');
        if ($rawMonth === 'all') {
            $month = null;
        } elseif ($request->has('bulan') && empty($rawMonth)) {
            $month = null;
        } else {
            $month = $rawMonth ?: Carbon::now()->format('Y-m');
        }

        $status = $request->input('status');
        $seksi = $user->isKasi() ? $user->seksi : $request->input('seksi');

        $query = DinasLuar::with(['user:id,nama_lengkap,seksi,pin', 'verifier:id,nama_lengkap']);

        $kasiUserIds = $user->isKasi()
            ? User::whereNotNull('seksi')->get(['id', 'seksi'])
                ->filter(fn (User $member) => $user->isInSeksi($member->seksi))
                ->pluck('id')
            : null;
        if ($user->isPjlp()) {
            $query->where('user_id', $user->id);
        } elseif ($user->isKasi()) {
            $query->whereIn('user_id', $kasiUserIds);
        } else {
            if ($seksi) {
                $query->whereHas('user', function ($q) use ($seksi) {
                    $q->seksi($seksi);
                });
            }
        }

        if ($month) {
            abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month), 422);
            $query->overlapsDates(Carbon::createFromFormat('!Y-m', $month)->startOfMonth()->toDateString(), Carbon::createFromFormat('!Y-m', $month)->endOfMonth()->toDateString());
        }

        if ($status) {
            $query->where('status_verifikasi', $status);
        }

        $list = $query->orderBy('waktu', 'desc')->paginate(10)->withQueryString();
        $seksiList = User::whereNotNull('seksi')->distinct()->pluck('seksi');

        $pendingCountQuery = DinasLuar::menunggu();
        if ($user->isPjlp()) {
            $pendingCountQuery->where('user_id', $user->id);
        } elseif ($user->isKasi()) {
            $pendingCountQuery->whereIn('user_id', $kasiUserIds);
        }
        $pendingCount = $pendingCountQuery->count();

        return Inertia::render('DinasLuar/Index', [
            'isPjlp' => $user->isPjlp(),
            'canVerify' => $user->isKasi(),
            'isKasudin' => $user->isKasudin(),
            'isSuperadmin' => $user->isSuperadmin(),
            'list' => $list,
            'pendingDinasLuarCount' => $pendingCount,
            'filters' => [
                'bulan' => $month,
                'status' => $status,
                'seksi' => $seksi,
            ],
            'seksiList' => $seksiList,
        ]);
    }

    /**
     * Ajukan permohonan dinas luar baru (termasuk selfie & geotagging).
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tipe' => 'required|in:DL AWAL,DL AKHIR,DL PENUH,SAKIT,IZIN,CUTI',
            'keterangan' => 'required|string|min:3',
            'latitude' => 'required_unless:tipe,CUTI|nullable|numeric',
            'longitude' => 'required_unless:tipe,CUTI|nullable|numeric',
            'alamat' => 'nullable|string',
            'waktu' => 'required_if:tipe,CUTI|nullable|date_format:Y-m-d',
            'tanggal_selesai' => [
                'required_if:tipe,CUTI', 'nullable', 'date_format:Y-m-d', 'after_or_equal:waktu',
                function ($attribute, $value, $fail) use ($request) {
                    if ($request->input('tipe') === 'CUTI'
                        && Carbon::hasFormat((string) $request->input('waktu'), 'Y-m-d')
                        && Carbon::hasFormat((string) $value, 'Y-m-d')
                        && Carbon::parse($request->input('waktu'))->diffInDays(Carbon::parse($value)) > 365) {
                        $fail('Rentang cuti paling lama 366 hari kalender.');
                    }
                },
            ],
            'foto' => [
                'nullable',
                function ($attribute, $value, $fail) use ($request) {
                    if ($request->hasFile('foto')) {
                        $ext = strtolower($request->file('foto')->getClientOriginalExtension());
                        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
                            $fail('Swafoto kehadiran harus berupa berkas gambar foto (JPG/PNG).');
                        }
                    } elseif (is_string($value) && !empty($value) && !str_starts_with($value, 'data:image')) {
                        $fail('Format swafoto tidak valid.');
                    }
                }
            ],
            'berkas_pdf' => 'nullable|file|mimes:pdf|max:51200',
        ], [
            'latitude.required' => 'Lokasi GPS (live location) wajib aktif dan terbaca saat mengajukan dinas luar.',
            'longitude.required' => 'Lokasi GPS (live location) wajib aktif dan terbaca saat mengajukan dinas luar.',
            'berkas_pdf.mimes' => 'Berkas penugasan hanya dapat berupa dokumen berformat PDF.',
            'tipe.required' => 'Pilih tipe dinas luar.',
            'keterangan.required' => 'Keterangan atau maksud surat tugas wajib diisi.',
            'keterangan.min' => 'Keterangan minimal 3 karakter.',
            'tanggal_selesai.after_or_equal' => 'Tanggal selesai cuti tidak boleh sebelum tanggal mulai.',
        ]);

        $photo = $request->file('foto') ?? $request->input('foto');
        $pdfFile = $request->file('berkas_pdf');
        $user = $request->user();

        $dinasLuar = DB::transaction(function () use ($user, $validated, $photo, $pdfFile) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            return $this->dinasLuarService->submitDinasLuar($user, $validated, $photo, $pdfFile);
        });

        ActivityLog::record([
            'user_id' => $user->id,
            'user_name' => $user->nama_lengkap ?? $user->name,
            'user_role' => $user->role,
            'user_seksi' => $user->seksi,
            'action' => 'PENGAJUAN_DINAS_LUAR',
            'module' => 'Dinas Luar',
            'description' => "Mengajukan Dinas Luar ({$dinasLuar->tipe}) {$dinasLuar->waktu->toDateString()}" . ($dinasLuar->tanggal_selesai ? ' s.d. ' . $dinasLuar->tanggal_selesai->toDateString() : '') . ": {$dinasLuar->keterangan}",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'properties' => ['dinas_luar_id' => $dinasLuar->id, 'tipe' => $dinasLuar->tipe],
        ]);

        $kasiPenerima = $user->seksi
            ? User::where('role', 'Kasi')->active()->get(['id', 'seksi'])
                ->filter(fn (User $kasi) => User::isSameSeksi($kasi->seksi, $user->seksi))
            : collect();
        if ($kasiPenerima->isEmpty()) {
            Log::warning('Tidak ada Kasi aktif pada seksi pengaju Dinas Luar.', [
                'dinas_luar_id' => $dinasLuar->id,
                'user_id' => $user->id,
                'seksi' => $user->seksi,
            ]);
        }
        foreach ($kasiPenerima as $kasi) {
            AppNotification::send([
                'title' => $dinasLuar->tipe === 'CUTI' ? 'Pengajuan Cuti Baru' : 'Pengajuan Dinas Luar Baru',
                'message' => "{$user->nama_lengkap} mengajukan {$dinasLuar->tipe} untuk {$dinasLuar->waktu->toDateString()}" . ($dinasLuar->tanggal_selesai ? ' s.d. ' . $dinasLuar->tanggal_selesai->toDateString() : '') . '.' . ($dinasLuar->keterangan ? " Ket: {$dinasLuar->keterangan}" : ''),
                'type' => 'info',
                'module' => 'Dinas Luar',
                'target_user_id' => $kasi->id,
                'link' => '/dinas-luar',
            ]);
        }

        return back()->with('success', $dinasLuar->tipe === 'CUTI' ? 'Pengajuan cuti untuk rentang tanggal terpilih berhasil dikirim.' : 'Pengajuan Dinas Luar berhasil dikirim.');
    }

    /**
     * Verifikasi satuan dinas luar oleh Kasi/Admin.
     */
    public function verify(Request $request, DinasLuar $dinasLuar): RedirectResponse
    {
        $user = $request->user();

        // Superadmin dan Kasudin hanya dapat memantau dan tidak berwenang memverifikasi
        if ($user->isSuperadmin() || $user->isKasudin()) {
            abort(403, 'Akses ditolak: Kasudin dan Superadmin hanya dapat memantau dan tidak berwenang memverifikasi dinas luar.');
        }

        // PJLP tidak berwenang memverifikasi dinas luar
        if ($user->isPjlp()) {
            abort(403, 'Akses ditolak: PJLP tidak berwenang memverifikasi dinas luar.');
        }

        // Kasi hanya dapat memverifikasi pengajuan dinas luar di seksinya sendiri
        if ($user->isKasi() && (! $user->seksi || ! $dinasLuar->user || ! $user->isInSeksi($dinasLuar->user->seksi))) {
            abort(403, 'Akses ditolak: Anda hanya dapat memverifikasi pengajuan dinas luar di seksi Anda.');
        }

        $validated = $request->validate([
            'status' => 'required|in:Disetujui,Ditolak',
        ]);

        $this->dinasLuarService->verify($dinasLuar, $validated['status'], $user);

        ActivityLog::record([
            'user_id' => $user->id,
            'user_name' => $user->nama_lengkap ?? $user->name,
            'user_role' => $user->role,
            'user_seksi' => $user->seksi,
            'action' => 'VERIFIKASI_DINAS_LUAR',
            'module' => 'Dinas Luar',
            'description' => "Memverifikasi pengajuan dinas luar #{$dinasLuar->id} ({$dinasLuar->tipe}) menjadi '{$validated['status']}'",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'properties' => [
                'dinas_luar_id' => $dinasLuar->id,
                'target_user_id' => $dinasLuar->user_id,
                'status' => $validated['status'],
            ],
        ]);

        AppNotification::send([
            'title' => 'Dinas Luar ' . $validated['status'],
            'message' => "Pengajuan Dinas Luar ({$dinasLuar->tipe}) Anda telah di-{$validated['status']} oleh {$user->nama_lengkap}.",
            'type' => $validated['status'] === 'Disetujui' ? 'success' : 'danger',
            'module' => 'Dinas Luar',
            'target_user_id' => $dinasLuar->user_id,
            'link' => '/dinas-luar',
        ]);

        return back()->with('success', "Pengajuan Dinas Luar telah di-{$validated['status']}.");
    }

    /**
     * Verifikasi massal pengajuan dinas luar.
     */
    public function verifyBulk(Request $request): RedirectResponse
    {
        $user = $request->user();

        // Superadmin dan Kasudin hanya dapat memantau dan tidak berwenang memverifikasi massal
        if ($user->isSuperadmin() || $user->isKasudin()) {
            abort(403, 'Akses ditolak: Kasudin dan Superadmin hanya dapat memantau dan tidak berwenang memverifikasi massal dinas luar.');
        }

        // PJLP tidak berwenang memverifikasi dinas luar
        if ($user->isPjlp()) {
            abort(403, 'Akses ditolak: PJLP tidak berwenang memverifikasi dinas luar.');
        }

        $validated = $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'integer|exists:dinas_luar,id',
            'status' => 'required|in:Disetujui,Ditolak',
        ]);

        // Kasi hanya dapat memverifikasi seksi sendiri
        if ($user->isKasi()) {
            $requests = DinasLuar::with('user:id,seksi')->whereIn('id', $validated['ids'])->get();
            if (! $user->seksi || $requests->contains(fn (DinasLuar $dl) => ! $dl->user || ! $user->isInSeksi($dl->user->seksi))) {
                abort(403, 'Akses ditolak: Terdapat pengajuan dinas luar dari seksi lain yang tidak dapat Anda verifikasi.');
            }
        }

        $count = $this->dinasLuarService->verifyBulk(
            $validated['ids'],
            $validated['status'],
            $user
        );

        ActivityLog::record([
            'user_id' => $user->id,
            'user_name' => $user->nama_lengkap ?? $user->name,
            'user_role' => $user->role,
            'user_seksi' => $user->seksi,
            'action' => 'VERIFIKASI_DINAS_LUAR',
            'module' => 'Dinas Luar',
            'description' => "Verifikasi massal {$count} pengajuan Dinas Luar menjadi '{$validated['status']}'",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'properties' => [
                'count' => $count,
                'status' => $validated['status'],
            ],
        ]);

        return back()->with('success', "{$count} pengajuan Dinas Luar berhasil diverifikasi.");
    }

    /**
     * Unduh laporan rekapitulasi Dinas Luar dalam format Excel (.xlsx).
     */
    public function exportExcel(Request $request): StreamedResponse
    {
        $exportData = $this->getDinasLuarExportData($request);
        $records = $exportData['records'];
        $month = $exportData['month'];
        $periodeLabel = $exportData['periodeLabel'];
        $statusLabel = $exportData['statusLabel'];
        $seksiLabel = $exportData['seksiLabel'];
        $printedBy = $exportData['printedBy'];
        $printedAt = $exportData['printedAt'];

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Laporan Dinas Luar');

        // Judul & Metadata Laporan
        $sheet->setCellValue('A1', 'PEMERINTAH PROVINSI DAERKHUSUS IBUKOTA JAKARTA');
        $sheet->setCellValue('A2', 'SUKU DINAS KOMUNIKASI, INFORMATIKA DAN STATISTIK KOTA ADMINISTRASI JAKARTA UTARA');
        $sheet->setCellValue('A3', 'REKAPITULASI PENUGASAN DINAS LUAR (DL)');

        $sheet->getStyle('A1:A3')->getFont()->setBold(true);
        $sheet->getStyle('A1')->getFont()->setSize(11);
        $sheet->getStyle('A2')->getFont()->setSize(12);
        $sheet->getStyle('A3')->getFont()->setSize(13);

        $sheet->setCellValue('A5', "Periode: {$periodeLabel} | Seksi: {$seksiLabel} | Status: {$statusLabel} | Total Data: " . count($records) . " | Dicetak Oleh: {$printedBy->nama_lengkap} ({$printedAt} WIB)");
        $sheet->getStyle('A5')->getFont()->setItalic(true)->setSize(9)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('FF475569'));

        // Table Header Baris 7
        $headers = [
            'A7' => 'No',
            'B7' => 'Nama Pegawai PJLP',
            'C7' => 'PIN / Identitas',
            'D7' => 'Seksi / Bidang',
            'E7' => 'Tanggal / Rentang Cuti (WIB)',
            'F7' => 'Tipe DL',
            'G7' => 'Keterangan Penugasan',
            'H7' => 'Alamat / Titik Penugasan',
            'I7' => 'Koordinat GPS (Lat, Long)',
            'J7' => 'Tautan Foto Swafoto',
            'K7' => 'Tautan Berkas PDF',
            'L7' => 'Status Verifikasi',
            'M7' => 'Verifikator',
            'N7' => 'Waktu Verifikasi',
        ];

        foreach ($headers as $cell => $text) {
            $sheet->setCellValue($cell, $text);
            $sheet->getStyle($cell)->getFont()->setBold(true)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('FFFFFFFF'));
            $sheet->getStyle($cell)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF1E3A8A');
            $sheet->getStyle($cell)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle($cell)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        }

        $rowNum = 8;
        foreach ($records as $idx => $dl) {
            $user = $dl->user;
            $verifier = $dl->verifier;

            $sheet->setCellValue('A' . $rowNum, $idx + 1);
            $sheet->setCellValue('B' . $rowNum, $user->nama_lengkap ?? '-');
            $sheet->setCellValue('C' . $rowNum, $user->pin ?? '-');
            $sheet->setCellValue('D' . $rowNum, $user->seksi ?? '-');
            $sheet->setCellValue('E' . $rowNum, $dl->tanggal_selesai
                ? $dl->waktu->format('d/m/Y') . ' s.d. ' . $dl->tanggal_selesai->format('d/m/Y')
                : ($dl->waktu ? $dl->waktu->format('d/m/Y H:i') : '-'));
            $sheet->setCellValue('F' . $rowNum, $dl->tipe ?? '-');
            $sheet->setCellValue('G' . $rowNum, $dl->keterangan ?? '-');
            $sheet->setCellValue('H' . $rowNum, $dl->alamat ?? '-');

            $gpsStr = ($dl->latitude && $dl->longitude) ? ($dl->latitude . ', ' . $dl->longitude) : '-';
            $sheet->setCellValue('I' . $rowNum, $gpsStr);

            $sheet->setCellValue('J' . $rowNum, $dl->foto_url ?: '-');
            $sheet->setCellValue('K' . $rowNum, $dl->berkas_pdf_url ?: '-');
            $sheet->setCellValue('L' . $rowNum, $dl->status_verifikasi ?: 'Menunggu');
            $sheet->setCellValue('M' . $rowNum, $verifier->nama_lengkap ?? '-');
            $sheet->setCellValue('N' . $rowNum, $dl->verified_at ? Carbon::parse($dl->verified_at)->format('d/m/Y H:i') : '-');

            $sheet->getStyle('A' . $rowNum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('C' . $rowNum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('E' . $rowNum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('F' . $rowNum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('I' . $rowNum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('L' . $rowNum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('N' . $rowNum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $sheet->getStyle('G' . $rowNum)->getAlignment()->setWrapText(true);
            $sheet->getStyle('H' . $rowNum)->getAlignment()->setWrapText(true);
            $sheet->getStyle('A' . $rowNum . ':N' . $rowNum)->getAlignment()->setVertical(Alignment::VERTICAL_TOP);

            $rowNum++;
        }

        if ($rowNum > 8) {
            $sheet->getStyle('A7:N' . ($rowNum - 1))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        }

        foreach (['A', 'B', 'C', 'D', 'E', 'F', 'I', 'L', 'M', 'N'] as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        $sheet->getColumnDimension('G')->setWidth(40);
        $sheet->getColumnDimension('H')->setWidth(35);
        $sheet->getColumnDimension('J')->setWidth(30);
        $sheet->getColumnDimension('K')->setWidth(30);

        $cleanPeriod = $month ? str_replace('-', '_', $month) : 'Semua_Periode';
        $fileName = "Laporan_Dinas_Luar_{$cleanPeriod}.xlsx";

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    /**
     * Unduh atau cetak laporan rekapitulasi Dinas Luar dalam format PDF.
     */
    public function exportPdf(Request $request)
    {
        $exportData = $this->getDinasLuarExportData($request);
        $month = $exportData['month'];

        $pdf = Pdf::loadView('pdf.dinas_luar_recap', [
            'records' => $exportData['records'],
            'periodeLabel' => $exportData['periodeLabel'],
            'statusLabel' => $exportData['statusLabel'],
            'seksiLabel' => $exportData['seksiLabel'],
            'printedBy' => $exportData['printedBy'],
            'printedAt' => $exportData['printedAt'],
            'pejabatTtd' => $exportData['pejabatTtd'],
            'logoBase64' => $this->getLogoBase64(),
        ])->setPaper('a4', 'landscape');

        $output = $pdf->output();

        // Injeksi /NewWindow true pada tautan URI agar dibuka di tab baru saat diklik
        $output = preg_replace('/(\/S\s*\/URI\s*\/URI\s*\([^)]+\))(?!\s*\/NewWindow)/', '$1 /NewWindow true', $output);

        $cleanPeriod = $month ? str_replace('-', '_', $month) : 'Semua_Periode';
        $fileName = "Laporan_Dinas_Luar_{$cleanPeriod}.pdf";

        return response($output, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"{$fileName}\"",
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    }

    /**
     * Ambil dataset dan metadata untuk keperluan ekspor Dinas Luar.
     */
    protected function getDinasLuarExportData(Request $request): array
    {
        $user = $request->user();
        if (!$user) {
            abort(401);
        }
        abort_if($user->isKasi() && ! $user->seksi, 403);

        $rawMonth = $request->input('bulan');
        if ($rawMonth === 'all') {
            $month = null;
        } elseif ($request->has('bulan') && empty($rawMonth)) {
            $month = null;
        } else {
            $month = $rawMonth ?: Carbon::now()->format('Y-m');
        }

        $status = $request->input('status');
        $seksi = $user->isKasi() ? $user->seksi : $request->input('seksi');

        $query = DinasLuar::with(['user:id,nama_lengkap,seksi,pin', 'verifier:id,nama_lengkap']);

        if ($user->isPjlp()) {
            $query->where('user_id', $user->id);
            $seksi = $user->seksi;
        } elseif ($user->isKasi()) {
            $kasiUserIds = User::whereNotNull('seksi')->get(['id', 'seksi'])
                ->filter(fn (User $member) => $user->isInSeksi($member->seksi))
                ->pluck('id');
            $query->whereIn('user_id', $kasiUserIds);
            $seksi = $user->seksi;
        } else {
            // Kasudin / Superadmin
            if ($seksi) {
                $cleanSeksi = trim(preg_replace('/^(seksi|subbagian)\s+/i', '', $seksi));
                $query->whereHas('user', function ($q) use ($seksi, $cleanSeksi) {
                    $q->where('seksi', $seksi)
                      ->orWhere('seksi', $cleanSeksi)
                      ->orWhere('seksi', 'Seksi ' . $cleanSeksi)
                      ->orWhere('seksi', 'like', '%' . $cleanSeksi . '%');
                });
            }
        }

        if ($month) {
            abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month), 422);
            $query->overlapsDates(Carbon::createFromFormat('!Y-m', $month)->startOfMonth()->toDateString(), Carbon::createFromFormat('!Y-m', $month)->endOfMonth()->toDateString());
        }

        if ($status && in_array($status, ['Menunggu', 'Disetujui', 'Ditolak'], true)) {
            $query->where('status_verifikasi', $status);
        }

        $records = $query->orderBy('waktu', 'asc')->get();

        // Cari pejabat penandatangan
        $pejabatTtd = [
            'jabatan' => 'Kepala Seksi Terkait',
            'nama' => '................................................',
            'nip' => '....................................',
        ];

        if ($user->isKasi()) {
            $pejabatTtd = [
                'jabatan' => $user->posisi_pekerjaan ?: ($user->seksi ? 'Kepala ' . $user->seksi : 'Kepala Seksi'),
                'nama' => $user->nama_lengkap,
                'nip' => $user->nip ?: ($user->pin ?: '-'),
            ];
        } elseif ($user->isKasudin()) {
            $pejabatTtd = [
                'jabatan' => 'Kepala Suku Dinas Kominfotik',
                'nama' => $user->nama_lengkap,
                'nip' => $user->nip ?: ($user->pin ?: '-'),
            ];
        } else {
            // PJLP atau Superadmin: cari Kasi terkait seksi
            $kasi = User::where('role', 'Kasi')
                ->where('status_user', 'Aktif')
                ->where(function ($q) use ($seksi) {
                    if ($seksi) {
                        $clean = trim(preg_replace('/^(seksi|subbagian)\s+/i', '', $seksi));
                        $q->where('seksi', $seksi)
                          ->orWhere('seksi', 'like', '%' . $clean . '%');
                    }
                })
                ->first();

            if ($kasi) {
                $pejabatTtd = [
                    'jabatan' => $kasi->posisi_pekerjaan ?: ($kasi->seksi ? 'Kepala ' . $kasi->seksi : 'Kepala Seksi'),
                    'nama' => $kasi->nama_lengkap,
                    'nip' => $kasi->nip ?: ($kasi->pin ?: '-'),
                ];
            } else {
                $kasudin = User::where('role', 'Kasudin')->where('status_user', 'Aktif')->first();
                if ($kasudin) {
                    $pejabatTtd = [
                        'jabatan' => 'Kepala Suku Dinas Kominfotik',
                        'nama' => $kasudin->nama_lengkap,
                        'nip' => $kasudin->nip ?: ($kasudin->pin ?: '-'),
                    ];
                }
            }
        }

        return [
            'records' => $records,
            'month' => $month,
            'periodeLabel' => $this->formatPeriodeLabel($month),
            'statusLabel' => $status ?: 'Semua Status',
            'seksiLabel' => $seksi ?: 'Semua Seksi',
            'printedBy' => $user,
            'printedAt' => Carbon::now()->format('d/m/Y H:i'),
            'pejabatTtd' => $pejabatTtd,
        ];
    }

    /**
     * Dapatkan logo instansi dalam format Base64 untuk disematkan pada PDF.
     */
    protected function getLogoBase64(): string
    {
        $path = public_path('images/logo-jakarta-utara.png');
        if (file_exists($path)) {
            $data = file_get_contents($path);
            return 'data:image/png;base64,' . base64_encode($data);
        }
        return '';
    }

    /**
     * Format label periode bulan dan tahun.
     */
    protected function formatPeriodeLabel(?string $month): string
    {
        if (!$month) {
            return 'Semua Periode';
        }

        try {
            return Carbon::parse($month . '-01')->translatedFormat('F Y');
        } catch (\Throwable $e) {
            return $month;
        }
    }
}
