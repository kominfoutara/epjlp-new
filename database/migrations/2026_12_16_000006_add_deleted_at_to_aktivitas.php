<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('aktivitas', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        // Nilai deleted_at dipertahankan agar riwayat penghapusan tidak hilang.
    }
};
