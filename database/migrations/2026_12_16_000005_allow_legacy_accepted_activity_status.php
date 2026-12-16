<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE aktivitas DROP CONSTRAINT IF EXISTS aktivitas_status_validasi_check');
            DB::statement("ALTER TABLE aktivitas ADD CONSTRAINT aktivitas_status_validasi_check CHECK (status_validasi IN ('Menunggu', 'Disetujui', 'Diterima', 'Ditolak'))");
        } elseif (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE aktivitas MODIFY COLUMN status_validasi ENUM('Menunggu', 'Disetujui', 'Diterima', 'Ditolak') NOT NULL DEFAULT 'Menunggu'");
        }
    }

    public function down(): void
    {
        // Diterima dipakai oleh data lama; rollback tidak boleh menolak baris tersebut.
    }
};
