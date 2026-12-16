<?php

namespace Tests\Feature;

use App\Models\DinasLuar;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DinasLuarExportTest extends TestCase
{
    use RefreshDatabase;

    private User $pjlp;
    private User $pjlpOther;
    private User $kasi;
    private User $kasudin;
    private User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->kasi = User::factory()->create([
            'nama_lengkap' => 'Ahmad Kasi Jaringan',
            'role' => 'Kasi',
            'seksi' => 'Jaringan dan Sistem Komunikasi',
            'posisi_pekerjaan' => 'Kepala Seksi Jaringan dan Sistem Komunikasi',
            'status_user' => 'Aktif',
        ]);

        $this->pjlp = User::factory()->create([
            'nama_lengkap' => 'Budi Santoso',
            'role' => 'PJLP',
            'seksi' => 'Jaringan dan Sistem Komunikasi',
            'posisi_pekerjaan' => 'Teknisi Jaringan',
            'status_user' => 'Aktif',
            'pin' => 'PJLP-001',
        ]);

        $this->pjlpOther = User::factory()->create([
            'nama_lengkap' => 'Citra Lestari',
            'role' => 'PJLP',
            'seksi' => 'Seksi Informasi dan Komunikasi Publik',
            'posisi_pekerjaan' => 'Pengelola Konten',
            'status_user' => 'Aktif',
            'pin' => 'PJLP-002',
        ]);

        $this->kasudin = User::factory()->create([
            'nama_lengkap' => 'Drs. Hendra Kasudin',
            'role' => 'Kasudin',
            'status_user' => 'Aktif',
        ]);

        $this->superadmin = User::factory()->create([
            'nama_lengkap' => 'Superadmin IT',
            'role' => 'Superadmin',
            'status_user' => 'Aktif',
        ]);

        // Buat data dinas luar
        DinasLuar::create([
            'user_id' => $this->pjlp->id,
            'tipe' => 'DL PENUH',
            'keterangan' => 'Penanganan jaringan fiber optik putus di Kantor Kecamatan Koja',
            'status_verifikasi' => 'Disetujui',
            'verified_by' => $this->kasi->id,
            'verified_at' => Carbon::now(),
            'latitude' => -6.123456,
            'longitude' => 106.876543,
            'alamat' => 'Jl. Yos Sudarso No. 27, Koja, Jakarta Utara',
            'waktu' => Carbon::now(),
        ]);

        DinasLuar::create([
            'user_id' => $this->pjlpOther->id,
            'tipe' => 'DL AWAL',
            'keterangan' => 'Liputan dokumentasi peresmian RPTRA',
            'status_verifikasi' => 'Menunggu',
            'latitude' => -6.134567,
            'longitude' => 106.887654,
            'alamat' => 'RPTRA Sunter Jaya, Jakarta Utara',
            'waktu' => Carbon::now(),
        ]);
    }

    public function test_guest_cannot_access_dinas_luar_export_endpoints(): void
    {
        $this->get(route('dinas-luar.export.excel'))->assertRedirect('/login');
        $this->get(route('dinas-luar.export.pdf'))->assertRedirect('/login');
    }

    public function test_pjlp_can_export_their_own_dinas_luar_to_excel_and_pdf(): void
    {
        $month = Carbon::now()->format('Y-m');

        // Test Export Excel
        $responseExcel = $this->actingAs($this->pjlp)->get(route('dinas-luar.export.excel', [
            'bulan' => $month,
        ]));
        $responseExcel->assertStatus(200);
        $responseExcel->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        // Test Export PDF
        $responsePdf = $this->actingAs($this->pjlp)->get(route('dinas-luar.export.pdf', [
            'bulan' => $month,
        ]));
        $responsePdf->assertStatus(200);
        $responsePdf->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_kasi_can_export_dinas_luar_for_their_seksi(): void
    {
        $month = Carbon::now()->format('Y-m');

        // Kasi Jaringan export Excel
        $responseExcel = $this->actingAs($this->kasi)->get(route('dinas-luar.export.excel', [
            'bulan' => $month,
        ]));
        $responseExcel->assertStatus(200);
        $responseExcel->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        // Kasi Jaringan export PDF
        $responsePdf = $this->actingAs($this->kasi)->get(route('dinas-luar.export.pdf', [
            'bulan' => $month,
        ]));
        $responsePdf->assertStatus(200);
        $responsePdf->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_kasudin_and_superadmin_can_export_dinas_luar_across_seksi(): void
    {
        // Kasudin export PDF
        $responseKasudin = $this->actingAs($this->kasudin)->get(route('dinas-luar.export.pdf', [
            'bulan' => 'all',
        ]));
        $responseKasudin->assertStatus(200);
        $responseKasudin->assertHeader('Content-Type', 'application/pdf');

        // Superadmin export Excel
        $responseSuperadmin = $this->actingAs($this->superadmin)->get(route('dinas-luar.export.excel', [
            'bulan' => 'all',
            'status' => 'Disetujui',
        ]));
        $responseSuperadmin->assertStatus(200);
        $responseSuperadmin->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }
}
