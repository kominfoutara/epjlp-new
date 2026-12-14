<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('dinas_luar', 'tanggal_selesai')) {
            Schema::table('dinas_luar', function (Blueprint $table) {
                $table->date('tanggal_selesai')->nullable()->after('waktu');
            });
        }

        $driver = DB::getDriverName();
        if ($driver === 'pgsql') {
            DB::statement("ALTER TABLE dinas_luar DROP CONSTRAINT IF EXISTS dinas_luar_tipe_check");
            DB::statement("ALTER TABLE dinas_luar ADD CONSTRAINT dinas_luar_tipe_check CHECK (tipe::text = ANY (ARRAY['DL AWAL','DL AKHIR','DL PENUH','SAKIT','IZIN','CUTI']::text[]))");
        } elseif ($driver === 'mysql') {
            DB::statement("ALTER TABLE dinas_luar MODIFY COLUMN tipe ENUM('DL AWAL', 'DL AKHIR', 'DL PENUH', 'SAKIT', 'IZIN', 'CUTI') NOT NULL");
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('dinas_luar', 'tanggal_selesai')) {
            Schema::table('dinas_luar', function (Blueprint $table) {
                $table->dropColumn('tanggal_selesai');
            });
        }

        $driver = DB::getDriverName();
        if ($driver === 'pgsql') {
            DB::statement("ALTER TABLE dinas_luar DROP CONSTRAINT IF EXISTS dinas_luar_tipe_check");
            DB::statement("ALTER TABLE dinas_luar ADD CONSTRAINT dinas_luar_tipe_check CHECK (tipe::text = ANY (ARRAY['DL AWAL','DL AKHIR','DL PENUH','SAKIT','IZIN']::text[]))");
        } elseif ($driver === 'mysql') {
            DB::statement("ALTER TABLE dinas_luar MODIFY COLUMN tipe ENUM('DL AWAL', 'DL AKHIR', 'DL PENUH', 'SAKIT', 'IZIN') NOT NULL");
        }
    }
};
