<?php

use Illuminate\Database\Migrations\Migration;
return new class extends Migration {
    public function up(): void
    {
        // Arsip transisi dihapus sebelum deployment awal. Tidak diperlukan oleh aplikasi.
    }

    public function down(): void
    {
        // Arsip tidak dihapus oleh rollback agar riwayat lama tetap dapat dipulihkan.
    }
};
