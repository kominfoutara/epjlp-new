<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\ActivityCategory;
use App\Models\AppNotification;
use App\Models\Attendance;
use App\Models\DinasLuar;
use App\Models\IssueReport;
use App\Models\Seksi;
use App\Models\User;
use App\Services\Activity\ActivityService;
use App\Services\Attendance\AttendanceService;
use App\Services\Fingerprint\FingerprintSoapService;
use App\Services\Media\ImageCompressionService;
use App\Support\RealtimeBadgeCache;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class PerformanceAndCompressionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('public');
    }

    /**
     * Buat file PNG valid berukuran > 5 MB (< 10 MB) untuk uji kompresi tanpa mock.
     */
    protected function createLargeValidPngTempFile(int $width = 1800, int $height = 1200, bool $noisy = false): string
    {
        $img = imagecreatetruecolor($width, $height);
        if ($noisy) {
            // Pola bertekstur tinggi agar menguji penurunan ke JPEG <= 2 MB
            for ($y = 0; $y < $height; $y += 4) {
                for ($x = 0; $x < $width; $x += 4) {
                    $color = imagecolorallocate($img, ($x * 7 + $y) % 256, ($y * 5) % 256, ($x + $y * 3) % 256);
                    imagefilledrectangle($img, $x, $y, $x + 3, $y + 3, $color);
                }
            }
        } else {
            $bg = imagecolorallocate($img, 30, 58, 138);
            imagefill($img, 0, 0, $bg);
        }

        $tmpPath = tempnam(sys_get_temp_dir(), 'large_img_') . '.png';
        // Level 0 (uncompressed PNG) memastikan ukuran > 5 MB dan < 10 MB secara deterministik
        imagepng($img, $tmpPath, 0);
        unset($img);

        return $tmpPath;
    }

    public function test_image_over_5mb_is_compressed_to_at_most_2mb_on_activity_upload(): void
    {
        if (!extension_loaded('gd')) {
            $this->markTestSkipped('Ekstensi GD tidak tersedia.');
        }

        $pjlp = User::where('role', 'PJLP')->first();
        $tmpPath = $this->createLargeValidPngTempFile(1800, 1200, true);

        try {
            $originalSize = filesize($tmpPath);
            $this->assertGreaterThan(5 * 1024 * 1024, $originalSize, 'File uji harus > 5 MB.');
            $this->assertLessThan(10 * 1024 * 1024, $originalSize, 'File uji harus < 10 MB.');

            $uploaded = new UploadedFile($tmpPath, 'foto_besar.png', 'image/png', null, true);

            $response = $this->actingAs($pjlp)->post('/aktivitas', [
                'tanggal' => now()->toDateString(),
                'jam_mulai' => '08:00',
                'jam_selesai' => '16:00',
                'kategori' => 'Monitoring Server',
                'lokasi' => 'Ruang Server',
                'uraian' => 'Uji upload foto lebih dari 5 MB terkompresi otomatis menjadi <= 2 MB',
                'lampiran' => [$uploaded],
            ]);

            $response->assertSessionHasNoErrors();
            $response->assertRedirect();

            $activity = Activity::where('user_id', $pjlp->id)->latest('id')->first();
            $this->assertNotNull($activity);
            $this->assertNotEmpty($activity->lampiran);

            $savedFilename = explode(',', $activity->lampiran)[0];
            $relativePath = 'lampiran_aktivitas/' . $savedFilename;

            Storage::disk('public')->assertExists($relativePath);
            $storedSize = Storage::disk('public')->size($relativePath);

            $this->assertLessThanOrEqual(2 * 1024 * 1024, $storedSize, 'Foto hasil kompresi harus <= 2 MB.');
            $this->assertLessThan(5 * 1024 * 1024, $storedSize, 'Foto hasil kompresi harus < 5 MB.');
        } finally {
            if (file_exists($tmpPath)) {
                @unlink($tmpPath);
            }
        }
    }

    public function test_image_over_5mb_is_compressed_to_at_most_2mb_on_dinas_luar_upload(): void
    {
        if (!extension_loaded('gd')) {
            $this->markTestSkipped('Ekstensi GD tidak tersedia.');
        }

        $pjlp = User::where('role', 'PJLP')->first();
        $tmpPath = $this->createLargeValidPngTempFile(1800, 1200, true);

        try {
            $this->assertGreaterThan(5 * 1024 * 1024, filesize($tmpPath));

            $uploaded = new UploadedFile($tmpPath, 'selfie_besar.png', 'image/png', null, true);

            $response = $this->actingAs($pjlp)->post('/dinas-luar', [
                'tipe' => 'DL PENUH',
                'latitude' => -6.1214,
                'longitude' => 106.8926,
                'keterangan' => 'Uji kompresi foto dinas luar > 5 MB',
                'foto' => $uploaded,
            ]);

            $response->assertSessionHasNoErrors();
            $response->assertRedirect();

            $dl = DinasLuar::where('user_id', $pjlp->id)->latest('id')->first();
            $this->assertNotNull($dl);
            $this->assertNotNull($dl->foto);

            Storage::disk('public')->assertExists($dl->foto);
            $storedSize = Storage::disk('public')->size($dl->foto);

            $this->assertLessThanOrEqual(2 * 1024 * 1024, $storedSize, 'Foto DL hasil kompresi harus <= 2 MB.');
            $this->assertLessThan(5 * 1024 * 1024, $storedSize, 'Foto DL hasil kompresi harus < 5 MB.');
        } finally {
            if (file_exists($tmpPath)) {
                @unlink($tmpPath);
            }
        }
    }

    public function test_image_under_or_equal_5mb_is_stored_without_recompression(): void
    {
        $service = app(ImageCompressionService::class);
        $smallFile = UploadedFile::fake()->image('kecil.jpg', 800, 600);
        $originalBytes = file_get_contents($smallFile->getRealPath());

        $this->assertLessThanOrEqual(5 * 1024 * 1024, strlen($originalBytes));

        $savedName = $service->storeUploadedImage($smallFile, 'lampiran_aktivitas', 'akt_', 'public');
        Storage::disk('public')->assertExists('lampiran_aktivitas/' . $savedName);

        $storedBytes = Storage::disk('public')->get('lampiran_aktivitas/' . $savedName);
        $this->assertSame($originalBytes, $storedBytes, 'Foto <= 5 MB harus disimpan apa adanya tanpa kompresi ulang.');
    }

    public function test_base64_image_over_5mb_is_compressed_to_at_most_2mb(): void
    {
        if (!extension_loaded('gd')) {
            $this->markTestSkipped('Ekstensi GD tidak tersedia.');
        }

        $tmpPath = $this->createLargeValidPngTempFile(1800, 1200, true);
        try {
            $rawBinary = file_get_contents($tmpPath);
            $this->assertGreaterThan(5 * 1024 * 1024, strlen($rawBinary));

            $service = app(ImageCompressionService::class);
            $savedName = $service->storeBase64Image($rawBinary, 'png', 'dinas_luar', 'dl_selfie_', 'public');

            Storage::disk('public')->assertExists('dinas_luar/' . $savedName);
            $storedSize = Storage::disk('public')->size('dinas_luar/' . $savedName);

            $this->assertLessThanOrEqual(2 * 1024 * 1024, $storedSize);
        } finally {
            if (file_exists($tmpPath)) {
                @unlink($tmpPath);
            }
        }
    }

    public function test_master_seksi_and_category_caches_invalidate_automatically_on_changes(): void
    {
        Cache::flush();

        // Warm up caches
        $initialSeksi = Seksi::cachedActive();
        $this->assertTrue(Cache::has(Seksi::CACHE_KEY_ACTIVE));

        $newSeksi = Seksi::create([
            'nama' => 'Seksi Uji Cache',
            'kode' => 'UJI_CACHE',
            'deskripsi' => 'Untuk verifikasi invalidasi cache',
            'is_active' => true,
        ]);

        $this->assertFalse(Cache::has(Seksi::CACHE_KEY_ACTIVE));
        $updatedSeksi = Seksi::cachedActive();
        $this->assertCount($initialSeksi->count() + 1, $updatedSeksi);
        $this->assertTrue($updatedSeksi->contains('kode', 'UJI_CACHE'));

        $newSeksi->delete();
        $this->assertFalse(Cache::has(Seksi::CACHE_KEY_ACTIVE));

        // Category cache invalidation
        $initialCats = ActivityCategory::cachedAll();
        $this->assertTrue(Cache::has(ActivityCategory::CACHE_KEY_ALL));

        $newCat = ActivityCategory::create([
            'nama' => 'Kategori Uji Cache',
            'seksi' => 'Astik',
        ]);

        $this->assertFalse(Cache::has(ActivityCategory::CACHE_KEY_ALL));
        $updatedCats = ActivityCategory::cachedAll();
        $this->assertCount($initialCats->count() + 1, $updatedCats);

        $newCat->delete();
        $this->assertFalse(Cache::has(ActivityCategory::CACHE_KEY_ALL));
    }

    public function test_presensi_mandiri_sequential_checkin_checkout_and_idempotency(): void
    {
        Cache::flush();
        $pjlp = User::pjlp()->active()->whereNotNull('pin')->first();
        $this->assertNotNull($pjlp);

        $today = Carbon::today()->toDateString();
        $tomorrow = Carbon::tomorrow()->toDateString();

        Attendance::where('pin', $pjlp->pin)
            ->where('tanggal', '>=', $today)
            ->where('tanggal', '<', $tomorrow)
            ->delete();

        $this->actingAs($pjlp)
            ->post('/absensi/presensi-mandiri')
            ->assertRedirect()
            ->assertSessionHas('success');

        $rowAfterMasuk = Attendance::where('pin', $pjlp->pin)
            ->where('tanggal', '>=', $today)
            ->where('tanggal', '<', $tomorrow)
            ->get();
        $this->assertCount(1, $rowAfterMasuk);
        $this->assertNotEmpty($rowAfterMasuk->first()->absen_masuk);
        $this->assertNull($rowAfterMasuk->first()->absen_pulang);

        $this->actingAs($pjlp)
            ->post('/absensi/presensi-mandiri')
            ->assertRedirect()
            ->assertSessionHas('success');

        $rowAfterPulang = Attendance::where('pin', $pjlp->pin)
            ->where('tanggal', '>=', $today)
            ->where('tanggal', '<', $tomorrow)
            ->get();
        $this->assertCount(1, $rowAfterPulang);
        $this->assertNotEmpty($rowAfterPulang->first()->absen_pulang);

        $this->actingAs($pjlp)
            ->post('/absensi/presensi-mandiri')
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(
            1,
            Attendance::where('pin', $pjlp->pin)
                ->where('tanggal', '>=', $today)
                ->where('tanggal', '<', $tomorrow)
                ->count()
        );
    }

    public function test_evaluate_cutoff_attendance_cooldown_skips_redundant_calls_unless_forced(): void
    {
        Cache::flush();
        $testDate = '2026-01-05';
        $nextDate = '2026-01-06';

        Attendance::where('tanggal', '>=', $testDate)
            ->where('tanggal', '<', $nextDate)
            ->delete();
        DinasLuar::where('waktu', '>=', $testDate . ' 00:00:00')
            ->where('waktu', '<', $nextDate . ' 00:00:00')
            ->delete();

        $service = app(AttendanceService::class);
        $firstMarked = $service->evaluateCutoffAttendance($testDate, false);
        $this->assertGreaterThan(0, $firstMarked);
        $this->assertTrue(Cache::has("attendance_cutoff_cooldown:{$testDate}"));

        User::factory()->create([
            'pin' => '998877',
            'role' => 'PJLP',
            'status_user' => 'Aktif',
            'seksi' => 'Astik',
        ]);

        // Panggilan non-forced dalam masa cooldown harus dilewati (0 evaluasi baru)
        $skippedMarked = $service->evaluateCutoffAttendance($testDate, false);
        $this->assertSame(0, $skippedMarked);
        $this->assertFalse(
            Attendance::where('pin', '998877')
                ->where('tanggal', '>=', $testDate)
                ->where('tanggal', '<', $nextDate)
                ->exists()
        );

        // Panggilan paksa (--force) tetap mengevaluasi pegawai baru
        $forcedMarked = $service->evaluateCutoffAttendance($testDate, true);
        $this->assertGreaterThanOrEqual(1, $forcedMarked);
        $this->assertTrue(
            Attendance::where('pin', '998877')
                ->where('tanggal', '>=', $testDate)
                ->where('tanggal', '<', $nextDate)
                ->where('keterangan', 'ALPA')
                ->exists()
        );
    }

    public function test_sync_from_machine_uses_micro_cache_and_skips_unchanged_rows(): void
    {
        Cache::flush();
        $pjlp = User::pjlp()->active()->whereNotNull('pin')->first();
        $this->assertNotNull($pjlp);

        Attendance::where('pin', $pjlp->pin)
            ->where('tanggal', '>=', '2026-01-06')
            ->where('tanggal', '<', '2026-01-07')
            ->delete();

        $mockSoap = Mockery::mock(FingerprintSoapService::class);
        $mockSoap->shouldReceive('getIp')->andReturn('127.0.0.1');
        $mockSoap->shouldReceive('fetchAttendanceLogs')
            ->once()
            ->with('127.0.0.1')
            ->andReturn([
                ['pin' => $pjlp->pin, 'datetime' => '2026-01-06 07:45:00', 'status' => '0'],
                ['pin' => $pjlp->pin, 'datetime' => '2026-01-06 16:05:00', 'status' => '1'],
            ]);
        $this->app->instance(FingerprintSoapService::class, $mockSoap);

        $service = app(AttendanceService::class);

        $first = $service->syncFromMachine('127.0.0.1', '01', '2026');
        $this->assertTrue($first['success']);
        $this->assertSame(1, $first['count']);
        $this->assertTrue(Cache::has('fingerprint_raw_logs:' . md5('127.0.0.1')));

        // Panggilan kedua dalam 15 detik menggunakan micro-cache tanpa memukul SOAP mesin
        $second = $service->syncFromMachine('127.0.0.1', '01', '2026');
        $this->assertTrue($second['success'], (string) ($second['message'] ?? ''));
        $this->assertSame(1, $second['count']);

        $saved = Attendance::where('pin', $pjlp->pin)
            ->where('tanggal', '>=', '2026-01-06')
            ->where('tanggal', '<', '2026-01-07')
            ->first();
        $this->assertNotNull($saved);
        $this->assertSame('07:45:00', $saved->absen_masuk);
        $this->assertSame('16:05:00', $saved->absen_pulang);
    }

    public function test_realtime_badge_cache_and_logo_cache_invalidate_immediately_on_mutations(): void
    {
        Cache::flush();
        $superadmin = User::where('role', 'Superadmin')->first();
        $pjlp = User::pjlp()->active()->whereNotNull('seksi')->first();
        $this->assertNotNull($superadmin);
        $this->assertNotNull($pjlp);

        $kasi = User::where('role', 'Kasi')->where('seksi', $pjlp->seksi)->first()
            ?? User::factory()->create(['role' => 'Kasi', 'seksi' => $pjlp->seksi, 'status_user' => 'Aktif']);

        if (file_exists(public_path('images/logo-jakarta-utara.png'))) {
            $this->assertStringStartsWith('data:image/png;base64,', RealtimeBadgeCache::logoBase64());
        }

        $kasiBaseline = $this->actingAs($kasi)->getJson('/notifications/unread')->assertOk()->json();
        $basePendingAct = (int) $kasiBaseline['pending_activities_count'];

        $act = Activity::create([
            'user_id' => $pjlp->id,
            'tanggal' => '2026-01-10',
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '09:00:00',
            'kategori' => 'Lainnya',
            'lokasi' => 'Kantor',
            'uraian' => 'Aktivitas uji invalidasi cache badge',
            'status_validasi' => 'Menunggu',
        ]);

        $afterCreateAct = $this->actingAs($kasi)->getJson('/notifications/unread')->assertOk()->json();
        $this->assertSame($basePendingAct + 1, (int) $afterCreateAct['pending_activities_count']);

        app(ActivityService::class)->validateBulk([$act->id], 'Disetujui', 'OK');
        $afterValidateBulk = $this->actingAs($kasi)->getJson('/notifications/unread')->assertOk()->json();
        $this->assertSame($basePendingAct, (int) $afterValidateBulk['pending_activities_count']);

        $superBaseline = $this->actingAs($superadmin)->getJson('/notifications/unread')->assertOk()->json();
        $basePendingIssues = (int) $superBaseline['pending_issues_count'];

        IssueReport::create([
            'ticket_number' => IssueReport::generateTicketNumber(),
            'user_id' => $pjlp->id,
            'judul' => 'Uji Cache Badge Issue',
            'kategori' => 'Aplikasi & Fitur',
            'prioritas' => 'Sedang',
            'deskripsi' => 'Verifikasi invalidasi cache pendingIssuesCount.',
            'status' => 'Menunggu',
        ]);

        $afterIssue = $this->actingAs($superadmin)->getJson('/notifications/unread')->assertOk()->json();
        $this->assertSame($basePendingIssues + 1, (int) $afterIssue['pending_issues_count']);

        AppNotification::send([
            'user_id' => $kasi->id,
            'title' => 'Notif Uji Cache',
            'message' => 'Verifikasi invalidasi cache notifikasi',
        ]);

        $afterNotifSend = $this->actingAs($kasi)->getJson('/notifications/unread')->assertOk()->json();
        $this->assertGreaterThanOrEqual(1, (int) $afterNotifSend['unread_count']);

        $this->actingAs($kasi)->postJson('/notifications/mark-all-read')->assertOk();
        $afterMarkRead = $this->actingAs($kasi)->getJson('/notifications/unread')->assertOk()->json();
        $this->assertSame(0, (int) $afterMarkRead['unread_count']);
    }
}
