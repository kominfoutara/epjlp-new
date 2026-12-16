<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('kategori_aktivitas', fn (Blueprint $table) => $table->unique(['seksi_id', 'nama'], 'kategori_aktivitas_seksi_nama_unique'));
    }

    public function down(): void
    {
        // Constraint dipertahankan agar kategori tidak kembali duplikat.
    }
};
