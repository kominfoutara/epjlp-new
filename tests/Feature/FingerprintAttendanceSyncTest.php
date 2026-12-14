<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\User;
use App\Services\Attendance\AttendanceService;
use App\Services\Fingerprint\FingerprintSoapService;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class FingerprintAttendanceSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_fingerprint_configuration_is_loaded_correctly(): void
    {
        $config = config('services.fingerprint');

        $this->assertIsArray($config);
        $this->assertEquals('10.130.56.7', $config['ip']);
        $this->assertEquals(80, $config['port']);
        $this->assertEquals(101, $config['key']);
    }

    public function test_fingerprint_soap_service_initialization(): void
    {
        $service = app(FingerprintSoapService::class);

        $this->assertEquals('10.130.56.7', $service->getIp());
        $this->assertEquals(80, $service->getPort());
        $this->assertEquals(101, $service->getKey());
    }

    public function test_test_connection_rejects_forbidden_ip(): void
    {
        $service = app(FingerprintSoapService::class);
        $result = $service->testConnection('169.254.169.254');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('tidak valid atau dilarang', $result['message']);
    }

    public function test_attendance_service_sync_handles_offline_machine_gracefully(): void
    {
        $mockSoap = Mockery::mock(FingerprintSoapService::class);
        $mockSoap->shouldReceive('fetchAttendanceLogs')
            ->once()
            ->andThrow(new Exception('Connection timed out'));

        $this->app->instance(FingerprintSoapService::class, $mockSoap);

        $service = app(AttendanceService::class);
        $result = $service->syncFromMachine('10.130.56.7');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('Gagal terhubung ke mesin fingerprint', $result['message']);
    }

    public function test_artisan_command_attendance_sync_machine_can_be_executed(): void
    {
        $mockSoap = Mockery::mock(FingerprintSoapService::class);
        $mockSoap->shouldReceive('getIp')->andReturn('10.130.56.7');
        $mockSoap->shouldReceive('getPort')->andReturn(80);
        $mockSoap->shouldReceive('getKey')->andReturn(101);
        $mockSoap->shouldReceive('fetchAttendanceLogs')
            ->once()
            ->andReturn([]);
        $mockSoap->shouldReceive('getLastError')->andReturn(null);

        $this->app->instance(FingerprintSoapService::class, $mockSoap);

        $this->artisan('attendance:sync-machine')
            ->assertExitCode(0);
    }

    public function test_export_daily_attendance_excel_returns_valid_download(): void
    {
        $superadmin = User::where('role', 'Superadmin')->first();
        $response = $this->actingAs($superadmin)->get('/absensi/export/excel?tanggal=2026-11-02');

        $response->assertStatus(200);
        $this->assertStringContainsString('spreadsheetml.sheet', $response->headers->get('Content-Type'));
    }

    public function test_export_daily_attendance_pdf_returns_valid_download(): void
    {
        $superadmin = User::where('role', 'Superadmin')->first();
        $response = $this->actingAs($superadmin)->get('/absensi/export/pdf?tanggal=2026-11-02');

        $response->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
    }

    public function test_export_monthly_recap_excel_returns_valid_download(): void
    {
        $superadmin = User::where('role', 'Superadmin')->first();
        $response = $this->actingAs($superadmin)->get('/absensi/rekap/export/excel?periode=2026-11');

        $response->assertStatus(200);
        $this->assertStringContainsString('spreadsheetml.sheet', $response->headers->get('Content-Type'));
    }

    public function test_export_monthly_recap_pdf_returns_valid_download(): void
    {
        $superadmin = User::where('role', 'Superadmin')->first();
        $response = $this->actingAs($superadmin)->get('/absensi/rekap/export/pdf?periode=2026-11');

        $response->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
    }

    public function test_pjlp_users_seeded_and_machine_sync_processes_all_registered_pins(): void
    {
        // Pastikan seluruh 17 PJLP dari seeder terdaftar
        $this->assertGreaterThanOrEqual(17, User::pjlp()->count());

        $mockSoap = Mockery::mock(FingerprintSoapService::class);
        $mockSoap->shouldReceive('fetchAttendanceLogs')
            ->once()
            ->andReturn([
                ['pin' => '80790520', 'datetime' => '2026-10-20 07:25:00', 'status' => '0'],
                ['pin' => '80790520', 'datetime' => '2026-10-20 16:30:00', 'status' => '1'],
                ['pin' => '80003177', 'datetime' => '2026-10-20 07:15:00', 'status' => '0'],
                ['pin' => '80003177', 'datetime' => '2026-10-20 16:45:00', 'status' => '1'],
                ['pin' => '99999999', 'datetime' => '2026-10-20 08:00:00', 'status' => '0'], // Unregistered PIN
            ]);

        $this->app->instance(FingerprintSoapService::class, $mockSoap);

        $service = app(AttendanceService::class);
        $result = $service->syncFromMachine('10.130.56.7');

        $this->assertTrue($result['success']);
        $this->assertEquals(2, $result['count']); // Only registered PINs (80790520 & 80003177)
    }

    public function test_machine_sync_with_month_and_year_filters_correctly(): void
    {
        $mockSoap = Mockery::mock(FingerprintSoapService::class);
        $mockSoap->shouldReceive('fetchAttendanceLogs')
            ->once()
            ->andReturn([
                ['pin' => '80790520', 'datetime' => '2026-10-15 07:25:00', 'status' => '0'],
                ['pin' => '80790520', 'datetime' => '2026-10-15 16:30:00', 'status' => '1'],
                ['pin' => '80790520', 'datetime' => '2026-09-15 07:25:00', 'status' => '0'], // Bulan September (should be excluded)
                ['pin' => '80790520', 'datetime' => '2025-10-15 07:25:00', 'status' => '0'], // Tahun 2025 (should be excluded)
            ]);

        $this->app->instance(FingerprintSoapService::class, $mockSoap);

        $service = app(AttendanceService::class);
        $result = $service->syncFromMachine('10.130.56.7', '10', '2026');

        $this->assertTrue($result['success']);
        $this->assertEquals(1, $result['count']);
        $this->assertStringContainsString('Oktober 2026', $result['message']);
    }

    public function test_controller_sync_endpoint_accepts_month_and_year(): void
    {
        $superadmin = User::where('role', 'Superadmin')->first();

        $mockSoap = Mockery::mock(FingerprintSoapService::class);
        $mockSoap->shouldReceive('fetchAttendanceLogs')
            ->once()
            ->andReturn([]);
        $mockSoap->shouldReceive('getLastError')->andReturn(null);

        $this->app->instance(FingerprintSoapService::class, $mockSoap);

        $response = $this->actingAs($superadmin)->post(route('attendance.sync'), [
            'ip' => '10.130.56.7',
            'bulan' => '10',
            'tahun' => '2026',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');
    }

    public function test_resolve_target_endpoint_normalizes_ip_and_port(): void
    {
        $service = app(FingerprintSoapService::class);

        [$ip1, $port1] = $service->resolveTargetEndpoint('http://10.130.56.7:8080/');
        $this->assertEquals('10.130.56.7', $ip1);
        $this->assertEquals(8080, $port1);

        [$ip2, $port2] = $service->resolveTargetEndpoint(' 10.130.56.7 ');
        $this->assertEquals('10.130.56.7', $ip2);
        $this->assertEquals(80, $port2);
    }

    public function test_test_connection_endpoint_accessible_for_kasi_and_kasudin(): void
    {
        $kasi = User::where('role', 'Kasi')->first();
        $kasudin = User::where('role', 'Kasudin')->first();
        $pjlp = User::where('role', 'PJLP')->first();

        $mockSoap = Mockery::mock(FingerprintSoapService::class);
        $mockSoap->shouldReceive('testConnection')->andReturn([
            'success' => true,
            'message' => 'Koneksi ke mesin fingerprint berhasil!',
        ]);
        $this->app->instance(FingerprintSoapService::class, $mockSoap);

        // Kasi can test connection
        $respKasi = $this->actingAs($kasi)->postJson('/absensi/test-connection', ['ip' => '10.130.56.7']);
        $respKasi->assertStatus(200)->assertJson(['success' => true]);

        // Kasudin can test connection
        $respKasudin = $this->actingAs($kasudin)->postJson('/absensi/test-connection', ['ip' => '10.130.56.7']);
        $respKasudin->assertStatus(200)->assertJson(['success' => true]);

        // PJLP cannot test connection
        $respPjlp = $this->actingAs($pjlp)->postJson('/absensi/test-connection', ['ip' => '10.130.56.7']);
        $respPjlp->assertStatus(403);
    }

    public function test_realtime_attendance_endpoint_enforces_role_scope_and_positive_durations(): void
    {
        $today = Carbon::today()->toDateString();
        $pjlpAstik = User::factory()->create([
            'role' => 'PJLP',
            'status_user' => 'Aktif',
            'seksi' => 'Astik',
            'pin' => '777001',
            'jam_masuk' => '07:30:00',
            'jam_pulang' => '16:00:00',
        ]);
        $pjlpId = User::factory()->create([
            'role' => 'PJLP',
            'status_user' => 'Aktif',
            'seksi' => 'ID',
            'pin' => '777002',
            'jam_masuk' => '07:30:00',
            'jam_pulang' => '16:00:00',
        ]);
        $kasiAstik = User::where('role', 'Kasi')->where('seksi', 'Astik')->first()
            ?? User::factory()->create(['role' => 'Kasi', 'seksi' => 'Astik', 'status_user' => 'Aktif']);
        $kasudin = User::where('role', 'Kasudin')->first();
        $superadmin = User::where('role', 'Superadmin')->first();

        $mockSoap = Mockery::mock(FingerprintSoapService::class);
        $mockSoap->shouldReceive('getIp')->andReturn('127.0.0.1');
        $mockSoap->shouldReceive('fetchAttendanceLogs')
            ->once()
            ->andReturn([
                ['pin' => '777001', 'datetime' => $today . ' 07:51:18', 'status' => '0'],
                ['pin' => '777001', 'datetime' => $today . ' 16:45:00', 'status' => '1'],
                ['pin' => '777002', 'datetime' => $today . ' 07:10:00', 'status' => '0'],
            ]);
        $this->app->instance(FingerprintSoapService::class, $mockSoap);

        $result = app(AttendanceService::class)->syncFromMachine('127.0.0.1');
        $this->assertTrue($result['success']);

        // 1. PJLP hanya menerima data dirinya sendiri (realtime feed, halaman absensi, rekap, dan export)
        $pjlpFeed = $this->actingAs($pjlpAstik)->getJson('/absensi/realtime-feed?tanggal=' . $today)->assertOk()->json();
        $this->assertTrue($pjlpFeed['is_pjlp']);
        $this->assertSame('00:21:18', $pjlpFeed['today_attendance']['terlambat']);
        $this->assertSame('00:45:00', $pjlpFeed['today_attendance']['waktu_kompensasi']);

        $this->actingAs($pjlpAstik)->get('/absensi')->assertOk()->assertInertia(fn ($page) => $page
            ->where('isPjlp', true)
            ->where('todayAttendance.terlambat', '00:21:18')
        );
        $this->actingAs($pjlpAstik)->get('/absensi/rekap')->assertOk()->assertInertia(fn ($page) => $page
            ->where('isPjlp', true)
            ->has('recap', 1)
            ->where('recap.0.user_id', $pjlpAstik->id)
        );
        $this->actingAs($pjlpAstik)->get('/absensi/export/excel?tanggal=' . $today)->assertOk();
        $this->actingAs($pjlpAstik)->get('/absensi/export/pdf?tanggal=' . $today)->assertOk();

        // 2. Kasi tetap terkunci pada seksinya meski mengirim parameter seksi kosong atau seksi lain
        $kasiFeed = $this->actingAs($kasiAstik)
            ->getJson("/absensi/realtime-feed?tanggal={$today}&seksi=ID")
            ->assertOk()
            ->json();
        $this->assertFalse($kasiFeed['is_pjlp']);
        $kasiRows = collect($kasiFeed['list']['data']);
        $this->assertTrue($kasiRows->every(fn ($row) => User::isSameSeksi($row['seksi'], $kasiAstik->seksi)));
        $astikRow = $kasiRows->firstWhere('pin', '777001');
        if ($astikRow) {
            $this->assertSame('00:21:18', $astikRow['terlambat']);
            $this->assertSame('00:45:00', $astikRow['lembur']);
        }
        $this->actingAs($kasiAstik)->get("/absensi?tanggal={$today}&seksi=ID")->assertOk()->assertInertia(fn ($page) => $page
            ->where('isKasi', true)
            ->where('filters.seksi', $kasiAstik->seksi)
        );
        $this->actingAs($kasiAstik)->get('/absensi/rekap?seksi=ID')->assertOk()->assertInertia(fn ($page) => $page
            ->where('isKasi', true)
            ->where('filters.seksi', $kasiAstik->seksi)
        );

        // 3. Kasudin & Superadmin dapat membaca lintas seksi
        $kasudinFeed = $this->actingAs($kasudin)
            ->getJson("/absensi/realtime-feed?tanggal={$today}&seksi=ID&search=777002")
            ->assertOk()
            ->json();
        $this->assertCount(1, $kasudinFeed['list']['data']);
        $this->assertSame('777002', $kasudinFeed['list']['data'][0]['pin']);

        $superFeed = $this->actingAs($superadmin)
            ->getJson("/absensi/realtime-feed?tanggal={$today}&search=777001")
            ->assertOk()
            ->json();
        $this->assertCount(1, $superFeed['list']['data']);
        $this->assertSame('00:21:18', $superFeed['list']['data'][0]['terlambat']);
    }

    public function test_repair_inverted_attendance_durations_command_fixes_only_inverted_rows(): void
    {
        $pjlp = User::factory()->create([
            'role' => 'PJLP',
            'status_user' => 'Aktif',
            'seksi' => 'Astik',
            'pin' => '777099',
            'jam_masuk' => '07:30:00',
            'jam_pulang' => '16:00:00',
        ]);

        $corrupt = Attendance::create([
            'pin' => $pjlp->pin,
            'tanggal' => '2026-10-30',
            'absen_masuk' => '07:51:18',
            'absen_pulang' => '15:57:51',
            'terlambat' => '23:38:42',
            'pulang_cepat' => '23:57:51',
            'waktu_kompensasi' => '22:40:38',
            'keterangan' => 'WFO',
        ]);

        $corruptOvertime = Attendance::create([
            'pin' => $pjlp->pin,
            'tanggal' => '2026-10-29',
            'absen_masuk' => '07:10:00',
            'absen_pulang' => '17:19:22',
            'terlambat' => '00:00:00',
            'pulang_cepat' => '00:00:00',
            'waktu_kompensasi' => '22:40:38',
            'keterangan' => 'WFO',
        ]);

        $alpaWithScan = Attendance::create([
            'pin' => $pjlp->pin,
            'tanggal' => '2026-11-19',
            'absen_masuk' => '07:40:00',
            'absen_pulang' => '16:05:00',
            'terlambat' => '00:10:00',
            'pulang_cepat' => '00:00:00',
            'waktu_kompensasi' => '00:05:00',
            'keterangan' => 'ALPA',
        ]);

        // Baris histori Ramadan/lama (< 12:00:00) harus tetap utuh
        $legacyRamadan = Attendance::create([
            'pin' => $pjlp->pin,
            'tanggal' => '2026-03-17',
            'absen_masuk' => '07:13:32',
            'absen_pulang' => '15:06:23',
            'terlambat' => '00:13:32',
            'pulang_cepat' => '00:00:00',
            'waktu_kompensasi' => '00:06:23',
            'keterangan' => 'WFO',
        ]);

        $this->artisan('attendance:repair-durations --dry-run')->assertExitCode(0);
        $this->assertSame('23:38:42', $corrupt->fresh()->terlambat);
        $this->assertSame('ALPA', $alpaWithScan->fresh()->keterangan);

        $this->artisan('attendance:repair-durations')->assertExitCode(0);

        $this->assertSame('00:21:18', $corrupt->fresh()->terlambat);
        $this->assertSame('00:02:09', $corrupt->fresh()->pulang_cepat);
        $this->assertSame('00:00:00', $corrupt->fresh()->waktu_kompensasi);
        $this->assertSame('01:19:22', $corruptOvertime->fresh()->waktu_kompensasi);
        $this->assertSame('WFO', $alpaWithScan->fresh()->keterangan);

        // Baris lama tidak berubah
        $this->assertSame('00:13:32', $legacyRamadan->fresh()->terlambat);
        $this->assertSame('00:00:00', $legacyRamadan->fresh()->pulang_cepat);
        $this->assertSame('00:06:23', $legacyRamadan->fresh()->waktu_kompensasi);
    }

    public function test_app_timezone_is_asia_jakarta_and_sync_recovers_alpa_with_scan(): void
    {
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
        $this->assertSame('Asia/Jakarta', Carbon::now()->timezoneName);

        $pjlpAlpa = User::factory()->create([
            'role' => 'PJLP',
            'status_user' => 'Aktif',
            'seksi' => 'Astik',
            'pin' => '777055',
            'jam_masuk' => '07:30:00',
            'jam_pulang' => '16:00:00',
        ]);
        $pjlpSakit = User::factory()->create([
            'role' => 'PJLP',
            'status_user' => 'Aktif',
            'seksi' => 'Astik',
            'pin' => '777056',
            'jam_masuk' => '07:30:00',
            'jam_pulang' => '16:00:00',
        ]);

        $alpaRow = Attendance::create([
            'pin' => $pjlpAlpa->pin,
            'tanggal' => '2026-11-20',
            'keterangan' => 'ALPA',
        ]);
        $sakitRow = Attendance::create([
            'pin' => $pjlpSakit->pin,
            'tanggal' => '2026-11-20',
            'keterangan' => 'SAKIT',
        ]);

        $mockSoap = Mockery::mock(FingerprintSoapService::class);
        $mockSoap->shouldReceive('getIp')->andReturn('127.0.0.2');
        $mockSoap->shouldReceive('fetchAttendanceLogs')
            ->once()
            ->andReturn([
                ['pin' => $pjlpAlpa->pin, 'datetime' => '2026-11-20 07:40:00', 'status' => '0'],
                ['pin' => $pjlpSakit->pin, 'datetime' => '2026-11-20 07:20:00', 'status' => '0'],
            ]);
        $this->app->instance(FingerprintSoapService::class, $mockSoap);

        $res = app(AttendanceService::class)->syncFromMachine('127.0.0.2', '11', '2026');
        $this->assertTrue($res['success']);
        $this->assertSame('WFO', $alpaRow->fresh()->keterangan);
        $this->assertSame('00:10:00', $alpaRow->fresh()->terlambat);
        $this->assertSame('SAKIT', $sakitRow->fresh()->keterangan);
    }
}
