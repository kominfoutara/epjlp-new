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
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->foreignId('seksi_id')->nullable()->constrained('seksi')->nullOnDelete();
            $table->index(['seksi_id', 'created_at']);
        });

        $seksi = DB::table('seksi')->get(['id', 'nama']);
        DB::table('users')->orderBy('id')->chunkById(500, function ($users) use ($seksi) {
            foreach ($users as $user) {
                $match = $user->seksi
                    ? $seksi->first(fn ($item) => User::isSameSeksi($item->nama, $user->seksi))
                    : $seksi->firstWhere('id', $user->seksi_id);
                if ($match && ($user->seksi_id !== $match->id || $user->seksi !== $match->nama)) {
                    DB::table('users')->where('id', $user->id)->update([
                        'seksi_id' => $match->id,
                        'seksi' => $match->nama,
                    ]);
                }
            }
        });
        DB::table('activity_logs')->orderBy('id')->chunkById(500, function ($logs) use ($seksi) {
            foreach ($logs as $log) {
                $match = $seksi->first(fn ($item) => User::isSameSeksi($item->nama, $log->user_seksi));
                if ($match) {
                    DB::table('activity_logs')->where('id', $log->id)->update(['seksi_id' => $match->id]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->dropIndex(['seksi_id', 'created_at']);
            $table->dropConstrainedForeignId('seksi_id');
        });
    }
};
