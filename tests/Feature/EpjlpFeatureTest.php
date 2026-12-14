<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\ActivityCategory;
use App\Models\Attendance;
use App\Models\DinasLuar;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EpjlpFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');
        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_username(): void
    {
        $response = $this->post('/login', [
            'email' => 'admin1',
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_dashboard_accessible_by_authenticated_user(): void
    {
        $user = User::where('username', 'admin1')->first();

        $response = $this->actingAs($user)->get('/dashboard');
        $response->assertStatus(200);
    }

    public function test_pjlp_can_create_activity(): void
    {
        Storage::fake('public');
        $pjlp = User::where('username', 'ikhwan')->first();

        $response = $this->actingAs($pjlp)->post('/aktivitas', [
            'tanggal' => now()->toDateString(),
            'jam_mulai' => '08:00',
            'jam_selesai' => '16:00',
            'kategori' => 'Monitoring Server',
            'lokasi' => 'Ruang Server Kominfotik',
            'uraian' => 'Melakukan monitoring rutin suhu dan resource server.',
            'lampiran' => [
                UploadedFile::fake()->image('bukti_kegiatan.jpg'),
            ],
        ]);

        $response->assertSessionHas('success');
        $this->assertDatabaseHas('aktivitas', [
            'user_id' => $pjlp->id,
            'kategori' => 'Monitoring Server',
            'status_validasi' => 'Menunggu',
        ]);
    }

    public function test_activity_creation_requires_uraian_and_lampiran(): void
    {
        Storage::fake('public');
        $pjlp = User::where('username', 'ikhwan')->first();

        // 1. Validasi Uraian Tugas wajib diisi
        $responseNoUraian = $this->actingAs($pjlp)->post('/aktivitas', [
            'tanggal' => now()->toDateString(),
            'jam_mulai' => '08:00',
            'jam_selesai' => '16:00',
            'kategori' => 'Monitoring Server',
            'lokasi' => 'Ruang Server Kominfotik',
            'uraian' => '',
            'lampiran' => [
                UploadedFile::fake()->image('bukti.jpg'),
            ],
        ]);
        $responseNoUraian->assertSessionHasErrors(['uraian']);

        // 2. Validasi Lampiran wajib diisi
        $responseNoLampiran = $this->actingAs($pjlp)->post('/aktivitas', [
            'tanggal' => now()->toDateString(),
            'jam_mulai' => '08:00',
            'jam_selesai' => '16:00',
            'kategori' => 'Monitoring Server',
            'lokasi' => 'Ruang Server Kominfotik',
            'uraian' => 'Melakukan pemeliharaan server.',
            'lampiran' => [],
        ]);
        $responseNoLampiran->assertSessionHasErrors(['lampiran']);
    }

    public function test_pjlp_can_submit_dinas_luar(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $pjlp = User::where('username', 'ikhwan')->first();
        // Swafoto kehadiran kamera (wajib) & berkas dokumen PDF penugasan (opsional)
        $fakePhoto = \Illuminate\Http\UploadedFile::fake()->image('swafoto.jpg');
        $fakePdf = \Illuminate\Http\UploadedFile::fake()->create('spt_dinas_luar.pdf', 500, 'application/pdf');

        $response = $this->actingAs($pjlp)->post('/dinas-luar', [
            'tipe' => 'DL PENUH',
            'alamat' => 'Gedung Walikota Jakarta Utara',
            'latitude' => -6.1214,
            'longitude' => 106.8926,
            'keterangan' => 'Penugasan live streaming rapat koordinasi',
            'foto' => $fakePhoto,
            'berkas_pdf' => $fakePdf,
        ]);

        $response->assertSessionHas('success');
        $this->assertDatabaseHas('dinas_luar', [
            'user_id' => $pjlp->id,
            'tipe' => 'DL PENUH',
            'status_verifikasi' => 'Menunggu',
        ]);
        $dl = DinasLuar::where('user_id', $pjlp->id)->latest()->first();
        $this->assertNotNull($dl->foto);
        $this->assertNotNull($dl->berkas_pdf);
    }

    public function test_pjlp_can_upload_dinas_luar_pdf_above_10mb_with_auto_compress(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $pjlp = User::where('username', 'ikhwan')->first();
        $fakePhoto = \Illuminate\Http\UploadedFile::fake()->image('swafoto.jpg');
        // Berkas dokumen PDF 12MB (di atas 10MB)
        $largePdf = \Illuminate\Http\UploadedFile::fake()->create('large_spt.pdf', 12288, 'application/pdf');

        $response = $this->actingAs($pjlp)->post('/dinas-luar', [
            'tipe' => 'DL AWAL',
            'latitude' => -6.1214,
            'longitude' => 106.8926,
            'keterangan' => 'Unggah berkas PDF penugasan lapangan >10MB dengan swafoto',
            'foto' => $fakePhoto,
            'berkas_pdf' => $largePdf,
        ]);

        $response->assertSessionHas('success');
        $this->assertDatabaseHas('dinas_luar', [
            'user_id' => $pjlp->id,
            'tipe' => 'DL AWAL',
            'status_verifikasi' => 'Menunggu',
        ]);
        $dl = DinasLuar::where('user_id', $pjlp->id)->latest()->first();
        $this->assertNotNull($dl->foto);
        $this->assertNotNull($dl->berkas_pdf);
    }

    public function test_pjlp_can_submit_dinas_luar_without_swafoto_when_gps_present(): void
    {
        $pjlp = User::where('username', 'ikhwan')->first();

        // Swafoto sekarang opsional, asalkan lokasi GPS ada maka pengajuan berhasil
        $response = $this->actingAs($pjlp)->post('/dinas-luar', [
            'tipe' => 'DL PENUH',
            'alamat' => 'Gedung Walikota Jakarta Utara',
            'latitude' => -6.1214,
            'longitude' => 106.8926,
            'keterangan' => 'Dinas Luar tanpa swafoto dengan GPS aktif',
            'foto' => null,
        ]);

        $response->assertSessionHas('success');
        $this->assertDatabaseHas('dinas_luar', [
            'user_id' => $pjlp->id,
            'tipe' => 'DL PENUH',
            'status_verifikasi' => 'Menunggu',
            'keterangan' => 'Dinas Luar tanpa swafoto dengan GPS aktif',
        ]);
        $dl = DinasLuar::where('user_id', $pjlp->id)->latest()->first();
        $this->assertNull($dl->foto);
    }

    public function test_pjlp_cannot_submit_dinas_luar_without_gps_location(): void
    {
        $pjlp = User::where('username', 'ikhwan')->first();

        // Pengajuan tanpa lokasi GPS (latitude / longitude) terkunci dan gagal validasi
        $response = $this->actingAs($pjlp)->post('/dinas-luar', [
            'tipe' => 'DL PENUH',
            'alamat' => 'Gedung Walikota Jakarta Utara',
            'latitude' => null,
            'longitude' => null,
            'keterangan' => 'Mencoba kirim tanpa koordinat GPS',
        ]);

        $response->assertSessionHasErrors(['latitude', 'longitude']);
    }

    public function test_kasi_can_verify_dinas_luar(): void
    {
        $pjlp = User::where('username', 'ikhwan')->first();
        $kasi = User::where('username', 'kasiastik')->first();

        $dl = DinasLuar::create([
            'user_id' => $pjlp->id,
            'tipe' => 'DL AWAL',
            'keterangan' => 'Liputan pagi',
            'status_verifikasi' => 'Menunggu',
            'waktu' => now(),
        ]);

        $response = $this->actingAs($kasi)->patch("/dinas-luar/{$dl->id}/verify", [
            'status' => 'Disetujui',
        ]);

        $response->assertSessionHas('success');
        $this->assertDatabaseHas('dinas_luar', [
            'id' => $dl->id,
            'status_verifikasi' => 'Disetujui',
        ]);
    }

    public function test_superadmin_cannot_verify_or_bulk_verify_dinas_luar(): void
    {
        $pjlp = User::where('username', 'ikhwan')->first();
        $superadmin = User::where('username', 'admin1')->first();

        $dl = DinasLuar::create([
            'user_id' => $pjlp->id,
            'tipe' => 'DL AWAL',
            'keterangan' => 'Liputan pagi superadmin audit',
            'status_verifikasi' => 'Menunggu',
            'waktu' => now(),
        ]);

        // Verifikasi satuan oleh Superadmin ditolak (403)
        $response = $this->actingAs($superadmin)->patch("/dinas-luar/{$dl->id}/verify", [
            'status' => 'Disetujui',
        ]);
        $response->assertStatus(403);
        $this->assertEquals('Menunggu', $dl->fresh()->status_verifikasi);

        // Verifikasi massal oleh Superadmin ditolak (403)
        $bulkResponse = $this->actingAs($superadmin)->post('/dinas-luar/verify-bulk', [
            'ids' => [$dl->id],
            'status' => 'Disetujui',
        ]);
        $bulkResponse->assertStatus(403);
        $this->assertEquals('Menunggu', $dl->fresh()->status_verifikasi);
    }

    public function test_kasudin_cannot_verify_or_bulk_verify_dinas_luar(): void
    {
        $pjlp = User::where('username', 'ikhwan')->first();
        $kasudin = User::where('role', 'Kasudin')->first();

        // Akses halaman dinas luar bagi Kasudin memberikan canVerify false
        $pageResponse = $this->actingAs($kasudin)->get('/dinas-luar');
        $pageResponse->assertStatus(200);
        $pageProps = $pageResponse->original->getData()['page']['props'];
        $this->assertFalse($pageProps['canVerify'], 'Kasudin canVerify must be false');
        $this->assertTrue($pageProps['isKasudin'], 'Kasudin isKasudin must be true');

        $dl = DinasLuar::create([
            'user_id' => $pjlp->id,
            'tipe' => 'DL AWAL',
            'keterangan' => 'Liputan pagi audit kasudin',
            'status_verifikasi' => 'Menunggu',
            'waktu' => now(),
        ]);

        // Verifikasi satuan oleh Kasudin ditolak (403)
        $response = $this->actingAs($kasudin)->patch("/dinas-luar/{$dl->id}/verify", [
            'status' => 'Disetujui',
        ]);
        $response->assertStatus(403);
        $this->assertEquals('Menunggu', $dl->fresh()->status_verifikasi);

        // Penolakan satuan oleh Kasudin ditolak (403)
        $responseReject = $this->actingAs($kasudin)->patch("/dinas-luar/{$dl->id}/verify", [
            'status' => 'Ditolak',
        ]);
        $responseReject->assertStatus(403);
        $this->assertEquals('Menunggu', $dl->fresh()->status_verifikasi);

        // Verifikasi massal oleh Kasudin ditolak (403)
        $bulkResponse = $this->actingAs($kasudin)->post('/dinas-luar/verify-bulk', [
            'ids' => [$dl->id],
            'status' => 'Disetujui',
        ]);
        $bulkResponse->assertStatus(403);
        $this->assertEquals('Menunggu', $dl->fresh()->status_verifikasi);
    }

    public function test_dinas_luar_table_paginates_10_items_per_page(): void
    {
        $kasudin = User::where('role', 'Kasudin')->first();
        $pjlp = User::where('username', 'ikhwan')->first();
        $testMonth = '2027-01';

        // Buat 15 data dinas luar
        for ($i = 1; $i <= 15; $i++) {
            DinasLuar::create([
                'user_id' => $pjlp->id,
                'tipe' => 'DL PENUH',
                'keterangan' => "Penugasan dinas luar ke-{$i}",
                'status_verifikasi' => 'Menunggu',
                'waktu' => "{$testMonth}-" . str_pad($i, 2, '0', STR_PAD_LEFT) . " 09:00:00",
            ]);
        }

        // Halaman 1: harus memuat tepat 10 data
        $responsePage1 = $this->actingAs($kasudin)->get("/dinas-luar?bulan={$testMonth}&page=1");
        $responsePage1->assertStatus(200);
        $listPage1 = $responsePage1->original->getData()['page']['props']['list'];
        $this->assertEquals(10, $listPage1['per_page']);
        $this->assertCount(10, $listPage1['data']);
        $this->assertEquals(15, $listPage1['total']);
        $this->assertEquals(2, $listPage1['last_page']);
        $this->assertEquals(1, $listPage1['current_page']);

        // Halaman 2: harus memuat sisa 5 data
        $responsePage2 = $this->actingAs($kasudin)->get("/dinas-luar?bulan={$testMonth}&page=2");
        $responsePage2->assertStatus(200);
        $listPage2 = $responsePage2->original->getData()['page']['props']['list'];
        $this->assertCount(5, $listPage2['data']);
        $this->assertEquals(2, $listPage2['current_page']);
    }

    public function test_kasi_can_view_integrated_dashboard_with_kpi_and_monthly_analytics(): void
    {
        $kasi = User::where('username', 'kasiastik')->first();

        $response = $this->actingAs($kasi)->get('/dashboard');
        $response->assertStatus(200);

        $props = $response->original->getData()['page']['props'];
        $this->assertArrayHasKey('kpiStats', $props);
        $this->assertArrayHasKey('monthlyStats', $props);
        $this->assertArrayHasKey('todayStats', $props);
        $this->assertArrayHasKey('activities', $props);
        $this->assertCount(12, $props['monthlyStats']);
        $this->assertFalse($props['isKasudin']);
        $this->assertEmpty($props['seksiActivityStats']);
        $this->assertEmpty($props['seksiList']);
    }

    public function test_kasi_can_quick_validate_activity(): void
    {
        $kasi = User::where('username', 'kasiastik')->first();
        $pjlp = User::where('username', 'ikhwan')->first();

        $act = Activity::create([
            'user_id' => $pjlp->id,
            'tanggal' => now()->toDateString(),
            'jam_mulai' => '08:00',
            'jam_selesai' => '12:00',
            'kategori' => 'Infrastruktur IT',
            'lokasi' => 'Server Room',
            'uraian' => 'Pemeriksaan jaringan switch',
            'status_validasi' => 'Menunggu',
        ]);

        $response = $this->actingAs($kasi)->post("/aktivitas/{$act->id}/quick-validate", [
            'status' => 'Disetujui',
            'catatan' => 'Pekerjaan terverifikasi sesuai KAK',
        ]);

        $response->assertSessionHas('success');
        $this->assertDatabaseHas('aktivitas', [
            'id' => $act->id,
            'status_validasi' => 'Disetujui',
            'catatan' => 'Pekerjaan terverifikasi sesuai KAK',
        ]);
    }

    public function test_daily_activities_are_paginated_max_ten_per_page(): void
    {
        $pjlp = User::where('username', 'ikhwan')->first();

        // Create 15 activities for this month
        for ($i = 1; $i <= 15; $i++) {
            Activity::create([
                'user_id' => $pjlp->id,
                'tanggal' => now()->toDateString(),
                'jam_mulai' => sprintf('%02d:00', ($i % 8) + 8),
                'jam_selesai' => '16:00',
                'kategori' => 'Monitoring Server',
                'lokasi' => "Lokasi {$i}",
                'uraian' => "Uraian tugas aktivitas ke-{$i}",
                'status_validasi' => 'Menunggu',
            ]);
        }

        $response = $this->actingAs($pjlp)->get('/aktivitas');
        $response->assertStatus(200);

        $props = $response->original->getData()['page']['props'];
        $this->assertArrayHasKey('activities', $props);
        $this->assertEquals(15, $props['activities']['total']);
        $this->assertEquals(10, $props['activities']['per_page']);
        $this->assertCount(10, $props['activities']['data']);
        $this->assertEquals(2, $props['activities']['last_page']);

        // Check page 2
        $page2Response = $this->actingAs($pjlp)->get('/aktivitas?page=2');
        $page2Response->assertStatus(200);
        $page2Props = $page2Response->original->getData()['page']['props'];
        $this->assertCount(5, $page2Props['activities']['data']);
    }

    public function test_superadmin_can_view_rekap_seluruh_aktivitas_for_monitoring(): void
    {
        $superadmin = User::where('role', 'Superadmin')->first();

        $response = $this->actingAs($superadmin)->get('/aktivitas');
        $response->assertStatus(200);

        $inertiaPage = $response->original->getData()['page'];
        $this->assertEquals('Activity/RekapAktivitas', $inertiaPage['component']);
        $this->assertArrayHasKey('activities', $inertiaPage['props']);
        $this->assertArrayHasKey('stats', $inertiaPage['props']);
    }

    public function test_pjlp_dashboard_renders_with_pjlp_specific_props(): void
    {
        $pjlp = User::where('role', 'PJLP')->first();

        $response = $this->actingAs($pjlp)->get('/dashboard');
        $response->assertStatus(200);

        $props = $response->original->getData()['page']['props'];
        $this->assertEquals('PJLP', $props['role']);
        $this->assertArrayHasKey('attendanceStats', $props);
        $this->assertArrayHasKey('activityStats', $props);
        $this->assertArrayHasKey('pjlpMonthlyStats', $props);
        $this->assertArrayHasKey('filters', $props);
        $this->assertArrayHasKey('availableYears', $props);
        $this->assertArrayHasKey('recentActivities', $props);
    }

    public function test_pjlp_can_filter_dashboard_by_tahun_and_bulan(): void
    {
        $pjlp = User::where('role', 'PJLP')->first();

        // Buat aktivitas pada bulan Oktober 2026
        \App\Models\Activity::create([
            'user_id' => $pjlp->id,
            'tanggal' => '2026-10-15',
            'jam_mulai' => '08:00',
            'jam_selesai' => '16:00',
            'kategori' => 'Jaringan',
            'lokasi' => 'Sudin',
            'uraian' => 'Uji coba filter diagram batang',
            'status_validasi' => 'Disetujui',
            'lampiran' => 'photos/test.jpg',
        ]);

        $response = $this->actingAs($pjlp)->get('/dashboard?tahun=2026&bulan=10');
        $response->assertStatus(200);

        $props = $response->original->getData()['page']['props'];
        $this->assertEquals(2026, $props['filters']['tahun']);
        $this->assertEquals('10', $props['filters']['bulan']);
        $this->assertGreaterThanOrEqual(1, $props['activityStats']['total']);
        $this->assertGreaterThanOrEqual(1, $props['activityStats']['disetujui']);
        $this->assertCount(12, $props['pjlpMonthlyStats']);
    }

    public function test_superadmin_dashboard_renders_with_governance_props(): void
    {
        $superadmin = User::where('role', 'Superadmin')->first();

        $response = $this->actingAs($superadmin)->get('/dashboard');
        $response->assertStatus(200);

        $props = $response->original->getData()['page']['props'];
        $this->assertEquals('Superadmin', $props['role']);
        $this->assertArrayHasKey('superadminData', $props);
        $this->assertArrayHasKey('userBreakdown', $props['superadminData']);
        $this->assertArrayHasKey('seksiOverview', $props['superadminData']);
    }

    public function test_kasudin_dashboard_renders_with_admin_props(): void
    {
        $kasudin = User::where('role', 'Kasudin')->first();

        $response = $this->actingAs($kasudin)->get('/dashboard');
        $response->assertStatus(200);

        $props = $response->original->getData()['page']['props'];
        $this->assertEquals('Kasudin', $props['role']);
        $this->assertTrue($props['isKasudin']);
        $this->assertNotEmpty($props['seksiActivityStats']);
        $this->assertNotEmpty($props['seksiList']);
        $this->assertArrayHasKey('kpiStats', $props);
        $this->assertArrayHasKey('monthlyStats', $props);
        $this->assertArrayHasKey('todayStats', $props);
        $this->assertArrayHasKey('by_seksi', $props['todayStats']);
        $this->assertNotEmpty($props['todayStats']['by_seksi']);

        $firstSeksi = $props['todayStats']['by_seksi'][0];
        $this->assertArrayHasKey('seksi', $firstSeksi);
        $this->assertArrayHasKey('wfo', $firstSeksi);
        $this->assertArrayHasKey('dl', $firstSeksi);
        $this->assertArrayHasKey('cuti_sakit', $firstSeksi);
        $this->assertArrayHasKey('belum_hadir', $firstSeksi);
    }

    public function test_attendance_realtime_feed_returns_data_for_admin_and_pjlp(): void
    {
        $superadmin = User::where('role', 'Superadmin')->first();
        $response = $this->actingAs($superadmin)->get('/absensi/realtime-feed');
        $response->assertStatus(200);
        $response->assertJsonStructure([
            'server_time',
            'today_date',
            'is_pjlp',
            'stats' => ['total_pjlp', 'hadir_masuk', 'hadir_pulang', 'sedang_bekerja', 'terlambat', 'belum_hadir'],
            'list' => ['data', 'total'],
        ]);

        $pjlp = User::where('role', 'PJLP')->first();
        $responsePjlp = $this->actingAs($pjlp)->get('/absensi/realtime-feed');
        $responsePjlp->assertStatus(200);
        $responsePjlp->assertJsonStructure([
            'server_time',
            'today_date',
            'is_pjlp',
            'has_checked_in',
            'has_checked_out',
        ]);
    }

    public function test_pjlp_can_submit_presensi_mandiri_realtime(): void
    {
        $pjlp = User::where('role', 'PJLP')->first();
        $today = now()->toDateString();
        \App\Models\Attendance::where('pin', $pjlp->pin)->whereDate('tanggal', $today)->delete();

        // 1. Presensi Masuk
        $responseMasuk = $this->actingAs($pjlp)->post('/absensi/presensi-mandiri');
        $responseMasuk->assertStatus(302);
        $responseMasuk->assertSessionHas('success');

        $att = \App\Models\Attendance::where('pin', $pjlp->pin)->whereDate('tanggal', $today)->first();
        $this->assertNotNull($att);
        $this->assertNotNull($att->absen_masuk);
        $this->assertNull($att->absen_pulang);

        // 2. Presensi Pulang
        $responsePulang = $this->actingAs($pjlp)->post('/absensi/presensi-mandiri');
        $responsePulang->assertStatus(302);
        $responsePulang->assertSessionHas('success');

        $attFresh = $att->fresh();
        $this->assertNotNull($attFresh->absen_pulang);
    }

    public function test_absensi_rekap_accessible_and_shares_pending_counts(): void
    {
        $superadmin = User::where('role', 'Superadmin')->first();
        $response = $this->actingAs($superadmin)->get('/absensi/rekap');
        $response->assertStatus(200);

        $kasi = User::where('role', 'Kasi')->first();
        $responseKasi = $this->actingAs($kasi)->get('/absensi/rekap');
        $responseKasi->assertStatus(200);
    }

    public function test_notifications_unread_endpoint_returns_valid_pending_counts(): void
    {
        $superadmin = User::where('role', 'Superadmin')->first();
        $response = $this->actingAs($superadmin)->getJson(route('notifications.unread'));
        $response->assertStatus(200)
            ->assertJsonStructure([
                'unread_count',
                'latest',
                'pending_issues_count',
                'pending_submissions_count',
                'pending_activities_count',
                'pending_dinas_luar_count',
            ]);
    }

    public function test_pjlp_can_submit_dinas_luar_sakit_and_approving_increments_sakit_attendance(): void
    {
        $pjlp = User::where('username', 'ikhwan')->first();
        $kasi = User::where('role', 'Kasi')->where('seksi', $pjlp->seksi)->first();
        $today = Carbon::today()->toDateString();

        // Bersihkan absensi dan DL hari ini untuk PJLP ini
        Attendance::where('pin', $pjlp->pin)->whereDate('tanggal', $today)->delete();
        DinasLuar::where('user_id', $pjlp->id)->whereDate('waktu', $today)->delete();

        // 1. Submit DL tipe SAKIT
        $response = $this->actingAs($pjlp)->post('/dinas-luar', [
            'tipe' => 'SAKIT',
            'latitude' => -6.1214,
            'longitude' => 106.8926,
            'keterangan' => 'Izin sakit demam dan flu, istirahat di rumah',
        ]);

        $response->assertSessionHas('success');
        $dl = DinasLuar::where('user_id', $pjlp->id)->where('tipe', 'SAKIT')->latest()->first();
        $this->assertNotNull($dl);
        $this->assertEquals('Menunggu', $dl->status_verifikasi);

        // 2. Kasi menyetujui pengajuan SAKIT
        $verifyResponse = $this->actingAs($kasi)->patch("/dinas-luar/{$dl->id}/verify", [
            'status' => 'Disetujui',
        ]);
        $verifyResponse->assertSessionHas('success');

        // 3. Verifikasi record absensi terupdate menjadi SAKIT
        $att = Attendance::where('pin', $pjlp->pin)->whereDate('tanggal', $today)->first();
        $this->assertNotNull($att);
        $this->assertEquals('SAKIT', $att->keterangan);

        // 4. Verifikasi rekap absensi menghitung total_sakit bertambah
        $monthYear = Carbon::today()->format('Y-m');
        $recap = app(\App\Services\Attendance\AttendanceService::class)->getMonthlyRecap($monthYear, $pjlp->id)->first();
        $this->assertGreaterThanOrEqual(1, $recap['total_sakit']);
    }

    public function test_pjlp_can_submit_dinas_luar_izin_and_approving_increments_izin_attendance(): void
    {
        $pjlp = User::where('username', 'ikhwan')->first();
        $kasi = User::where('role', 'Kasi')->where('seksi', $pjlp->seksi)->first();
        $testDate = Carbon::yesterday()->toDateString();

        Attendance::where('pin', $pjlp->pin)->whereDate('tanggal', $testDate)->delete();
        DinasLuar::where('user_id', $pjlp->id)->whereDate('waktu', $testDate)->delete();

        // 1. Submit DL tipe IZIN
        $response = $this->actingAs($pjlp)->post('/dinas-luar', [
            'tipe' => 'IZIN',
            'latitude' => -6.1214,
            'longitude' => 106.8926,
            'keterangan' => 'Izin keperluan keluarga mendesak',
            'waktu' => $testDate . ' 08:00:00',
        ]);

        $response->assertSessionHas('success');
        $dl = DinasLuar::where('user_id', $pjlp->id)->where('tipe', 'IZIN')->latest()->first();
        $this->assertNotNull($dl);

        // 2. Kasi menyetujui pengajuan IZIN
        $verifyResponse = $this->actingAs($kasi)->patch("/dinas-luar/{$dl->id}/verify", [
            'status' => 'Disetujui',
        ]);
        $verifyResponse->assertSessionHas('success');

        // 3. Verifikasi record absensi terupdate menjadi IZIN
        $att = Attendance::where('pin', $pjlp->pin)->whereDate('tanggal', $testDate)->first();
        $this->assertNotNull($att);
        $this->assertEquals('IZIN', $att->keterangan);

        // 4. Verifikasi rekap absensi menghitung total_izin bertambah
        $monthYear = Carbon::parse($testDate)->format('Y-m');
        $recap = app(\App\Services\Attendance\AttendanceService::class)->getMonthlyRecap($monthYear, $pjlp->id)->first();
        $this->assertGreaterThanOrEqual(1, $recap['total_izin']);
    }

    public function test_pjlp_without_fingerprint_or_dl_until_5pm_is_marked_as_tidak_hadir_alpa(): void
    {
        $pjlp = User::where('username', 'ikhwan')->first();
        $testDate = '2026-11-03'; // Hari Selasa (bukan weekend)

        Attendance::where('pin', $pjlp->pin)->whereDate('tanggal', $testDate)->delete();
        DinasLuar::where('user_id', $pjlp->id)->whereDate('waktu', $testDate)->delete();

        // Jalankan evaluasi cutoff absensi (force = true mensimulasikan sudah melewati jam 17:00)
        $service = app(\App\Services\Attendance\AttendanceService::class);
        $service->evaluateCutoffAttendance($testDate, true);

        // Pegawai tidak absen masuk dan tidak mengajukan DL -> harus ditandai ALPA
        $att = Attendance::where('pin', $pjlp->pin)->whereDate('tanggal', $testDate)->first();
        $this->assertNotNull($att);
        $this->assertEquals('ALPA', $att->keterangan);
        $this->assertNull($att->absen_masuk);
        $this->assertNull($att->absen_pulang);

        // Jika pegawai sudah mengajukan DL, tidak boleh ditandai ALPA
        $pjlp2 = User::where('role', 'PJLP')->where('id', '!=', $pjlp->id)->first();
        Attendance::where('pin', $pjlp2->pin)->whereDate('tanggal', $testDate)->delete();
        DinasLuar::create([
            'user_id' => $pjlp2->id,
            'tipe' => 'DL PENUH',
            'keterangan' => 'Dinas luar lapangan',
            'status_verifikasi' => 'Menunggu',
            'latitude' => -6.12,
            'longitude' => 106.89,
            'waktu' => $testDate . ' 08:00:00',
        ]);

        $service->evaluateCutoffAttendance($testDate, true);
        $att2 = Attendance::where('pin', $pjlp2->pin)->whereDate('tanggal', $testDate)->first();
        $this->assertTrue(!$att2 || $att2->keterangan !== 'ALPA');
    }

    public function test_sakit_and_izin_are_reflected_in_realtime_for_kasudin_and_kasi(): void
    {
        $kasudin = User::where('role', 'Kasudin')->first();
        $kasi = User::where('role', 'Kasi')->first();
        $pjlp = User::where('role', 'PJLP')->where('seksi', $kasi->seksi)->first();
        $today = Carbon::today()->toDateString();

        // Bersihkan state hari ini
        Attendance::where('pin', $pjlp->pin)->whereDate('tanggal', $today)->delete();
        DinasLuar::where('user_id', $pjlp->id)->whereDate('waktu', $today)->delete();

        // 1. PJLP mengajukan permohonan SAKIT
        $this->actingAs($pjlp)->post('/dinas-luar', [
            'tipe' => 'SAKIT',
            'latitude' => -6.1214,
            'longitude' => 106.8926,
            'keterangan' => 'Demam dan flu berat',
        ]);

        $dl = DinasLuar::where('user_id', $pjlp->id)->where('tipe', 'SAKIT')->latest()->first();
        $this->assertNotNull($dl);
        $this->assertEquals('Menunggu', $dl->status_verifikasi);

        // 2. Cek endpoint realtime-feed untuk Kasudin secara realtime
        $kasudinFeed = $this->actingAs($kasudin)->getJson('/absensi/realtime-feed?tanggal=' . $today);
        $kasudinFeed->assertOk();
        $kasudinData = $kasudinFeed->json();
        $this->assertGreaterThanOrEqual(1, $kasudinData['stats']['total_sakit']);

        // Verifikasi PJLP terdeteksi dengan status Sakit di list realtime
        $pjlpRow = collect($kasudinData['list']['data'])->firstWhere('user_id', $pjlp->id);
        if ($pjlpRow) {
            $this->assertStringContainsString('SAKIT', $pjlpRow['live_status']);
        }

        // 3. Cek endpoint realtime-feed untuk Kasi
        $kasiFeed = $this->actingAs($kasi)->getJson('/absensi/realtime-feed?tanggal=' . $today);
        $kasiFeed->assertOk();
        $kasiData = $kasiFeed->json();
        $this->assertGreaterThanOrEqual(1, $kasiData['stats']['total_sakit']);

        // 4. Cek Dashboard props untuk Kasudin dan Kasi
        $kasudinDash = $this->actingAs($kasudin)->get('/dashboard');
        $kasudinDash->assertOk();
        $kasudinDash->assertInertia(fn ($page) => 
            $page->has('todayStats')
                ->where('todayStats.total_sakit', fn ($val) => $val >= 1)
        );

        $kasiDash = $this->actingAs($kasi)->get('/dashboard');
        $kasiDash->assertOk();
        $kasiDash->assertInertia(fn ($page) => 
            $page->has('todayStats')
                ->where('todayStats.total_sakit', fn ($val) => $val >= 1)
        );

        // 5. Kasi menyetujui pengajuan SAKIT
        $this->actingAs($kasi)->patch("/dinas-luar/{$dl->id}/verify", [
            'status' => 'Disetujui',
        ]);

        // Verifikasi record attendance otomatis tersimpan dengan SAKIT
        $att = Attendance::where('pin', $pjlp->pin)->whereDate('tanggal', $today)->first();
        $this->assertNotNull($att);
        $this->assertEquals('SAKIT', $att->keterangan);

        // Verifikasi realtime feed tetap menghitung Sakit setelah disetujui
        $kasudinFeedAfter = $this->actingAs($kasudin)->getJson('/absensi/realtime-feed?tanggal=' . $today);
        $this->assertGreaterThanOrEqual(1, $kasudinFeedAfter->json('stats.total_sakit'));
    }

    public function test_bulk_verification_only_processes_pending_items_and_ignores_already_verified(): void
    {
        $kasi = User::where('role', 'Kasi')->first();
        $pjlp = User::where('role', 'PJLP')->where('seksi', $kasi->seksi)->first();

        // Buat 1 Menunggu, 1 Disetujui, 1 Ditolak
        $dlPending = DinasLuar::create([
            'user_id' => $pjlp->id,
            'tipe' => 'DL PENUH',
            'keterangan' => 'Tugas menunggu',
            'status_verifikasi' => 'Menunggu',
            'waktu' => now(),
        ]);
        $dlApproved = DinasLuar::create([
            'user_id' => $pjlp->id,
            'tipe' => 'DL PENUH',
            'keterangan' => 'Tugas disetujui',
            'status_verifikasi' => 'Disetujui',
            'waktu' => now()->subDay(),
        ]);
        $dlRejected = DinasLuar::create([
            'user_id' => $pjlp->id,
            'tipe' => 'DL PENUH',
            'keterangan' => 'Tugas ditolak',
            'status_verifikasi' => 'Ditolak',
            'waktu' => now()->subDays(2),
        ]);

        // Kirim verifikasi massal dengan semua id untuk ditolak
        $response = $this->actingAs($kasi)->post('/dinas-luar/verify-bulk', [
            'ids' => [$dlPending->id, $dlApproved->id, $dlRejected->id],
            'status' => 'Ditolak',
        ]);
        $response->assertRedirect();

        // dlPending berubah menjadi Ditolak
        $this->assertEquals('Ditolak', $dlPending->fresh()->status_verifikasi);

        // dlApproved TIDAK boleh berubah menjadi Ditolak (harus tetap Disetujui)
        $this->assertEquals('Disetujui', $dlApproved->fresh()->status_verifikasi);

        // dlRejected tetap Ditolak
        $this->assertEquals('Ditolak', $dlRejected->fresh()->status_verifikasi);
    }
}

