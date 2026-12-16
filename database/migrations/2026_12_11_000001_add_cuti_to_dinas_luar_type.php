<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE dinas_luar DROP CONSTRAINT IF EXISTS dinas_luar_tipe_check');
            DB::statement("ALTER TABLE dinas_luar ADD CONSTRAINT dinas_luar_tipe_check CHECK (tipe IN ('DL AWAL','DL AKHIR','DL PENUH','SAKIT','IZIN','CUTI'))");
        } elseif (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE dinas_luar MODIFY COLUMN tipe ENUM('DL AWAL','DL AKHIR','DL PENUH','SAKIT','IZIN','CUTI') NOT NULL");
        }
    }

    public function down(): void
    {
        // Menjaga pengajuan CUTI yang sudah tersimpan; rollback skema perlu keputusan manual.
    }
};
