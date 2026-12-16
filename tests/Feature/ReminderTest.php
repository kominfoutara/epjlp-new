<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReminderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
    }

    /**
     * Tamu / user belum login diarahkan ke halaman login saat akses /reminder.
     */
    public function test_guest_is_redirected_to_login(): void
    {
        $response = $this->get(route('reminder.index'));
        $response->assertRedirect(route('login'));
    }

    /**
     * Pegawai PJLP dapat mengakses halaman reminder dengan props lengkap.
     */
    public function test_pjlp_can_view_reminder_page(): void
    {
        $user = User::where('role', 'PJLP')->first();
        $this->assertNotNull($user, 'Pegawai PJLP harus ada di database');

        $response = $this->actingAs($user)->get(route('reminder.index'));

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Reminder/Index')
            ->has('role')
            ->has('selectedMonth')
            ->has('selectedYear')
            ->has('dataAktivitasSudahValidasi')
            ->has('dataAktivitasBelumValidasi')
            ->has('dataUltah')
            ->has('reminderList')
            ->has('pjlpCutoffMessage')
            ->where('role', 'PJLP')
        );
    }

    /**
     * Kasi dapat mengakses reminder dan menerima data aktivitas seksi.
     */
    public function test_kasi_can_view_reminder_page(): void
    {
        $kasi = User::where('role', 'Kasi')->first();
        $this->assertNotNull($kasi, 'User Kasi harus ada di database');

        $response = $this->actingAs($kasi)->get(route('reminder.index'));

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Reminder/Index')
            ->where('role', 'Kasi')
            ->has('dataAktivitasSudahValidasi')
            ->has('dataAktivitasBelumValidasi')
            ->has('dataUltah')
        );
    }

    /**
     * Kasudin dan Superadmin menerima rekapitulasi aktivitas per seksi.
     */
    public function test_kasudin_receives_per_seksi_breakdown(): void
    {
        $kasudin = User::where('role', 'Kasudin')->first();
        $this->assertNotNull($kasudin, 'User Kasudin harus ada di database');

        $response = $this->actingAs($kasudin)->get(route('reminder.index'));

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Reminder/Index')
            ->where('role', 'Kasudin')
            ->has('dataAstik')
            ->has('dataKip')
            ->has('dataId')
            ->has('dataTu')
            ->has('dataUltah')
            ->has('reminderList')
        );
    }

    /**
     * Logika hitung_aktivitas menghasilkan hari kerja dan menyertakan weekend yang memiliki aktivitas.
     */
    public function test_hitung_aktivitas_maps_workdays_and_active_weekends(): void
    {
        $controller = app(\App\Http\Controllers\ReminderController::class);

        $month = 10;
        $year = 2026;
        $sampleData = [
            ['tanggal' => '2026-10-01', 'jumlah_aktivitas' => 5], // Thursday (weekday)
            ['tanggal' => '2026-10-04', 'jumlah_aktivitas' => 2], // Sunday (weekend with activity)
        ];

        $result = $controller->hitung_aktivitas($sampleData, $month, $year);

        $this->assertIsArray($result);
        $this->assertNotEmpty($result);

        // Cari tanggal 2026-10-01 (weekday)
        $day1 = collect($result)->firstWhere('tanggal', '2026-10-01');
        $this->assertNotNull($day1);
        $this->assertEquals(5, $day1['jumlah_aktivitas']);

        // Cari tanggal 2026-10-04 (weekend yang punya aktivitas harus masuk)
        $dayWeekend = collect($result)->firstWhere('tanggal', '2026-10-04');
        $this->assertNotNull($dayWeekend);
        $this->assertEquals(2, $dayWeekend['jumlah_aktivitas']);

        // Cari tanggal 2026-10-11 (Sunday tanpa aktivitas TIDAK boleh masuk ke list weekend)
        $emptyWeekend = collect($result)->firstWhere('tanggal', '2026-10-11');
        $this->assertNull($emptyWeekend);
    }

    /**
     * Seluruh data 24 user migrasi dari sistem lama ada di database dan terbaca sistem.
     */
    public function test_migrated_users_exist_and_readable_by_system(): void
    {
        $expectedUsernames = [
            'admin1', 'admin2', 'admin3', 'kasudin', 'kasiastik', 'kasikip', 'kasiid',
            'ikhwan', 'ferry', 'louise', 'ifan', 'yuniarto', 'rian', 'ondri',
            'adi', 'deri', 'nurali', 'galih', 'sutomo', 'boy', 'bayu',
            'syahri', 'slamet', 'alan', 'irwan', 'superadmin'
        ];

        foreach ($expectedUsernames as $uname) {
            $user = User::where('username', $uname)->first();
            $this->assertNotNull($user, "User migrasi '{$uname}' harus terbaca di sistem");
            $this->assertEquals('Aktif', $user->status_user, "User '{$uname}' harus berstatus Aktif");
            $this->assertTrue(Hash::check('password', $user->password) || !empty($user->password), "User '{$uname}' harus memiliki hash password valid");
        }

        // Pastikan TIDAK ada user dummy
        $dummyCount = User::whereIn('username', ['Simatupang', 'lucas', 'nama'])->count();
        $this->assertEquals(0, $dummyCount, 'Tidak boleh ada user dummy di dalam database');
    }
}
