<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $indexes = [
            ['aktivitas', ['status_validasi'], 'aktivitas_status_validasi_index'],
            ['aktivitas', ['user_id', 'tanggal', 'status_validasi'], 'aktivitas_user_tanggal_status_index'],
            ['aktivitas', ['status_validasi', 'tanggal'], 'aktivitas_status_tanggal_index'],
            ['dinas_luar', ['status_verifikasi'], 'dinas_luar_status_verifikasi_index'],
            ['dinas_luar', ['waktu'], 'dinas_luar_waktu_index'],
            ['dinas_luar', ['user_id', 'waktu'], 'dinas_luar_user_waktu_index'],
            ['dinas_luar', ['status_verifikasi', 'waktu'], 'dinas_luar_status_waktu_index'],
            ['absensi', ['tanggal', 'keterangan'], 'absensi_tanggal_keterangan_index'],
            ['users', ['role', 'status_user'], 'users_role_status_index'],
            ['users', ['role', 'status_user', Schema::hasColumn('users', 'seksi_id') ? 'seksi_id' : 'seksi'], 'users_role_status_seksi_index'],
            ['kategori_aktivitas', [Schema::hasColumn('kategori_aktivitas', 'seksi_id') ? 'seksi_id' : 'seksi', 'nama'], 'kategori_aktivitas_seksi_nama_index'],
        ];

        foreach ($indexes as [$tableName, $columns, $indexName]) {
            if (! Schema::hasIndex($tableName, $indexName)) {
                Schema::table($tableName, function (Blueprint $table) use ($columns, $indexName) {
                    $table->index($columns, $indexName);
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('aktivitas', function (Blueprint $table) {
            $table->dropIndex('aktivitas_status_validasi_index');
            $table->dropIndex('aktivitas_user_tanggal_status_index');
            $table->dropIndex('aktivitas_status_tanggal_index');
        });

        Schema::table('dinas_luar', function (Blueprint $table) {
            $table->dropIndex('dinas_luar_status_verifikasi_index');
            $table->dropIndex('dinas_luar_waktu_index');
            $table->dropIndex('dinas_luar_user_waktu_index');
            $table->dropIndex('dinas_luar_status_waktu_index');
        });

        Schema::table('absensi', function (Blueprint $table) {
            $table->dropIndex('absensi_tanggal_keterangan_index');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_role_status_index');
            $table->dropIndex('users_role_status_seksi_index');
        });

        Schema::table('kategori_aktivitas', function (Blueprint $table) {
            $table->dropIndex('kategori_aktivitas_seksi_nama_index');
        });
    }
};
