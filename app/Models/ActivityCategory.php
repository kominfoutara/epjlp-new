<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class ActivityCategory extends Model
{
    use HasFactory;

    protected $table = 'kategori_aktivitas';

    protected $fillable = [
        'nama',
        'seksi',
        'seksi_id',
    ];

    protected $appends = ['seksi'];

    protected function casts(): array
    {
        return ['seksi_id' => 'integer'];
    }

    public function seksiData(): BelongsTo
    {
        return $this->belongsTo(Seksi::class, 'seksi_id')->withTrashed();
    }

    public function getSeksiAttribute(?string $storedName): ?string
    {
        return $this->seksi_id ? $this->seksiData?->nama : $storedName;
    }

    protected static function booted(): void
    {
        static::saving(function (self $category) {
            if (!$category->isDirty('seksi_id') && !$category->isDirty('seksi')) {
                return;
            }
            if ($category->isDirty('seksi')) {
                $name = $category->getAttributes()['seksi'] ?? null;
                $category->seksi_id = Seksi::idForName($name);
            }
            if (Schema::hasColumn('kategori_aktivitas', 'seksi')) {
                $category->setAttribute('seksi', Seksi::withTrashed()->find($category->seksi_id)?->nama);
            } else {
                unset($category->attributes['seksi']);
            }
            $category->unsetRelation('seksiData');
        });
    }

    public function scopeSeksi($query, string $seksi)
    {
        $seksiId = Seksi::withTrashed()->get(['id', 'nama'])
            ->first(fn (Seksi $item) => User::isSameSeksi($item->nama, $seksi))?->id;

        return $seksiId ? $query->where('seksi_id', $seksiId) : $query->whereRaw('1 = 0');
    }
}
