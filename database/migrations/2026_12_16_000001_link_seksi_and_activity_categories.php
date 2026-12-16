<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->foreignId('seksi_id')->nullable()->constrained('seksi')->nullOnDelete());
        Schema::table('kategori_aktivitas', fn (Blueprint $table) => $table->foreignId('seksi_id')->nullable()->constrained('seksi')->nullOnDelete());
        Schema::table('aktivitas', fn (Blueprint $table) => $table->foreignId('kategori_aktivitas_id')->nullable()->constrained('kategori_aktivitas')->nullOnDelete());

        foreach (DB::table('seksi')->get(['id', 'nama']) as $seksi) {
            $names = strcasecmp($seksi->nama, 'ASTIK') === 0 ? ['ASTIK', 'Astik'] : [$seksi->nama];
            DB::table('users')->whereIn('seksi', $names)->update(['seksi_id' => $seksi->id]);
            DB::table('kategori_aktivitas')->whereIn('seksi', $names)->update(['seksi_id' => $seksi->id]);
        }

        foreach (DB::table('kategori_aktivitas')->whereNotNull('seksi_id')->get(['id', 'nama', 'seksi_id']) as $category) {
            DB::table('aktivitas as a')->join('users as u', 'u.id', '=', 'a.user_id')
                ->where('u.seksi_id', $category->seksi_id)->where('a.kategori', $category->nama)
                ->whereNull('a.kategori_aktivitas_id')->update(['kategori_aktivitas_id' => $category->id]);
        }
    }

    public function down(): void
    {
        // Relasi dan data hasil pengisian dipertahankan untuk menghindari kehilangan data.
    }
};
