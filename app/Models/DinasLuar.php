<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DinasLuar extends Model
{
    use HasFactory;

    protected $table = 'dinas_luar';

    protected $fillable = [
        'user_id',
        'tipe',
        'keterangan',
        'status_verifikasi',
        'verified_by',
        'verified_at',
        'latitude',
        'longitude',
        'alamat',
        'foto',
        'berkas_pdf',
        'waktu',
        'tanggal_selesai',
    ];

    protected function casts(): array
    {
        return [
            'waktu' => 'datetime',
            'tanggal_selesai' => 'date',
            'verified_at' => 'datetime',
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function scopeMenunggu($query)
    {
        return $query->where('status_verifikasi', 'Menunggu');
    }

    public function scopeDisetujui($query)
    {
        return $query->where('status_verifikasi', 'Disetujui');
    }

    public function scopeCoversDate($query, string $date)
    {
        $start = \Carbon\Carbon::parse($date)->startOfDay();
        return $query->where('waktu', '<', $start->copy()->addDay())
            ->where(function ($query) use ($date) {
                $query->where(function ($singleDay) use ($date) {
                    $singleDay->whereNull('tanggal_selesai')->where('waktu', '>=', \Carbon\Carbon::parse($date)->startOfDay());
                })->orWhere('tanggal_selesai', '>=', $date);
            });
    }

    public function scopeOverlapsDates($query, string $start, string $end)
    {
        return $query->where('waktu', '<', \Carbon\Carbon::parse($end)->startOfDay()->addDay())
            ->where(function ($query) use ($start) {
                $query->where(function ($singleDay) use ($start) {
                    $singleDay->whereNull('tanggal_selesai')->where('waktu', '>=', \Carbon\Carbon::parse($start)->startOfDay());
                })->orWhere('tanggal_selesai', '>=', $start);
            });
    }

    public function getFotoUrlAttribute(): ?string
    {
        if (!$this->foto) {
            return null;
        }
        if (str_starts_with($this->foto, 'http://') || str_starts_with($this->foto, 'https://') || str_starts_with($this->foto, 'data:')) {
            return $this->foto;
        }
        $clean = ltrim(preg_replace('/^storage\//', '', $this->foto), '/');
        if (!str_starts_with($clean, 'dinas_luar/')) {
            $clean = 'dinas_luar/' . $clean;
        }
        return asset('storage/' . $clean);
    }

    public function getBerkasPdfUrlAttribute(): ?string
    {
        if (!$this->berkas_pdf) {
            return null;
        }
        if (str_starts_with($this->berkas_pdf, 'http://') || str_starts_with($this->berkas_pdf, 'https://')) {
            return $this->berkas_pdf;
        }
        $clean = ltrim(preg_replace('/^storage\//', '', $this->berkas_pdf), '/');
        if (!str_starts_with($clean, 'dinas_luar/')) {
            $clean = 'dinas_luar/' . $clean;
        }
        return asset('storage/' . $clean);
    }
}
