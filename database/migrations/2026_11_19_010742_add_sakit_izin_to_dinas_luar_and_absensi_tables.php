<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE dinas_luar MODIFY COLUMN tipe ENUM('DL AWAL', 'DL AKHIR', 'DL PENUH', 'SAKIT', 'IZIN') NOT NULL");
            DB::statement("ALTER TABLE absensi MODIFY COLUMN keterangan ENUM('WFO','IZIN AWAL','IZIN AKHIR','IZIN PENUH','IZIN','SAKIT','CUTI','ALPA','DL AWAL','DL AKHIR','DL PENUH','WFH','DL DITOLAK') NULL");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE dinas_luar MODIFY COLUMN tipe ENUM('DL AWAL', 'DL AKHIR', 'DL PENUH') NOT NULL");
            DB::statement("ALTER TABLE absensi MODIFY COLUMN keterangan ENUM('WFO','IZIN AWAL','IZIN AKHIR','IZIN PENUH','SAKIT','CUTI','ALPA','DL AWAL','DL AKHIR','DL PENUH','WFH','DL DITOLAK') NULL");
        }
    }
};
