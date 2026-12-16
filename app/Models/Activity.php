<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Activity extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'aktivitas';

    protected $fillable = [
        'user_id',
        'no',
        'tanggal',
        'jam_mulai',
        'jam_selesai',
        'kategori',
        'kategori_aktivitas_id',
        'lokasi',
        'nama_unit',
        'uraian',
        'lampiran',
        'status_validasi',
        'catatan',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $activity) {
            $user = $activity->user_id ? User::find($activity->user_id) : null;
            $activity->kategori_aktivitas_id = $user?->seksi_id
                ? ActivityCategory::where('seksi_id', $user->seksi_id)->where('nama', $activity->kategori)->value('id')
                : null;
        });
    }

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function scopeMenunggu($query)
    {
        return $query->where('status_validasi', 'Menunggu');
    }

    public function scopeDisetujui($query)
    {
        return $query->whereIn('status_validasi', ['Disetujui', 'Diterima']);
    }
}
