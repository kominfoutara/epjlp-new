<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\ActivityCategory;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ActivityImportExportTest extends TestCase
{
    use RefreshDatabase;

    private User $pjlp;
    private User $kasi;
    private User $kasiOther;

    protected function setUp(): void
    {
        parent::setUp();

        $this->kasi = User::factory()->create([
            'nama_lengkap' => 'Kepala Seksi Jaringan',
            'role' => 'Kasi',
            'seksi' => 'Jaringan dan Sistem Komunikasi',
            'status_user' => 'Aktif',
        ]);

        $this->kasiOther = User::factory()->create([
            'nama_lengkap' => 'Kepala Seksi Lain',
            'role' => 'Kasi',
            'seksi' => 'Seksi Informasi dan Komunikasi Publik',
            'status_user' => 'Aktif',
        ]);

        $this->pjlp = User::factory()->create([
            'nama_lengkap' => 'Budi Santoso',
            'role' => 'PJLP',
            'seksi' => 'Jaringan dan Sistem Komunikasi',
            'posisi_pekerjaan' => 'Teknisi Jaringan',
            'status_user' => 'Aktif',
        ]);

        ActivityCategory::create([
            'nama' => 'Pemeliharaan Jaringan',
            'seksi' => 'Jaringan dan Sistem Komunikasi',
        ]);

        ActivityCategory::create([
            'nama' => 'Monitoring Server',
            'seksi' => 'Jaringan dan Sistem Komunikasi',
        ]);
    }

    public function test_pjlp_can_download_activity_excel_template(): void
    {
        $response = $this->actingAs($this->pjlp)->get(route('activity.template-excel'));

        $response->assertStatus(200);
        $response->assertHeader('Content-Disposition', 'attachment; filename=Template_Import_Aktivitas.xlsx');
    }

    public function test_pjlp_can_import_activities_from_excel(): void
    {
        // Buat file Excel temporer
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        // Header baris 1
        $sheet->fromArray([
            ['Tanggal (YYYY-MM-DD)', 'Jam Mulai (HH:MM)', 'Jam Selesai (HH:MM)', 'Kategori', 'Lokasi', 'Nama Unit', 'Uraian']
        ], null, 'A1');

        $today = Carbon::today()->toDateString();

        // Data baris 2 & 3
        $sheet->fromArray([
            [$today, '08:00', '11:30', 'Pemeliharaan Jaringan', 'Ruang Server', 'Sudin Kominfotik', 'Pemeriksaan kabel fiber optik lantai 3'],
            [$today, '13:00', '16:00', 'Monitoring Server', 'NOC', 'Sudin Kominfotik', 'Pengecekan load balancer dan backup berkala'],
        ], null, 'A2');

        $tempPath = tempnam(sys_get_temp_dir(), 'test_import_') . '.xlsx';
        $writer = new Xlsx($spreadsheet);
        $writer->save($tempPath);

        $uploadedFile = new UploadedFile($tempPath, 'aktivitas_test.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $response = $this->actingAs($this->pjlp)->post(route('activity.import-excel'), [
            'file_excel' => $uploadedFile,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('aktivitas', [
            'user_id' => $this->pjlp->id,
            'kategori' => 'Pemeliharaan Jaringan',
            'uraian' => 'Pemeriksaan kabel fiber optik lantai 3',
            'status_validasi' => 'Menunggu',
        ]);

        $this->assertDatabaseHas('aktivitas', [
            'user_id' => $this->pjlp->id,
            'kategori' => 'Monitoring Server',
            'uraian' => 'Pengecekan load balancer dan backup berkala',
            'status_validasi' => 'Menunggu',
        ]);

        if (file_exists($tempPath)) {
            @unlink($tempPath);
        }
    }

    public function test_import_skips_duplicate_activities(): void
    {
        $today = Carbon::today()->toDateString();

        // Buat aktivitas awal di database
        Activity::create([
            'no' => Carbon::parse($today)->format('dmY') . '1',
            'user_id' => $this->pjlp->id,
            'tanggal' => $today,
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '11:30:00',
            'kategori' => 'Pemeliharaan Jaringan',
            'lokasi' => 'Ruang Server',
            'nama_unit' => 'Sudin Kominfotik',
            'uraian' => 'Pemeriksaan kabel fiber optik lantai 3',
            'status_validasi' => 'Menunggu',
        ]);

        // Import file dengan 1 aktivitas duplikat dan 1 aktivitas baru
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['Tanggal', 'Jam Mulai', 'Jam Selesai', 'Kategori', 'Lokasi', 'Nama Unit', 'Uraian'],
            [$today, '08:00', '11:30', 'Pemeliharaan Jaringan', 'Ruang Server', 'Sudin Kominfotik', 'Pemeriksaan kabel fiber optik lantai 3'],
            [$today, '13:00', '16:00', 'Monitoring Server', 'NOC', 'Sudin Kominfotik', 'Monitoring server log baru'],
        ], null, 'A1');

        $tempPath = tempnam(sys_get_temp_dir(), 'test_dup_') . '.xlsx';
        $writer = new Xlsx($spreadsheet);
        $writer->save($tempPath);

        $uploadedFile = new UploadedFile($tempPath, 'dup_test.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $response = $this->actingAs($this->pjlp)->post(route('activity.import-excel'), [
            'file_excel' => $uploadedFile,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        // Pastikan hanya 1 yang duplikat tidak bertambah (total 2 aktivitas)
        $this->assertEquals(2, Activity::where('user_id', $this->pjlp->id)->count());

        if (file_exists($tempPath)) {
            @unlink($tempPath);
        }
    }

    public function test_import_rejects_invalid_category_or_missing_fields(): void
    {
        $today = Carbon::today()->toDateString();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['Tanggal', 'Jam Mulai', 'Jam Selesai', 'Kategori', 'Lokasi', 'Nama Unit', 'Uraian'],
            [$today, '08:00', '11:30', 'Kategori Ngawur Tidak Terdaftar', 'Ruang Server', 'Sudin Kominfotik', 'Pemeriksaan kabel'],
        ], null, 'A1');

        $tempPath = tempnam(sys_get_temp_dir(), 'test_invalid_') . '.xlsx';
        $writer = new Xlsx($spreadsheet);
        $writer->save($tempPath);

        $uploadedFile = new UploadedFile($tempPath, 'invalid_test.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $response = $this->actingAs($this->pjlp)->post(route('activity.import-excel'), [
            'file_excel' => $uploadedFile,
        ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors(['import_errors']);

        if (file_exists($tempPath)) {
            @unlink($tempPath);
        }
    }

    public function test_pjlp_can_export_monthly_report_pdf(): void
    {
        $month = Carbon::now()->format('Y-m');

        Activity::create([
            'no' => Carbon::now()->format('dmY') . '1',
            'user_id' => $this->pjlp->id,
            'tanggal' => Carbon::now()->toDateString(),
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '16:00:00',
            'kategori' => 'Pemeliharaan Jaringan',
            'uraian' => 'Melakukan pemeliharaan rutin jaringan',
            'status_validasi' => 'Disetujui',
        ]);

        $response = $this->actingAs($this->pjlp)->get(route('activity.laporan.pdf', [
            'bulan' => $month,
        ]));

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_pjlp_and_kasi_can_export_monthly_report_excel(): void
    {
        $month = Carbon::now()->format('Y-m');

        Activity::create([
            'no' => Carbon::now()->format('dmY') . '1',
            'user_id' => $this->pjlp->id,
            'tanggal' => Carbon::now()->toDateString(),
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '16:00:00',
            'kategori' => 'Pemeliharaan Jaringan',
            'uraian' => 'Melakukan pemeliharaan rutin jaringan',
            'status_validasi' => 'Disetujui',
        ]);

        // PJLP export
        $responsePjlp = $this->actingAs($this->pjlp)->get(route('activity.laporan.excel', [
            'bulan' => $month,
        ]));
        $responsePjlp->assertStatus(200);
        $responsePjlp->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        // Kasi in same seksi export
        $responseKasi = $this->actingAs($this->kasi)->get(route('activity.laporan.excel', [
            'user' => $this->pjlp->id,
            'bulan' => $month,
        ]));
        $responseKasi->assertStatus(200);
        $responseKasi->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        // Kasi from other seksi is forbidden
        $responseKasiOther = $this->actingAs($this->kasiOther)->get(route('activity.laporan.excel', [
            'user' => $this->pjlp->id,
            'bulan' => $month,
        ]));
        $responseKasiOther->assertStatus(403);
    }
}
