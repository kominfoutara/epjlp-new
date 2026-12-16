<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $master = DB::table('seksi')->get(['id', 'nama'])->keyBy('id');
        foreach (['users', 'kategori_aktivitas'] as $table) {
            DB::table($table)->orderBy('id')->chunkById(500, function ($rows) use ($table, $master) {
                foreach ($rows as $row) {
                    $name = $row->seksi;
                    $seksi = $master->get($row->seksi_id);
                    if ($name && (!$seksi || !User::isSameSeksi($name, $seksi->nama))) {
                        throw new RuntimeException("{$table} #{$row->id} belum cocok dengan master seksi.");
                    }
                    if ($table === 'kategori_aktivitas' && !$seksi) {
                        throw new RuntimeException("Kategori #{$row->id} belum punya seksi_id valid.");
                    }
                }
            });
        }

        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('seksi'));
        Schema::table('kategori_aktivitas', fn (Blueprint $table) => $table->dropColumn('seksi'));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->string('seksi', 100)->nullable());
        Schema::table('kategori_aktivitas', fn (Blueprint $table) => $table->string('seksi', 100)->nullable());

        DB::table('users')->whereNotNull('seksi_id')->update([
            'seksi' => DB::raw('(SELECT nama FROM seksi WHERE seksi.id = users.seksi_id)'),
        ]);
        DB::table('kategori_aktivitas')->whereNotNull('seksi_id')->update([
            'seksi' => DB::raw('(SELECT nama FROM seksi WHERE seksi.id = kategori_aktivitas.seksi_id)'),
        ]);
    }
};
