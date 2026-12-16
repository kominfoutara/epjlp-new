<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Schema;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $table = 'users';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'nama_lengkap',
        'username',
        'nik',
        'no_wa',
        'email',
        'password',
        'jenis_kelamin',
        'tanggal_lahir',
        'tempat_lahir',
        'mulai_bekerja',
        'pendidikan_terakhir',
        'nama_instansi',
        'status_pernikahan',
        'seksi',
        'seksi_id',
        'posisi_pekerjaan',
        'jam_masuk',
        'jam_pulang',
        'foto',
        'role',
        'status_user',
        'no_registrasi',
        'pin',
        'jabatan',
        'nrk',
        'is_temporary',
        'temporary_expires_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var list<string>
     */
    protected $appends = [
        'foto_url',
        'seksi',
    ];

    public function getSeksiAttribute(?string $storedName): ?string
    {
        return $this->seksi_id ? $this->seksiData?->nama : $storedName;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'seksi_id' => 'integer',
            'password' => 'hashed',
            'tanggal_lahir' => 'date',
            'mulai_bekerja' => 'date',
            'is_temporary' => 'boolean',
            'temporary_expires_at' => 'datetime',
        ];
    }

    // Role Checks
    public function isSuperadmin(): bool
    {
        return $this->role === 'Superadmin';
    }

    public function isKasudin(): bool
    {
        return $this->role === 'Kasudin';
    }

    public function isKasi(): bool
    {
        return $this->role === 'Kasi';
    }

    public function isPjlp(): bool
    {
        return $this->role === 'PJLP';
    }

    public function isTemporary(): bool
    {
        return (bool) ($this->is_temporary || $this->role === 'Temporary');
    }

    public function isTemporaryExpired(): bool
    {
        if (! $this->isTemporary()) {
            return false;
        }

        return $this->temporary_expires_at && now()->greaterThanOrEqualTo($this->temporary_expires_at);
    }

    /**
     * Get the photo URL with fallback for default avatar.
     */
    public function getFotoUrlAttribute(): string
    {
        if ($this->foto && file_exists(public_path('upload/foto/' . $this->foto))) {
            return asset('upload/foto/' . $this->foto);
        }

        if ($this->isSuperadmin()) {
            return asset('upload/foto/default_superadmin.jpg');
        }
        if ($this->isKasudin()) {
            return asset('upload/foto/default_kasudin.jpg');
        }
        if ($this->isKasi()) {
            return asset('upload/foto/default_admin.jpg');
        }

        return asset('upload/foto/default.png');
    }

    // Scopes
    public function scopePjlp($query)
    {
        return $query->where('role', 'PJLP');
    }

    protected static function booted(): void
    {
        static::saving(function (self $user) {
            if (!$user->isDirty('seksi_id') && !$user->isDirty('seksi')) {
                return;
            }
            if ($user->isDirty('seksi')) {
                $name = $user->getAttributes()['seksi'] ?? null;
                $user->seksi_id = Seksi::idForName($name);
            }
            if (Schema::hasColumn('users', 'seksi')) {
                $user->setAttribute('seksi', Seksi::withTrashed()->find($user->seksi_id)?->nama);
            } else {
                unset($user->attributes['seksi']);
            }
            $user->unsetRelation('seksiData');
        });
    }

    public function seksiData(): BelongsTo
    {
        return $this->belongsTo(Seksi::class, 'seksi_id')->withTrashed();
    }

    public function scopeActive($query)
    {
        return $query->where('status_user', 'Aktif');
    }

    /** Pencocokan seksi memakai nilai kanonis yang tersimpan di database. */
    public function scopeSeksi($query, ?string $seksi)
    {
        if (!$seksi) {
            return $query;
        }

        $seksiId = Seksi::withTrashed()->get(['id', 'nama'])
            ->first(fn (Seksi $item) => self::isSameSeksi($item->nama, $seksi))?->id;

        return $seksiId ? $query->where('seksi_id', $seksiId) : $query->whereRaw('1 = 0');
    }

    /**
     * Normalisasi nama seksi menjadi format standar ringkas.
     */
    public static function normalizeSeksi(?string $seksi): ?string
    {
        if (!$seksi) {
            return null;
        }

        $clean = trim(preg_replace('/^(seksi|subbagian)\s+/i', '', $seksi));

        return match (strtoupper($clean)) {
            'ASTIK' => 'Astik',
            'KIP' => 'KIP',
            'ID' => 'ID',
            'TU', 'TATA USAHA', 'SUBBAGIAN TATA USAHA' => 'Tata Usaha',
            'PIMPINAN' => 'Pimpinan',
            default => $clean,
        };
    }

    /**
     * Periksa apakah dua nama seksi merujuk ke seksi yang sama.
     */
    public static function isSameSeksi(?string $seksi1, ?string $seksi2): bool
    {
        if (!$seksi1 || !$seksi2) {
            return false;
        }

        return self::normalizeSeksi($seksi1) === self::normalizeSeksi($seksi2);
    }

    /**
     * Periksa apakah pengguna saat ini berada dalam seksi yang sama dengan seksi target.
     */
    public function isInSeksi(?string $targetSeksi): bool
    {
        return self::isSameSeksi($this->seksi, $targetSeksi);
    }

    // Relasi
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class, 'pin', 'pin');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class, 'user_id');
    }

    public function dinasLuar(): HasMany
    {
        return $this->hasMany(DinasLuar::class, 'user_id');
    }

    public function monthlyReports(): HasMany
    {
        return $this->hasMany(MonthlyActivityReport::class, 'user_id');
    }

    public function appNotifications(): HasMany
    {
        return $this->hasMany(AppNotification::class, 'user_id');
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class, 'user_id');
    }

    public function issueReports(): HasMany
    {
        return $this->hasMany(IssueReport::class, 'user_id');
    }
}
