<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Seksi extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'seksi';

    protected $fillable = [
        'nama',
        'kode',
        'deskripsi',
        'is_active',
    ];

    public static function idForName(?string $name): ?int
    {
        if (!$name) {
            return null;
        }

        return static::withTrashed()->get(['id', 'nama'])
            ->first(fn (self $seksi) => User::isSameSeksi($seksi->nama, $name))?->id;
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'seksi_id');
    }

    public function categories(): HasMany
    {
        return $this->hasMany(ActivityCategory::class, 'seksi_id');
    }
}
