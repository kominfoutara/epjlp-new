<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\AppNotification;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class ActivityLogAndNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_unauthenticated_user_cannot_access_activity_logs(): void
    {
        $response = $this->get('/log-aktivitas');
        $response->assertRedirect('/login');
    }

    public function test_non_superadmin_roles_are_forbidden_from_viewing_activity_logs(): void
    {
        $pjlp = User::where('username', 'ikhwan')->first();
        $kasi = User::where('role', 'Kasi')->first() ?? User::factory()->create(['role' => 'Kasi', 'status_user' => 'Aktif']);
        $kasudin = User::where('role', 'Kasudin')->first() ?? User::factory()->create(['role' => 'Kasudin', 'status_user' => 'Aktif']);

        foreach ([$pjlp, $kasi, $kasudin] as $forbiddenUser) {
            $this->actingAs($forbiddenUser)->get('/log-aktivitas')->assertStatus(403);
            $this->actingAs($forbiddenUser)->getJson('/log-aktivitas/feed')->assertStatus(403);
            $this->actingAs($forbiddenUser)->get('/log-aktivitas/export-csv')->assertStatus(403);
        }
    }

    public function test_superadmin_can_view_login_activity_logs_with_filters_and_excludes_non_login_rows(): void
    {
        $superadmin = User::where('username', 'admin1')->first();

        // Catat log login valid dan beberapa baris historis non-login yang harus dikecualikan
        ActivityLog::record([
            'user_id' => $superadmin->id,
            'user_name' => $superadmin->nama_lengkap,
            'user_role' => $superadmin->role,
            'user_seksi' => $superadmin->seksi,
            'action' => 'LOGIN',
            'module' => 'Autentikasi',
            'description' => 'Test log login valid',
        ]);

        ActivityLog::record([
            'user_id' => $superadmin->id,
            'user_name' => $superadmin->nama_lengkap,
            'user_role' => $superadmin->role,
            'action' => 'TOLAK_AKTIVITAS',
            'module' => 'Aktivitas',
            'description' => 'Log validasi aktivitas historis yang tidak boleh muncul',
        ]);

        ActivityLog::record([
            'user_id' => $superadmin->id,
            'user_name' => $superadmin->nama_lengkap,
            'user_role' => $superadmin->role,
            'action' => 'LAPOR_KENDALA',
            'module' => 'Laporan Kendala',
            'description' => 'Log laporan kendala yang tidak boleh muncul',
        ]);

        $response = $this->actingAs($superadmin)->get('/log-aktivitas?action=LOGIN');
        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('ActivityLog/Index')
            ->has('logs.data')
            ->has('stats')
            ->where('filters.action', 'LOGIN')
            ->where('availableModules', ['Autentikasi'])
            ->where('availableActions', ActivityLog::LOGIN_ACTIONS)
            ->where('logs.data.0.device_info.device_type', fn ($val) => is_string($val) && $val !== '')
            ->where('logs.data', fn ($rows) => collect($rows)->pluck('action')->every(fn ($act) => in_array($act, ActivityLog::LOGIN_ACTIONS, true)))
        );

        // Bahkan ketika query parameter mengarah ke modul/aksi non-login, data non-login tidak boleh tampil
        $this->actingAs($superadmin)->get('/log-aktivitas?action=TOLAK_AKTIVITAS&module=Aktivitas')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('logs.data', 0)
            );

        // Uji filter periode 7 hari hanya menghitung log login
        $oldLogin = ActivityLog::record([
            'user_id' => $superadmin->id,
            'user_name' => $superadmin->nama_lengkap,
            'user_role' => $superadmin->role,
            'action' => 'LOGIN_GAGAL',
            'module' => 'Autentikasi',
            'description' => 'Log login gagal lama di luar 7 hari',
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36',
            'ip_address' => '10.130.56.7',
        ]);
        $oldLogin->created_at = now()->subDays(15);
        $oldLogin->save();

        $this->actingAs($superadmin)->get('/log-aktivitas?period=7_days&action=LOGIN_GAGAL')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('logs.data', 0)
            );
    }

    public function test_user_creation_records_notification_without_non_login_activity_log(): void
    {
        $superadmin = User::where('username', 'admin1')->first();

        $response = $this->actingAs($superadmin)->post('/users', [
            'nama_lengkap' => 'Audit Tester',
            'username' => 'audittester',
            'email' => 'audittester@example.com',
            'password' => 'password123',
            'role' => 'PJLP',
            'seksi' => 'Seksi ASTIK',
            'status_user' => 'Aktif',
            'jam_masuk' => '07:30',
            'jam_pulang' => '16:00',
        ]);

        $response->assertRedirect();

        $this->assertDatabaseMissing('activity_logs', [
            'action' => 'TAMBAH_USER',
            'module' => 'Manajemen User',
        ]);

        $this->assertDatabaseHas('app_notifications', [
            'title' => 'Akun Baru Didaftarkan',
            'role' => 'Superadmin',
        ]);
    }

    public function test_user_notifications_unread_polling_and_mark_as_read(): void
    {
        $pjlp = User::where('username', 'ikhwan')->first();

        // Create direct notification for PJLP
        $notif = AppNotification::send([
            'title' => 'Pengujian Notifikasi Realtime',
            'message' => 'Halo PJLP, ini notifikasi tes.',
            'type' => 'info',
            'module' => 'Aktivitas',
            'target_user_id' => $pjlp->id,
            'link' => '/aktivitas',
        ]);

        // Poll unread count endpoint
        $pollResponse = $this->actingAs($pjlp)->getJson('/notifications/unread');
        $pollResponse->assertStatus(200);
        $pollResponse->assertJson([
            'unread_count' => 1,
        ]);
        $this->assertCount(1, $pollResponse->json('latest'));

        // Mark single notification as read
        $readResponse = $this->actingAs($pjlp)->postJson("/notifications/{$notif->id}/read");
        $readResponse->assertStatus(200);
        $readResponse->assertJson(['success' => true, 'unread_count' => 0]);

        $this->assertDatabaseHas('app_notifications', [
            'id' => $notif->id,
            'is_read' => true,
        ]);
    }

    public function test_user_can_mark_all_notifications_as_read(): void
    {
        $pjlp = User::where('username', 'ikhwan')->first();

        AppNotification::send([
            'title' => 'Notif 1',
            'message' => 'Pesan 1',
            'type' => 'info',
            'target_user_id' => $pjlp->id,
        ]);

        AppNotification::send([
            'title' => 'Notif 2',
            'message' => 'Pesan 2',
            'type' => 'success',
            'target_user_id' => $pjlp->id,
        ]);

        $response = $this->actingAs($pjlp)->postJson('/notifications/mark-all-read');
        $response->assertStatus(200);
        $response->assertJson(['success' => true, 'unread_count' => 0]);

        $this->assertEquals(0, AppNotification::forUser($pjlp)->unread()->count());
    }

    public function test_user_cannot_read_another_users_private_notification(): void
    {
        $pjlp1 = User::where('username', 'ikhwan')->first();
        $pjlp2 = User::where('role', 'PJLP')->where('id', '!=', $pjlp1->id)->first();
        if (!$pjlp2) {
            $pjlp2 = User::create([
                'name' => 'PJLP Dua',
                'nama_lengkap' => 'PJLP Dua',
                'username' => 'pjlpdua',
                'email' => 'pjlpdua@epjlp.com',
                'password' => 'secret123',
                'role' => 'PJLP',
                'seksi' => 'Seksi ASTIK',
                'status_user' => 'Aktif',
            ]);
        }

        $notif = AppNotification::send([
            'title' => 'Rahasia PJLP 1',
            'message' => 'Pesan privat untuk pjlp1',
            'type' => 'info',
            'target_user_id' => $pjlp1->id,
        ]);

        $response = $this->actingAs($pjlp2)->postJson("/notifications/{$notif->id}/read");
        $response->assertStatus(403);
    }

    public function test_activity_log_realtime_feed_and_sensitive_filter(): void
    {
        $pjlp = User::where('username', 'ikhwan')->first();
        $superadmin = User::where('username', 'admin1')->first();

        // PJLP tidak boleh mengakses realtime feed log aktivitas login
        $this->actingAs($pjlp)->getJson('/log-aktivitas/feed')->assertStatus(403);

        $firstLog = ActivityLog::record([
            'user_id' => $superadmin->id,
            'user_name' => $superadmin->nama_lengkap,
            'user_role' => $superadmin->role,
            'action' => 'LOGIN',
            'module' => 'Autentikasi',
            'description' => 'Login awal untuk baseline since_id',
        ]);

        // Baris non-login harus diabaikan dari feed, new_count, latest_id, maupun stats
        ActivityLog::record([
            'user_id' => $superadmin->id,
            'user_name' => $superadmin->nama_lengkap,
            'user_role' => $superadmin->role,
            'action' => 'TOLAK_AKTIVITAS',
            'module' => 'Aktivitas',
            'description' => 'Baris non-login tidak boleh masuk feed',
        ]);

        $sensitiveLog = ActivityLog::record([
            'user_id' => $superadmin->id,
            'user_name' => $superadmin->nama_lengkap,
            'user_role' => $superadmin->role,
            'action' => 'LOGIN_GAGAL',
            'module' => 'Autentikasi',
            'description' => 'Percobaan login gagal uji coba',
        ]);

        // Poll feed dengan since_id = firstLog->id harus mendeteksi entri login gagal baru, bukan TOLAK_AKTIVITAS
        $feedResponse = $this->actingAs($superadmin)
            ->getJson("/log-aktivitas/feed?since_id={$firstLog->id}");

        $feedResponse->assertOk()
            ->assertJsonStructure([
                'logs' => ['data', 'total', 'links'],
                'stats' => ['total', 'today', 'last_hour', 'sensitive_today', 'active_spam_alerts', 'seven_days', 'modules'],
                'new_count',
                'latest_id',
                'server_time',
            ]);

        $this->assertSame(1, $feedResponse->json('new_count'));
        $this->assertSame($sensitiveLog->id, $feedResponse->json('latest_id'));

        $feedActions = collect($feedResponse->json('logs.data'))->pluck('action')->all();
        $this->assertNotContains('TOLAK_AKTIVITAS', $feedActions);

        // Filter aksi sensitif + periode 1 jam terakhir
        $filteredFeed = $this->actingAs($superadmin)
            ->getJson('/log-aktivitas/feed?period=last_hour&sensitive=1');

        $filteredFeed->assertOk();
        $actions = collect($filteredFeed->json('logs.data'))->pluck('action')->all();
        $this->assertContains('LOGIN_GAGAL', $actions);
        $this->assertNotContains('LOGIN', $actions);
        $this->assertNotContains('TOLAK_AKTIVITAS', $actions);
    }

    public function test_activity_log_csv_export_enforces_auth_and_sanitizes_formulas(): void
    {
        $pjlp = User::where('username', 'ikhwan')->first();
        $superadmin = User::where('username', 'admin1')->first();

        $this->actingAs($pjlp)->get('/log-aktivitas/export-csv')->assertStatus(403);

        ActivityLog::record([
            'user_id' => $superadmin->id,
            'user_name' => $superadmin->nama_lengkap,
            'user_role' => $superadmin->role,
            'action' => 'LOGIN_GAGAL',
            'module' => 'Autentikasi',
            'description' => "=CMD(\"calc\")\nbaris-kedua",
            'ip_address' => '10.130.56.20',
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/152.0.0.0 Safari/537.36',
            'properties' => [
                'trigger' => 'Validasi CAPTCHA gagal',
                'network' => [
                    'connection_type' => 'wifi',
                    'effective_type' => '4g',
                    'downlink_mbps' => 8.1,
                    'rtt_ms' => 150,
                ],
            ],
        ]);

        ActivityLog::record([
            'user_id' => $superadmin->id,
            'user_name' => $superadmin->nama_lengkap,
            'user_role' => $superadmin->role,
            'action' => 'TOLAK_AKTIVITAS',
            'module' => 'Aktivitas',
            'description' => 'NON_LOGIN_ROW_SHOULD_NOT_EXPORT',
        ]);

        $response = $this->actingAs($superadmin)->get('/log-aktivitas/export-csv');
        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));

        $csvContent = $response->streamedContent();
        $this->assertStringContainsString('"Tanggal (WIB)","Jam (WIB)"', $csvContent);
        $this->assertStringNotContainsString('Payload Data (JSON)', $csvContent);
        $this->assertStringContainsString('8.1 Mbps / RTT 150 ms', $csvContent);
        $this->assertStringContainsString('Google Chrome 152', $csvContent);
        $this->assertStringContainsString("'=CMD(", $csvContent);
        $this->assertStringNotContainsString('NON_LOGIN_ROW_SHOULD_NOT_EXPORT', $csvContent);

        // Pastikan delimiter titik koma menghasilkan pemisah ';' untuk Excel Indonesia tanpa merusak placeholder '-'
        $semicolonRes = $this->actingAs($superadmin)->get('/log-aktivitas/export-csv?delimiter=semicolon');
        $semicolonRes->assertOk();
        $semicolonCsv = $semicolonRes->streamedContent();
        $this->assertStringContainsString('No;ID Log;Tanggal (WIB);Jam (WIB)', str_replace('"', '', $semicolonCsv));
        $this->assertStringContainsString(';-;', str_replace('"', '', $semicolonCsv));
    }

    public function test_activity_log_excel_export_enforces_auth_and_produces_readable_xlsx(): void
    {
        $pjlp = User::where('username', 'ikhwan')->first();
        $superadmin = User::where('username', 'admin1')->first();

        $this->actingAs($pjlp)->get('/log-aktivitas/export-excel')->assertStatus(403);

        ActivityLog::record([
            'user_id' => $superadmin->id,
            'user_name' => $superadmin->nama_lengkap,
            'user_role' => $superadmin->role,
            'action' => 'SPAM_LOGIN',
            'module' => 'Autentikasi',
            'description' => '=CMD("calc")',
            'ip_address' => '192.168.10.25',
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/152.0.0.0 Safari/537.36',
            'properties' => [
                'trigger' => 'Lockout Rate Limit',
                'network' => [
                    'connection_type' => 'wifi',
                    'effective_type' => '4g',
                ],
            ],
        ]);

        ActivityLog::record([
            'user_id' => $superadmin->id,
            'user_name' => $superadmin->nama_lengkap,
            'user_role' => $superadmin->role,
            'action' => 'TOLAK_AKTIVITAS',
            'module' => 'Aktivitas',
            'description' => 'NON_LOGIN_XLSX_EXCLUDED',
        ]);

        $response = $this->actingAs($superadmin)->get('/log-aktivitas/export-excel');
        $response->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $response->headers->get('Content-Type')
        );

        $tmpFile = tempnam(sys_get_temp_dir(), 'log_xlsx_') . '.xlsx';
        file_put_contents($tmpFile, $response->streamedContent());

        try {
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($tmpFile);
            $sheet = $spreadsheet->getActiveSheet();

            $this->assertSame('LAPORAN LOG AKTIVITAS LOGIN & KEAMANAN AKUN', $sheet->getCell('A1')->getValue());
            $this->assertSame('No', $sheet->getCell('A5')->getValue());
            $this->assertSame('Status Akun', $sheet->getCell('I5')->getValue());
            $this->assertSame('Uraian Aktivitas', $sheet->getCell('V5')->getValue());
            $this->assertSame('SPAM_LOGIN', $sheet->getCell('J6')->getValue());
            $this->assertSame("'=CMD(\"calc\")", $sheet->getCell('V6')->getValue());

            $allCells = json_encode($sheet->toArray());
            $this->assertIsString($allCells);
            $this->assertStringNotContainsString('NON_LOGIN_XLSX_EXCLUDED', $allCells);
        } finally {
            @unlink($tmpFile);
        }
    }

    public function test_login_records_exact_asia_jakarta_timestamp_once_and_updates_realtime_feed(): void
    {
        $superadmin = User::where('username', 'admin1')->first();
        $pjlp = User::factory()->create([
            'nama_lengkap' => 'PJLP Realtime Login',
            'role' => 'PJLP',
            'seksi' => 'Seksi ASTIK',
            'status_user' => 'Aktif',
        ]);

        // Ambil baseline feed sebagai Superadmin
        $baselineRes = $this->actingAs($superadmin)->getJson('/log-aktivitas/feed');
        $baselineRes->assertOk();
        $baselineId = (int) $baselineRes->json('latest_id');
        $baselineVer = (int) $baselineRes->json('feed_ver');

        // Cek fast-path unchanged ketika belum ada aktivitas baru
        $unchangedRes = $this->actingAs($superadmin)
            ->getJson("/log-aktivitas/feed?since_id={$baselineId}&feed_ver={$baselineVer}");
        $unchangedRes->assertOk()
            ->assertJson([
                'unchanged' => true,
                'feed_ver' => $baselineVer,
            ]);

        // Simulasikan user baru login dengan waktu WIB persis
        $frozenNow = Carbon::create(2026, 11, 27, 14, 5, 30, 'Asia/Jakarta');
        Carbon::setTestNow($frozenNow);

        try {
            Auth::guard('web')->logout();
            $this->flushSession();

            $loginRes = $this->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/152.0.0.0 Safari/537.36',
            ])->post('/login', [
                'email' => $pjlp->email,
                'password' => 'password',
            ]);

            $loginRes->assertRedirect(route('dashboard', absolute: false));

            $loginLogs = ActivityLog::where('user_id', $pjlp->id)
                ->where('action', 'LOGIN')
                ->get();

            $this->assertCount(1, $loginLogs);
            $log = $loginLogs->first();
            $this->assertSame('Autentikasi', $log->module);
            $this->assertSame('2026-11-27 14:05:30', $log->created_at->copy()->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'));
            $this->assertSame('27 Nov 2026, 14:05:30 WIB', $log->properties['waktu_login'] ?? null);
            $this->assertSame('Form Login', $log->properties['metode'] ?? null);
            $this->assertSame('Asia/Jakarta', $log->properties['timezone'] ?? null);
            $this->assertStringContainsString('14:05:30 WIB', $log->description);

            // Feed realtime harus langsung melihat versi berubah dan mengembalikan entri login baru
            $liveFeed = $this->actingAs($superadmin)
                ->getJson("/log-aktivitas/feed?since_id={$baselineId}&feed_ver={$baselineVer}");

            $liveFeed->assertOk()
                ->assertJson(['unchanged' => false]);
            $this->assertGreaterThanOrEqual(1, $liveFeed->json('new_count'));
            $this->assertGreaterThan($baselineVer, $liveFeed->json('feed_ver'));
            $this->assertSame($pjlp->nama_lengkap, $liveFeed->json('logs.data.0.user_name'));
            $this->assertSame('LOGIN', $liveFeed->json('logs.data.0.action'));

            // Simulasikan auto-login via remember event pada request terpisah
            request()->attributes->remove('_activity_login_logged_' . $pjlp->id);
            event(new Login('web', $pjlp, true));

            $allUserLogins = ActivityLog::where('user_id', $pjlp->id)
                ->where('action', 'LOGIN')
                ->get();
            $this->assertCount(2, $allUserLogins);
            $this->assertTrue((bool) ($allUserLogins->last()->properties['remember_me'] ?? false));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_repeated_failed_login_spam_notifies_superadmin_and_pins_to_first_row(): void
    {
        $superadmin = User::where('username', 'admin1')->first();
        $pjlp = User::where('username', 'ikhwan')->first();

        // 2 kali salah password masih dianggap salah ketik wajar (LOGIN_GAGAL, belum trigger spam alert)
        for ($i = 1; $i <= 2; $i++) {
            $this->post('/login', [
                'email' => $pjlp->username,
                'password' => 'wrong-password-' . $i,
            ])->assertSessionHasErrors('email');
        }

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $pjlp->id,
            'action' => 'LOGIN_GAGAL',
        ]);
        $this->assertDatabaseMissing('activity_logs', [
            'user_id' => $pjlp->id,
            'action' => 'SPAM_LOGIN',
        ]);

        // Percobaan ke-3 berturut-turut melewati ambang spam -> tercatat SPAM_LOGIN & notif Superadmin
        $this->post('/login', [
            'email' => $pjlp->username,
            'password' => 'wrong-password-3',
        ])->assertSessionHasErrors('email');

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $pjlp->id,
            'action' => 'SPAM_LOGIN',
            'module' => 'Autentikasi',
        ]);

        $this->assertTrue(
            AppNotification::where('role', 'Superadmin')
                ->where('type', 'danger')
                ->where('title', 'Peringatan Keamanan: Spam Login')
                ->where('message', 'like', "%{$pjlp->nama_lengkap}%")
                ->exists()
        );

        // Buat aktivitas login normal lain yang lebih baru (ID lebih besar) setelah spam login
        ActivityLog::record([
            'user_id' => $superadmin->id,
            'user_name' => $superadmin->nama_lengkap,
            'user_role' => $superadmin->role,
            'action' => 'LOGIN',
            'module' => 'Autentikasi',
            'description' => 'Login normal setelah kejadian spam login',
        ]);

        // SPAM_LOGIN harus tetap dinaikkan ke baris pertama pada daftar & feed realtime
        $this->actingAs($superadmin)->get('/log-aktivitas')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('logs.data.0.action', 'SPAM_LOGIN')
                ->where('logs.data.0.user_id', $pjlp->id)
                ->where('stats.active_spam_alerts', fn ($count) => $count >= 1)
            );

        $feedRes = $this->actingAs($superadmin)->getJson('/log-aktivitas/feed');
        $feedRes->assertOk();
        $this->assertSame('SPAM_LOGIN', $feedRes->json('logs.data.0.action'));
        $this->assertSame($pjlp->id, $feedRes->json('logs.data.0.user_id'));

        // Superadmin langsung menerima notifikasi warning lewat endpoint unread notifications
        $notifRes = $this->actingAs($superadmin)->getJson('/notifications/unread');
        $notifRes->assertOk();
        $this->assertGreaterThanOrEqual(1, $notifRes->json('unread_count'));
    }

    public function test_rapid_successful_login_spam_triggers_alert_and_pins_first_row(): void
    {
        $superadmin = User::where('username', 'admin1')->first();
        $spamUser = User::factory()->create([
            'nama_lengkap' => 'Pelaku Spam Sukses',
            'role' => 'PJLP',
            'seksi' => 'Seksi ASTIK',
            'status_user' => 'Aktif',
        ]);

        for ($i = 1; $i <= 4; $i++) {
            Auth::guard('web')->logout();
            $this->flushSession();
            $this->post('/login', [
                'email' => $spamUser->email,
                'password' => 'password',
            ])->assertRedirect(route('dashboard', absolute: false));
        }

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $spamUser->id,
            'action' => 'SPAM_LOGIN',
            'module' => 'Autentikasi',
        ]);

        $this->assertTrue(
            AppNotification::where('role', 'Superadmin')
                ->where('type', 'danger')
                ->where('message', 'like', '%Pelaku Spam Sukses%')
                ->exists()
        );

        ActivityLog::record([
            'user_id' => $superadmin->id,
            'user_name' => $superadmin->nama_lengkap,
            'user_role' => $superadmin->role,
            'action' => 'LOGIN',
            'module' => 'Autentikasi',
            'description' => 'Login lain setelah spam login berulang',
        ]);

        $feed = $this->actingAs($superadmin)->getJson('/log-aktivitas/feed');
        $feed->assertOk();
        $this->assertSame('SPAM_LOGIN', $feed->json('logs.data.0.action'));
        $this->assertSame($spamUser->id, $feed->json('logs.data.0.user_id'));
    }

    public function test_sensitive_filter_excludes_normal_login_while_keeping_suspicious_logins(): void
    {
        $superadmin = User::where('username', 'admin1')->first();

        ActivityLog::record([
            'user_id' => $superadmin->id,
            'user_name' => $superadmin->nama_lengkap,
            'user_role' => $superadmin->role,
            'action' => 'LOGIN',
            'module' => 'Autentikasi',
            'description' => 'Login normal',
        ]);

        ActivityLog::record([
            'user_id' => $superadmin->id,
            'user_name' => $superadmin->nama_lengkap,
            'user_role' => $superadmin->role,
            'action' => 'LOGIN_GAGAL',
            'module' => 'Autentikasi',
            'description' => 'Login gagal mencurigakan',
        ]);

        ActivityLog::record([
            'user_id' => $superadmin->id,
            'user_name' => $superadmin->nama_lengkap,
            'user_role' => $superadmin->role,
            'action' => 'SPAM_LOGIN',
            'module' => 'Autentikasi',
            'description' => 'Spam login mencurigakan',
        ]);

        ActivityLog::record([
            'user_id' => $superadmin->id,
            'user_name' => $superadmin->nama_lengkap,
            'user_role' => $superadmin->role,
            'action' => 'HAPUS_USER',
            'module' => 'Manajemen User',
            'description' => 'Log non-login lama yang harus selalu diabaikan',
        ]);

        $sensitiveRes = $this->actingAs($superadmin)->get('/log-aktivitas?sensitive=1');
        $sensitiveRes->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.sensitive', true)
                ->where('logs.data', fn ($rows) => collect($rows)->pluck('action')->contains('LOGIN_GAGAL')
                    && collect($rows)->pluck('action')->contains('SPAM_LOGIN')
                    && ! collect($rows)->pluck('action')->contains('LOGIN')
                    && ! collect($rows)->pluck('action')->contains('HAPUS_USER'))
            );

        $loginRes = $this->actingAs($superadmin)->get('/log-aktivitas?action=LOGIN');
        $loginRes->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.action', 'LOGIN')
                ->where('filters.sensitive', false)
                ->where('logs.data', fn ($rows) => collect($rows)->pluck('action')->contains('LOGIN')
                    && ! collect($rows)->pluck('action')->contains('LOGIN_GAGAL')
                    && ! collect($rows)->pluck('action')->contains('SPAM_LOGIN')
                    && ! collect($rows)->pluck('action')->contains('HAPUS_USER'))
            );
    }

    public function test_all_users_login_and_logout_record_realtime_network_ip_device_and_session_duration(): void
    {
        $superadmin = User::where('username', 'admin1')->first();
        $kasi = User::where('role', 'Kasi')->first() ?? User::factory()->create([
            'nama_lengkap' => 'Kasi Realtime Monitor',
            'role' => 'Kasi',
            'seksi' => 'Seksi ASTIK',
            'status_user' => 'Aktif',
        ]);

        $loginTime = Carbon::create(2026, 11, 27, 9, 0, 0, 'Asia/Jakarta');
        Carbon::setTestNow($loginTime);

        try {
            Auth::guard('web')->logout();
            $this->flushSession();

            $this->withServerVariables(['REMOTE_ADDR' => '192.168.10.25'])
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
                ])
                ->post('/login', [
                    'email' => $kasi->username,
                    'password' => 'password',
                    'client_context' => [
                        'network' => [
                            'type' => 'wifi',
                            'effective_type' => '4g',
                            'downlink' => 54.2,
                            'rtt' => 16,
                        ],
                        'client' => [
                            'platform' => 'Windows',
                            'platform_version' => '15.0.0',
                            'browser' => 'Google Chrome',
                            'browser_version' => '131.0.6778.86',
                            'mobile' => false,
                            'screen' => '1920x1080',
                        ],
                    ],
                ])->assertRedirect();

            $loginLog = ActivityLog::where('user_id', $kasi->id)
                ->where('action', 'LOGIN')
                ->latest('id')
                ->first();

            $this->assertNotNull($loginLog);
            $this->assertSame('192.168.10.25', $loginLog->ip_address);
            $this->assertSame('Wi-Fi (4G) • Intranet Kantor / LAN (192.168.10.0/24)', $loginLog->network_info['name']);
            $this->assertSame('Windows 11', $loginLog->device_info['os']);
            $this->assertSame('Google Chrome 131', $loginLog->device_info['browser']);

            $logoutTime = $loginTime->copy()->addMinutes(75);
            Carbon::setTestNow($logoutTime);

            $this->withServerVariables(['REMOTE_ADDR' => '192.168.10.25'])
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36',
                ])
                ->post('/logout', [
                    'client_context' => [
                        'network' => [
                            'type' => 'cellular',
                            'effective_type' => '4g',
                        ],
                        'client' => [
                            'platform' => 'Android',
                            'platform_version' => '14.0.0',
                            'model' => 'SM-S918B',
                            'browser' => 'Google Chrome',
                            'browser_version' => '130.0.0.0',
                            'mobile' => true,
                        ],
                    ],
                ])->assertRedirect('/');

            $logoutLogs = ActivityLog::where('user_id', $kasi->id)
                ->where('action', 'LOGOUT')
                ->get();

            $this->assertCount(1, $logoutLogs);
            $logoutLog = $logoutLogs->first();
            $this->assertSame('27 Nov 2026, 10:15:00 WIB', $logoutLog->properties['waktu_logout'] ?? null);
            $this->assertSame('27 Nov 2026, 09:00:00 WIB', $logoutLog->properties['waktu_login_terakhir'] ?? null);
            $this->assertSame('1 jam 15 menit', $logoutLog->properties['durasi_sesi'] ?? null);
            $this->assertSame('Jaringan Seluler (4G) • Intranet Kantor / LAN (192.168.10.0/24)', $logoutLog->network_info['name']);
            $this->assertSame('Mobile', $logoutLog->device_info['device_type']);
            $this->assertSame('SM-S918B', $logoutLog->device_info['device_model']);

            // Feed realtime & filter LOGOUT + pencarian jaringan Wi-Fi harus berfungsi akurat
            $feedLogout = $this->actingAs($superadmin)->getJson('/log-aktivitas/feed?action=LOGOUT');
            $feedLogout->assertOk();
            $this->assertSame('LOGOUT', $feedLogout->json('logs.data.0.action'));
            $this->assertSame('1 jam 15 menit', $feedLogout->json('logs.data.0.properties.durasi_sesi'));

            $wifiSearch = $this->actingAs($superadmin)->getJson('/log-aktivitas/feed?search=wifi');
            $wifiSearch->assertOk();
            $this->assertGreaterThanOrEqual(1, count($wifiSearch->json('logs.data')));

            $csvRes = $this->actingAs($superadmin)->get('/log-aktivitas/export-csv');
            $csvRes->assertOk();
            $csvContent = $csvRes->streamedContent();
            $this->assertStringContainsString('Nama Jaringan', $csvContent);
            $this->assertStringContainsString('Intranet Kantor / LAN (192.168.10.0/24)', $csvContent);
            $this->assertStringContainsString('SM-S918B', $csvContent);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_expired_temporary_user_forced_logout_records_logout_safely(): void
    {
        $tempUser = User::factory()->create([
            'nama_lengkap' => 'Calon PJLP Expired',
            'username' => 'tempexpired01',
            'role' => 'Temporary',
            'status_user' => 'Aktif',
            'is_temporary' => true,
            'temporary_expires_at' => now()->subMinute(),
        ]);

        $this->actingAs($tempUser)
            ->withServerVariables(['REMOTE_ADDR' => '10.130.56.88'])
            ->get('/pendaftaran')
            ->assertRedirect(route('login'));

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => null,
            'user_name' => 'Calon PJLP Expired',
            'action' => 'LOGOUT',
            'module' => 'Autentikasi',
            'ip_address' => '10.130.56.88',
        ]);
    }

    public function test_superadmin_can_lock_and_unlock_spam_account_from_activity_log_detail_enforcing_security(): void
    {
        $superadmin = User::where('username', 'admin1')->first();
        $pjlp = User::where('username', 'ikhwan')->first();
        $kasi = User::where('role', 'Kasi')->first() ?? User::factory()->create(['role' => 'Kasi', 'status_user' => 'Aktif']);
        $targetPjlp = User::factory()->create([
            'nama_lengkap' => 'PJLP Target Spam',
            'username' => 'targetspam01',
            'role' => 'PJLP',
            'status_user' => 'Aktif',
        ]);

        // Role selain Superadmin dilarang mengunci atau membuka kunci akun lewat menu Log Aktivitas
        $this->actingAs($pjlp)
            ->patchJson("/log-aktivitas/users/{$targetPjlp->id}/toggle-lock", ['mode' => 'lock'])
            ->assertStatus(403);
        $this->actingAs($kasi)
            ->patchJson("/log-aktivitas/users/{$targetPjlp->id}/toggle-lock", ['mode' => 'lock'])
            ->assertStatus(403);

        // Superadmin tidak dapat membekukan akunnya sendiri
        $this->actingAs($superadmin)
            ->patchJson("/log-aktivitas/users/{$superadmin->id}/toggle-lock", ['mode' => 'lock'])
            ->assertStatus(422);

        // Pastikan sesi guest bersih sebelum simulasi spam login (6x agar melewati ambang spam & rate limit)
        Auth::guard('web')->logout();
        $this->flushSession();
        for ($i = 1; $i <= 6; $i++) {
            $this->post('/login', [
                'email' => $targetPjlp->username,
                'password' => "salah-{$i}",
            ])->assertSessionHasErrors('email');
        }

        // Pastikan baris SPAM_LOGIN menyertakan status akun target aktif untuk modal detail
        $this->actingAs($superadmin)->get('/log-aktivitas')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('logs.data.0.action', 'SPAM_LOGIN')
                ->where('logs.data.0.user.id', $targetPjlp->id)
                ->where('logs.data.0.user.status_user', 'Aktif')
            );

        // Kunci / bekukan akun target dari modal detail Log Aktivitas
        $lockResponse = $this->actingAs($superadmin)
            ->patchJson("/log-aktivitas/users/{$targetPjlp->id}/toggle-lock", ['mode' => 'lock']);

        $lockResponse->assertOk()
            ->assertJson([
                'success' => true,
                'user_id' => $targetPjlp->id,
                'status_user' => 'Suspend',
                'is_locked' => true,
            ]);

        $targetPjlp->refresh();
        $this->assertSame('Suspend', $targetPjlp->status_user);
        $this->assertNull($targetPjlp->remember_token);
        $this->assertTrue(
            AppNotification::where('role', 'Superadmin')
                ->where('title', 'Akun Dikunci / Dibekukan')
                ->where('message', 'like', "%{$targetPjlp->username}%")
                ->exists()
        );

        // Sesi yang terlanjur aktif milik akun dibekukan wajib langsung diputus pada request berikutnya
        $this->actingAs($targetPjlp)
            ->get('/dashboard')
            ->assertRedirect(route('login'));

        // Akun yang sedang dibekukan tidak boleh bisa login kembali
        Auth::guard('web')->logout();
        $this->flushSession();
        $this->post('/login', [
            'email' => $targetPjlp->username,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        // Buka kembali akses akun target oleh Superadmin
        $unlockResponse = $this->actingAs($superadmin)
            ->patchJson("/log-aktivitas/users/{$targetPjlp->id}/toggle-lock", ['mode' => 'unlock']);

        $unlockResponse->assertOk()
            ->assertJson([
                'success' => true,
                'user_id' => $targetPjlp->id,
                'status_user' => 'Aktif',
                'is_locked' => false,
            ]);

        $targetPjlp->refresh();
        $this->assertSame('Aktif', $targetPjlp->status_user);
        $this->assertTrue(
            AppNotification::where('role', 'Superadmin')
                ->where('title', 'Akun Dibuka Kembali')
                ->where('message', 'like', "%{$targetPjlp->username}%")
                ->exists()
        );

        // Setelah dibuka kembali dan rate limiter dibersihkan, target langsung dapat login normal kembali
        Auth::guard('web')->logout();
        $this->flushSession();
        $this->post('/login', [
            'email' => $targetPjlp->username,
            'password' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));
    }
}
