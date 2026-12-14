<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Bulanan Kinerja PJLP - {{ $pjlp->nama_lengkap }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 0.8cm 1.2cm 1.2cm 1.2cm;
        }
        body {
            font-size: 9.5pt;
            font-family: Arial, Helvetica, sans-serif;
            color: #1e293b;
            margin: 0;
            padding: 0;
            line-height: 1.35;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        .header-table {
            width: 100%;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 6px;
            margin-bottom: 12px;
        }
        .header-table td {
            vertical-align: middle;
            border: 0;
            padding: 0;
        }
        .header-logo {
            width: 70px;
            text-align: center;
        }
        .header-logo img {
            width: 60px;
            height: auto;
        }
        .header-text {
            text-align: center;
        }
        .header-text h3 {
            margin: 0;
            font-size: 10pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #0f172a;
        }
        .header-text h2 {
            margin: 2px 0;
            font-size: 11pt;
            font-weight: 900;
            text-transform: uppercase;
            color: #0f172a;
        }
        .header-text p {
            margin: 0;
            font-size: 7.5pt;
            color: #475569;
        }
        .meta-table {
            width: 100%;
            margin-bottom: 12px;
            font-size: 9pt;
        }
        .meta-table td {
            border: 0;
            padding: 2.5px 0;
            vertical-align: top;
        }
        .section-title {
            font-size: 9.5pt;
            font-weight: bold;
            margin-top: 10px;
            margin-bottom: 4px;
            color: #0f172a;
        }
        table.grid-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 8.5pt;
            margin-bottom: 10px;
        }
        table.grid-table th {
            background-color: #1e3a8a;
            color: #ffffff;
            font-weight: bold;
            text-transform: uppercase;
            font-size: 8pt;
            border: 1px solid #0f172a;
            padding: 5px 6px;
            text-align: center;
        }
        table.grid-table td {
            border: 1px solid #94a3b8;
            padding: 4.5px 6px;
            vertical-align: middle;
        }
        table.grid-table tr.total-row td {
            font-weight: bold;
            background-color: #f1f5f9;
        }
        .box-container {
            width: 100%;
            border: 1px solid #94a3b8;
            margin-bottom: 10px;
            page-break-inside: avoid;
        }
        .box-header {
            background-color: #f1f5f9;
            font-weight: bold;
            text-align: center;
            padding: 4px;
            font-size: 8.5pt;
            border-bottom: 1px solid #94a3b8;
        }
        .box-body {
            padding: 6px 8px;
            font-size: 8.5pt;
            min-height: 40px;
            line-height: 1.4;
        }
        .ttd-table {
            width: 100%;
            margin-top: 25px;
            page-break-inside: avoid;
        }
        .ttd-table td {
            border: 0;
            text-align: center;
            vertical-align: top;
            font-size: 9pt;
            line-height: 1.3;
        }
        .page-break {
            page-break-before: always;
        }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .link-attachment {
            color: #1d4ed8;
            text-decoration: underline;
            font-size: 7.5pt;
            display: inline-block;
            margin-right: 4px;
        }
        .status-badge {
            font-size: 7pt;
            font-weight: bold;
            padding: 1.5px 4px;
            border-radius: 3px;
            display: inline-block;
            text-transform: uppercase;
        }
        .status-disetujui, .status-diterima {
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
    </style>
</head>
<body>

    <!-- ======================================================== -->
    <!-- HALAMAN 1: REKAPITULASI, CATATAN BULANAN & PENGESAHAN   -->
    <!-- ======================================================== -->

    <table class="header-table">
        <tr>
            <td class="header-logo">
                @if(!empty($logoBase64))
                    <img src="{{ $logoBase64 }}" alt="Logo DKI">
                @endif
            </td>
            <td class="header-text">
                <h3>Pemerintah Provinsi Daerah Khusus Ibukota Jakarta</h3>
                <h2>Suku Dinas Komunikasi, Informatika dan Statistik<br>Kota Administrasi Jakarta Utara</h2>
                <p>Jl. Laksamana Yos Sudarso No. 27-29, Kantor Walikota Jakarta Utara Blok P Lt. 2 Telp. 021-43935105, Jakarta Utara 14320</p>
            </td>
        </tr>
    </table>

    <div style="text-align: center; margin-bottom: 10px;">
        <h3 style="margin: 0; font-size: 11pt; font-weight: bold; text-transform: uppercase; text-decoration: underline;">
            LAPORAN BULANAN KINERJA PENYEDIA JASA LAINNYA PERORANGAN (PJLP)
        </h3>
        <p style="margin: 2px 0 0 0; font-size: 8.5pt; color: #475569;">
            Periode: <strong>{{ $periodeLabel }}</strong>
        </p>
    </div>

    <!-- Identitas Pegawai -->
    <table class="meta-table">
        <tr>
            <td width="130"><strong>Kepada Yth.</strong></td>
            <td width="10">:</td>
            <td>Kepala Suku Dinas Kominfotik Kota Administrasi Jakarta Utara</td>
        </tr>
        <tr>
            <td><strong>Perihal</strong></td>
            <td>:</td>
            <td>Laporan Hasil Pekerjaan Bulanan PJLP</td>
        </tr>
        <tr>
            <td>Nama Lengkap</td>
            <td>:</td>
            <td><strong>{{ $pjlp->nama_lengkap }}</strong></td>
        </tr>
        <tr>
            <td>ID / PIN / NIK</td>
            <td>:</td>
            <td>{{ $pjlp->no_registrasi ?: ($pjlp->pin ?: '-') }} / NIK: {{ $pjlp->nik ?: '-' }}</td>
        </tr>
        <tr>
            <td>Seksi / Satker</td>
            <td>:</td>
            <td>{{ $pjlp->seksi ?: 'Suku Dinas Kominfotik Jakarta Utara' }}</td>
        </tr>
        <tr>
            <td>Posisi Pekerjaan</td>
            <td>:</td>
            <td>{{ $pjlp->posisi_pekerjaan ?: ($pjlp->role ?: 'PJLP') }}</td>
        </tr>
    </table>

    <!-- Resume Aktivitas -->
    <div class="section-title">I. Resume Capaian Aktivitas Harian</div>
    <table class="grid-table">
        <thead>
            <tr>
                <th width="35">No</th>
                <th>Kategori Pelayanan / Tugas</th>
                <th width="65">Total</th>
                <th width="75">Diterima</th>
                <th width="75">Menunggu</th>
                <th width="65">Ditolak</th>
            </tr>
        </thead>
        <tbody>
            @php
                $totAll = 0; $totApp = 0; $totWait = 0; $totRej = 0;
            @endphp
            @forelse($resume as $idx => $r)
                @php
                    $totAll += $r['total'];
                    $totApp += $r['disetujui'];
                    $totWait += $r['menunggu'];
                    $totRej += $r['ditolak'];
                @endphp
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td>{{ $r['kategori'] }}</td>
                    <td class="text-center"><strong>{{ $r['total'] }}</strong></td>
                    <td class="text-center" style="color: #15803d;">{{ $r['disetujui'] }}</td>
                    <td class="text-center" style="color: #b45309;">{{ $r['menunggu'] }}</td>
                    <td class="text-center" style="color: #be123c;">{{ $r['ditolak'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="text-center" style="padding: 10px; color: #64748b;">
                        Belum ada aktivitas yang dicatat pada periode ini.
                    </td>
                </tr>
            @endforelse
            <tr class="total-row">
                <td colspan="2" class="text-center">TOTAL KESELURUHAN</td>
                <td class="text-center">{{ $totAll }}</td>
                <td class="text-center" style="color: #15803d;">{{ $totApp }}</td>
                <td class="text-center" style="color: #b45309;">{{ $totWait }}</td>
                <td class="text-center" style="color: #be123c;">{{ $totRej }}</td>
            </tr>
        </tbody>
    </table>

    <p style="margin: 0 0 10px 0; font-size: 7.5pt; color: #64748b; font-style: italic;">
        * Catatan: Seluruh rincian pekerjaan dan dokumentasi swafoto/lampiran telah tersimpan dan terverifikasi secara elektronik pada sistem e-PJLP Suku Dinas Kominfotik Kota Administrasi Jakarta Utara.
    </p>

    <!-- Catatan Laporan Bulanan (Analisa & Rekomendasi) -->
    <div class="section-title">II. Evaluasi & Catatan Kinerja Bulanan</div>
    
    <div class="box-container">
        <div class="box-header">Analisa dan Kesimpulan Pekerjaan</div>
        <div class="box-body">
            @if(!empty($monthlyReport?->analisa_kesimpulan))
                {!! nl2br(e($monthlyReport->analisa_kesimpulan)) !!}
            @else
                <span style="color: #94a3b8; font-style: italic;">Tidak ada catatan analisa dan kesimpulan untuk periode ini.</span>
            @endif
        </div>
    </div>

    <div class="box-container">
        <div class="box-header">Rekomendasi Pekerjaan</div>
        <div class="box-body">
            @if(!empty($monthlyReport?->rekomendasi))
                {!! nl2br(e($monthlyReport->rekomendasi)) !!}
            @else
                <span style="color: #94a3b8; font-style: italic;">Tidak ada rekomendasi pekerjaan untuk periode ini.</span>
            @endif
        </div>
    </div>

    <!-- Tanda Tangan -->
    <table class="ttd-table">
        <tr>
            <td width="50%">
                Mengetahui,<br>
                <strong>Kepala Seksi {{ $pjlp->seksi ?: 'Terkait' }}</strong><br>
                Suku Dinas Kominfotik Kota Adm. Jakarta Utara<br><br><br><br><br>
                <u><strong>{{ $kasi?->nama_lengkap ?: '......................................................' }}</strong></u><br>
                NIP/NRK. {{ $kasi?->nrk ?: ($kasi?->nik ?: '..........................................') }}
            </td>
            <td width="50%">
                Jakarta, {{ $tanggalTtd }}<br>
                Yang Membuat Laporan,<br>
                <strong>Tenaga Penyedia Jasa Lainnya Perorangan</strong><br><br><br><br><br>
                <u><strong>{{ $pjlp->nama_lengkap }}</strong></u><br>
                NIK. {{ $pjlp->nik ?: '-' }} / PIN: {{ $pjlp->pin ?: '-' }}
            </td>
        </tr>
    </table>

    <!-- ======================================================== -->
    <!-- HALAMAN 2: RINCIAN AKTIVITAS HARIAN LENGKAP             -->
    <!-- ======================================================== -->
    <div class="page-break"></div>

    <div style="text-align: center; margin-bottom: 12px;">
        <h3 style="margin: 0; font-size: 10.5pt; font-weight: bold; text-transform: uppercase;">
            RINCIAN AKTIVITAS HARIAN PEGAWAI
        </h3>
        <p style="margin: 2px 0 0 0; font-size: 8pt; color: #475569;">
            Pegawai: <strong>{{ $pjlp->nama_lengkap }}</strong> (PIN: {{ $pjlp->pin ?: '-' }}) • Periode: {{ $periodeLabel }}
        </p>
    </div>

    <table class="grid-table" style="font-size: 7.5pt;">
        <thead>
            <tr>
                <th width="24">No</th>
                <th width="65">Tanggal</th>
                <th width="60">Waktu</th>
                <th width="85">Kategori</th>
                <th width="80">Lokasi / Unit</th>
                <th>Uraian Tugas & Lampiran Dokumentasi</th>
                <th width="55">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($activities as $i => $act)
                @php
                    $lampiranStr = $act->lampiran;
                    $files = !empty($lampiranStr) ? array_filter(array_map('trim', explode(',', $lampiranStr))) : [];
                    $jam = ($act->jam_mulai && $act->jam_selesai)
                        ? substr($act->jam_mulai, 0, 5) . ' - ' . substr($act->jam_selesai, 0, 5)
                        : '-';
                    $lokasiUnit = $act->lokasi ?: '-';
                    if ($act->nama_unit) {
                        $lokasiUnit .= ' (' . $act->nama_unit . ')';
                    }
                @endphp
                <tr>
                    <td class="text-center">{{ $i + 1 }}</td>
                    <td class="text-center">{{ \Carbon\Carbon::parse($act->tanggal)->translatedFormat('d/m/Y') }}</td>
                    <td class="text-center">{{ $jam }}</td>
                    <td>{{ $act->kategori }}</td>
                    <td>{{ $lokasiUnit }}</td>
                    <td>
                        <div style="line-height: 1.35;">{{ $act->uraian }}</div>
                        @if(!empty($files))
                            <div style="margin-top: 4px; padding-top: 3px; border-top: 1px dashed #cbd5e1; font-size: 7pt;">
                                <strong style="color: #475569;">Lampiran:</strong>
                                @foreach($files as $fIdx => $f)
                                    @php
                                        $fClean = explode('?', $f)[0];
                                        $ext = strtolower(pathinfo($fClean, PATHINFO_EXTENSION));
                                        $isPdf = $ext === 'pdf';
                                        $viewUrl = route('activity.lampiran.view', ['filename' => $fClean]);
                                    @endphp
                                    <a href="{{ $viewUrl }}" target="_blank" class="link-attachment" title="Buka berkas di jendela baru">
                                        [{{ $isPdf ? 'PDF' : 'Foto ' . ($fIdx + 1) }}]
                                    </a>
                                @endforeach
                            </div>
                        @endif
                        @if($act->status_validasi === 'Ditolak' && $act->catatan)
                            <div style="margin-top: 3px; color: #be123c; font-size: 6.5pt; font-style: italic;">
                                Catatan: {{ $act->catatan }}
                            </div>
                        @endif
                    </td>
                    <td class="text-center">
                        <span class="status-badge status-{{ strtolower($act->status_validasi) }}">
                            {{ $act->status_validasi }}
                        </span>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="text-center" style="padding: 10px; color: #64748b;">
                        Tidak ada aktivitas yang tercatat pada rentang tanggal ini.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

</body>
</html>
