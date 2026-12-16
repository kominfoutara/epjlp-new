<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('dinas_luar', 'tanggal_selesai')) {
            Schema::table('dinas_luar', function (Blueprint $table) {
                $table->date('tanggal_selesai')->nullable();
            });
        }
    }

    public function down(): void
    {
        // Kolom ini juga dimiliki migrasi gabungan; jangan hapus data saat rollback.
    }
};
