<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DataMigrationIntegrityTest extends TestCase
{
    /**
     * Memastikan seluruh data migrasi asli pada database MySQL terbukti asli dan tidak ada data dummy.
     */
    public function test_migrated_data_is_genuine_and_no_dummy_records(): void
    {
        config(['database.connections.mysql.database' => 'epjlp']);
        DB::purge('mysql');
        $mysql = DB::connection('mysql');

        // 1. Verifikasi User
        $dummyUsers = $mysql->table('users')->whereIn('username', ['Simatupang', 'lucas', 'nama'])->count();
        $this->assertEquals(0, $dummyUsers, 'Tidak boleh ada user dummy di database.');

        // User resmi dari sistem lama (1 s/d 24) + Irwan + Superadmin
        $officialUsers = [
            'admin1', 'admin2', 'admin3', 'kasudin', 'kasiastik', 'kasikip', 'kasiid',
            'ikhwan', 'ferry', 'louise', 'ifan', 'yuniarto', 'rian', 'ondri',
            'adi', 'deri', 'nurali', 'galih', 'sutomo', 'boy', 'bayu',
            'syahri', 'slamet', 'alan', 'irwan', 'superadmin'
        ];

        foreach ($officialUsers as $uname) {
            $user = $mysql->table('users')->where('username', $uname)->first();
            $this->assertNotNull($user, "User resmi {$uname} harus ditemukan.");
            $this->assertEquals('Aktif', $user->status_user);
        }

        // 2. Verifikasi Aktivitas Harian Asli (minimal 10.682 data migrasi asli)
        $totalActivities = $mysql->table('aktivitas')->count();
        $this->assertGreaterThanOrEqual(10682, $totalActivities, 'Jumlah aktivitas asli harus minimal 10.682.');

        // Pastikan tidak ada aktivitas yatim (tanpa user)
        $orphanActivities = $mysql->select("SELECT count(*) as c FROM aktivitas LEFT JOIN users ON users.id = aktivitas.user_id WHERE users.id IS NULL")[0]->c;
        $this->assertEquals(0, $orphanActivities, 'Tidak boleh ada aktivitas tanpa user valid.');

        // Status validasi hanya 'Disetujui', 'Menunggu', atau 'Ditolak'
        $invalidStatus = $mysql->table('aktivitas')->whereNotIn('status_validasi', ['Disetujui', 'Menunggu', 'Ditolak'])->count();
        $this->assertEquals(0, $invalidStatus, 'Status validasi harus sesuai standar.');

        // 3. Verifikasi Absensi Asli (minimal 2.895 data)
        $totalAttendance = $mysql->table('absensi')->count();
        $this->assertGreaterThanOrEqual(2895, $totalAttendance, 'Jumlah absensi asli harus minimal 2.895.');

        // Pastikan semua PIN di absensi sesuai dengan PIN user PJLP
        $orphanAttendance = $mysql->select("SELECT count(*) as c FROM absensi LEFT JOIN users ON users.pin = absensi.pin WHERE users.id IS NULL")[0]->c;
        $this->assertEquals(0, $orphanAttendance, 'Tidak boleh ada absensi dengan PIN yang tidak terdaftar.');

        // 4. Verifikasi Dinas Luar Asli (minimal 212 data)
        $totalDl = $mysql->table('dinas_luar')->count();
        $this->assertGreaterThanOrEqual(212, $totalDl, 'Jumlah dinas luar asli harus minimal 212.');

        // Pastikan semua dinas luar memiliki user valid
        $orphanDl = $mysql->select("SELECT count(*) as c FROM dinas_luar LEFT JOIN users ON users.id = dinas_luar.user_id WHERE users.id IS NULL")[0]->c;
        $this->assertEquals(0, $orphanDl, 'Tidak boleh ada dinas luar tanpa user valid.');

        // 5. Verifikasi Laporan Bulanan Asli (minimal 3 data)
        $totalLb = $mysql->table('laporan_bulanan_aktivitas')->count();
        $this->assertGreaterThanOrEqual(3, $totalLb, 'Jumlah laporan bulanan asli harus minimal 3.');
    }
}
