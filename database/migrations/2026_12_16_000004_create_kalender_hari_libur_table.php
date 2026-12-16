<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('kalender_hari_libur', function (Blueprint $table) {
            $table->id();
            $table->date('tanggal')->index();
            $table->string('jenis', 30);
            $table->string('nama');
            $table->string('sumber', 20);
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['tanggal', 'jenis', 'nama', 'sumber'], 'kalender_libur_identitas_unique');
        });
    }

    public function down(): void
    {
        // Kalender dipertahankan agar koreksi admin tidak hilang saat rollback.
    }
};
