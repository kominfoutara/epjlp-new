<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Rekapitulasi Penugasan Dinas Luar</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 1.0cm 1.2cm 1.4cm 1.2cm;
        }
        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            color: #1e293b;
            font-size: 8pt;
            line-height: 1.35;
            margin: 0;
            padding: 0;
        }
        .header {
            text-align: center;
            border-bottom: 3px double #0f172a;
            padding-bottom: 6px;
            margin-bottom: 10px;
        }
        .header table {
            width: 100%;
            border-collapse: collapse;
        }
        .header td.logo {
            width: 60px;
            vertical-align: middle;
            text-align: center;
        }
        .header td.logo img {
            width: 52px;
            height: auto;
        }
        .header td.text {
            text-align: center;
            vertical-align: middle;
        }
        .header h3 {
            margin: 0;
            font-size: 10pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #0f172a;
        }
        .header h2 {
            margin: 1px 0;
            font-size: 12pt;
            font-weight: 900;
            text-transform: uppercase;
            color: #0f172a;
        }
        .header p {
            margin: 0;
            font-size: 7.5pt;
            color: #475569;
        }
        .title-box {
            text-align: center;
            margin-bottom: 10px;
        }
        .title-box h1 {
            font-size: 11pt;
            font-weight: 800;
            text-transform: uppercase;
            margin: 0 0 2px 0;
            color: #0f172a;
        }
        .title-box p {
            margin: 0;
            font-size: 8pt;
            color: #64748b;
        }
        .meta-table {
            width: 100%;
            margin-bottom: 8px;
            font-size: 8pt;
        }
        .meta-table td {
            padding: 1.5px 0;
        }
        
        .stats-summary {
            width: 100%;
            margin-bottom: 10px;
            border-collapse: collapse;
        }
        .stats-summary td {
            padding: 4px 8px;
            text-align: center;
            border: 1px solid #cbd5e1;
            font-size: 7.5pt;
        }
        .stats-total { background-color: #f1f5f9; font-weight: bold; }
        .stats-disetujui { background-color: #ecfdf5; color: #047857; font-weight: bold; }
        .stats-menunggu { background-color: #fffbeb; color: #b45309; font-weight: bold; }
        .stats-ditolak { background-color: #fff1f2; color: #be123c; font-weight: bold; }

        table.data-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 7.5pt;
        }
        table.data-table th {
            background-color: #1e3a8a;
            color: #ffffff;
            font-weight: bold;
            text-transform: uppercase;
            font-size: 7pt;
            border: 1px solid #0f172a;
            padding: 6px 4px;
            text-align: center;
            vertical-align: middle;
        }
        table.data-table td {
            border: 1px solid #cbd5e1;
            padding: 5px 4px;
            vertical-align: top;
        }
        table.data-table tr:nth-child(even) {
            background-color: #f8fafc;
        }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .font-mono { font-family: 'Courier New', Courier, monospace; }
        .font-bold { font-weight: bold; }
        .text-muted { color: #94a3b8; font-style: italic; }

        /* Badges status */
        .status-badge {
            font-size: 6.5pt;
            font-weight: bold;
            padding: 2px 6px;
            border-radius: 4px;
            display: inline-block;
            text-transform: uppercase;
        }
        .status-disetujui {
            background-color: #dcfce7;
            color: #15803d;
            border: 1px solid #86efac;
        }
        .status-menunggu {
            background-color: #fef3c7;
            color: #b45309;
            border: 1px solid #fde68a;
        }
        .status-ditolak {
            background-color: #ffe4e6;
            color: #be123c;
            border: 1px solid #fecdd3;
        }

        .tipe-badge {
            font-size: 6.5pt;
            font-weight: bold;
            padding: 2px 5px;
            border-radius: 3px;
            display: inline-block;
            background-color: #e0f2fe;
            color: #0369a1;
            border: 1px solid #bae6fd;
        }

        .link-item {
            color: #1d4ed8;
            text-decoration: underline;
            font-weight: bold;
            font-size: 6.8pt;
            display: block;
            margin-top: 1px;
        }
        .link-pdf {
            color: #b91c1c;
            text-decoration: underline;
            font-weight: bold;
            font-size: 6.8pt;
            display: block;
            margin-top: 1px;
        }

        /* Tanda Tangan */
        .signature-section {
            margin-top: 15px;
            width: 100%;
            page-break-inside: avoid;
        }
        .signature-table {
            width: 100%;
            border-collapse: collapse;
        }
        .signature-box {
            text-align: center;
            width: 40%;
        }
    </style>
</head>
<body>
    <!-- KOP SURAT RESMI -->
    <div class="header">
        <table>
            <tr>
                <td class="logo">
                    @if(!empty($logoBase64))
                        <img src="{{ $logoBase64 }}" alt="Logo DKI">
                    @endif
                </td>
                <td class="text">
                    <h3>Pemerintah Provinsi Daerah Khusus Ibukota Jakarta</h3>
                    <h2>Suku Dinas Komunikasi, Informatika dan Statistik<br>Kota Administrasi Jakarta Utara</h2>
                    <p>Jl. Laksamana Yos Sudarso No. 27-29, Kantor Walikota Jakarta Utara Blok P Lt. 2 Telp. 021-43935105, Jakarta Utara 14320</p>
                </td>
            </tr>
        </table>
    </div>

    <!-- JUDUL LAPORAN -->
    <div class="title-box">
        <h1>REKAPITULASI PENUGASAN DINAS LUAR (DL)</h1>
        <p>Laporan Pemantauan Presensi Geotagging & Penugasan Lapangan Pegawai</p>
    </div>

    <!-- INFORMASI METADATA LAPORAN -->
    <table class="meta-table">
        <tr>
            <td style="width: 12%; font-weight: bold;">Periode</td>
            <td style="width: 38%;">: {{ $periodeLabel }}</td>
            <td style="width: 14%; font-weight: bold;">Total Data</td>
            <td style="width: 36%;">: {{ count($records) }} Penugasan</td>
        </tr>
        <tr>
            <td style="font-weight: bold;">Seksi / Satker</td>
            <td>: {{ $seksiLabel }}</td>
            <td style="font-weight: bold;">Status Filter</td>
            <td>: {{ $statusLabel }}</td>
        </tr>
        <tr>
            <td style="font-weight: bold;">Dicetak Oleh</td>
            <td>: {{ $printedBy->nama_lengkap ?? $printedBy->name }} ({{ $printedBy->role }})</td>
            <td style="font-weight: bold;">Waktu Unduh</td>
            <td>: {{ $printedAt }} WIB</td>
        </tr>
    </table>

    <!-- RINGKASAN STATISTIK -->
    <table class="stats-summary">
        <tr>
            <td class="stats-total">TOTAL: {{ count($records) }}</td>
            <td class="stats-disetujui">DISETUJUI: {{ $records->where('status_verifikasi', 'Disetujui')->count() }}</td>
            <td class="stats-menunggu">MENUNGGU: {{ $records->where('status_verifikasi', 'Menunggu')->count() }}</td>
            <td class="stats-ditolak">DITOLAK: {{ $records->where('status_verifikasi', 'Ditolak')->count() }}</td>
        </tr>
    </table>

    <!-- TABEL DATA DINAS LUAR -->
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 25px;">No</th>
                <th style="width: 120px;">Pegawai PJLP</th>
                <th style="width: 105px;">Seksi / Bidang</th>
                <th style="width: 80px;">Waktu & Tipe</th>
                <th style="width: 170px;">Uraian Penugasan</th>
                <th style="width: 140px;">Lokasi & Titik GPS</th>
                <th style="width: 90px;">Bukti Lapangan</th>
                <th style="width: 75px;">Status</th>
                <th style="width: 110px;">Verifikator</th>
            </tr>
        </thead>
        <tbody>
            @forelse($records as $idx => $dl)
                <tr>
                    <td class="text-center font-bold">{{ $idx + 1 }}</td>
                    <td>
                        <strong style="color: #0f172a; font-size: 7.5pt;">{{ $dl->user->nama_lengkap ?? '-' }}</strong>
                        @if(!empty($dl->user->pin))
                            <br><span class="font-mono text-muted">PIN: {{ $dl->user->pin }}</span>
                        @endif
                    </td>
                    <td>{{ $dl->user->seksi ?? '-' }}</td>
                    <td class="text-center">
                        <span class="tipe-badge">{{ $dl->tipe }}</span>
                        <div class="font-mono" style="margin-top: 3px; font-size: 6.8pt; color: #475569;">
                            {{ $dl->tanggal_selesai ? $dl->waktu->format('d/m/Y') . ' s.d. ' . $dl->tanggal_selesai->format('d/m/Y') : ($dl->waktu ? $dl->waktu->format('d/m/Y H:i') . ' WIB' : '-') }}
                        </div>
                    </td>
                    <td>
                        <div style="line-height: 1.35;">{{ $dl->keterangan ?? '-' }}</div>
                    </td>
                    <td>
                        <div style="font-size: 7pt; color: #334155; line-height: 1.3;">
                            {{ $dl->alamat ?: '-' }}
                        </div>
                        @if($dl->latitude && $dl->longitude)
                            <div class="font-mono" style="margin-top: 2px; font-size: 6.5pt; color: #0284c7;">
                                GPS: {{ number_format($dl->latitude, 6) }}, {{ number_format($dl->longitude, 6) }}
                            </div>
                        @endif
                    </td>
                    <td class="text-center">
                        @if($dl->foto_url)
                            <a href="{{ $dl->foto_url }}" class="link-item" target="_blank" rel="noopener noreferrer">
                                📷 Swafoto ↗
                            </a>
                        @else
                            <span class="text-muted">-</span>
                        @endif

                        @if($dl->berkas_pdf_url)
                            <a href="{{ $dl->berkas_pdf_url }}" class="link-pdf" target="_blank" rel="noopener noreferrer">
                                📄 Dokumen PDF ↗
                            </a>
                        @endif
                    </td>
                    <td class="text-center">
                        @if($dl->status_verifikasi === 'Disetujui')
                            <span class="status-badge status-disetujui">Disetujui</span>
                        @elseif($dl->status_verifikasi === 'Ditolak')
                            <span class="status-badge status-ditolak">Ditolak</span>
                        @else
                            <span class="status-badge status-menunggu">Menunggu</span>
                        @endif
                    </td>
                    <td>
                        @if($dl->verifier)
                            <strong>{{ $dl->verifier->nama_lengkap }}</strong>
                            @if($dl->verified_at)
                                <br><span class="font-mono text-muted" style="font-size: 6.5pt;">
                                    {{ \Carbon\Carbon::parse($dl->verified_at)->format('d/m/Y H:i') }}
                                </span>
                            @endif
                        @else
                            <span class="text-muted">-</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="text-center text-muted" style="padding: 20px;">
                        Tidak ada catatan penugasan dinas luar pada kriteria dan periode yang dipilih.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <!-- LEMBAR PENGESAHAN / TANDA TANGAN -->
    <div class="signature-section">
        <table class="signature-table">
            <tr>
                <td style="width: 55%;"></td>
                <td class="signature-box">
                    <p style="margin: 0 0 2px 0;">Jakarta, {{ \Carbon\Carbon::now()->translatedFormat('d F Y') }}</p>
                    <p style="font-weight: bold; margin: 0 0 45px 0;">
                        {{ $pejabatTtd['jabatan'] ?? 'Kepala Seksi Terkait' }}
                    </p>
                    <p style="font-weight: bold; text-decoration: underline; margin: 0;">
                        {{ $pejabatTtd['nama'] ?? '................................................' }}
                    </p>
                    <p style="margin: 2px 0 0 0; font-size: 7.5pt;">
                        NIP. {{ $pejabatTtd['nip'] ?? '....................................' }}
                    </p>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
