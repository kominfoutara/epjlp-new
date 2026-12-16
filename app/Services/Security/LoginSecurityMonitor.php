<?php

namespace App\Services\Security;

use App\Models\ActivityLog;
use App\Models\AppNotification;
use App\Models\User;
use App\Support\RealtimeBadgeCache;
use App\Support\UserAgentParser;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class LoginSecurityMonitor
{
    public const FAILED_SPAM_THRESHOLD = 3;
    public const FAILED_WINDOW_SECONDS = 180;
    public const RAPID_LOGIN_THRESHOLD = 4;
    public const RAPID_LOGIN_WINDOW_SECONDS = 120;
    public const ALERT_COOLDOWN_SECONDS = 60;

    /**
     * Catat percobaan login gagal dan naikkan peringatan spam jika melewati ambang.
     */
    public function recordFailedAttempt(
        ?Request $request,
        string $loginInput,
        string $reason = 'Kredensial tidak sesuai',
        bool $isLockout = false
    ): ActivityLog {
        $req = $request ?: request();
        $tz = ActivityLog::appTimezone();
        $now = Carbon::now($tz);
        $ip = (string) ($req?->ip() ?? '127.0.0.1');
        $cleanInput = trim($loginInput);

        $targetUser = $this->resolveTargetUser($cleanInput);
        $targetKey = $this->buildTargetKey($targetUser, $cleanInput, $ip);
        if ($targetUser) {
            $this->rememberFailedContextForUser($targetUser, $ip, $cleanInput);
        }
        $attemptCount = $this->incrementWindowCounter("login_failed_window:{$targetKey}", self::FAILED_WINDOW_SECONDS);

        $isSpam = $isLockout || $attemptCount >= self::FAILED_SPAM_THRESHOLD;
        $action = $isSpam ? 'SPAM_LOGIN' : 'LOGIN_GAGAL';
        $actorName = $targetUser
            ? ($targetUser->nama_lengkap ?: $targetUser->name)
            : ($cleanInput !== '' ? $cleanInput : 'Pengguna Tidak Dikenal');
        $actorRole = $targetUser?->role ?? 'Guest';

        $accountLabel = $targetUser
            ? "{$actorName} ({$targetUser->username} • {$actorRole})"
            : ($cleanInput !== '' ? "pengenal \"{$cleanInput}\" (tidak terdaftar)" : 'akun tidak dikenal');

        $description = $isSpam
            ? "Peringatan spam login: {$attemptCount}x percobaan gagal tanpa henti ke akun {$accountLabel} dari IP {$ip} pukul {$now->format('H:i:s')} WIB ({$reason})."
            : "Percobaan masuk gagal ke akun {$accountLabel} dari IP {$ip} pukul {$now->format('H:i:s')} WIB ({$reason}).";

        $context = UserAgentParser::extractRequestContext($req);

        $log = ActivityLog::record([
            'user' => $targetUser,
            'user_id' => $targetUser?->id,
            'user_name' => $actorName,
            'user_role' => $actorRole,
            'user_seksi' => $targetUser?->seksi,
            'action' => $action,
            'module' => 'Autentikasi',
            'description' => $description,
            'properties' => array_filter([
                'is_suspicious' => $isSpam,
                'attempt_count' => $attemptCount,
                'trigger' => $isLockout ? 'Lockout Rate Limit' : $reason,
                'target_identifier' => $cleanInput !== '' ? $cleanInput : null,
                'waktu_kejadian' => $now->format('d M Y, H:i:s') . ' WIB',
                'timezone' => $tz,
                'network' => $context['network'] ?: null,
                'client' => $context['client'] ?: null,
            ], static fn ($value) => $value !== null),
            'ip_address' => $ip,
            'user_agent' => $req?->userAgent(),
            'created_at' => $now,
        ]);

        if ($isSpam) {
            $this->notifySuperadminSpam($targetUser, $accountLabel, $attemptCount, $ip, $now, $reason, $targetKey);
        }

        return $log;
    }

    /**
     * Pantau apakah akun melakukan login berhasil berulang cepat (spam login masuk).
     */
    public function detectRapidSuccessfulLogin(User $user, ?Request $request = null): ?ActivityLog
    {
        $req = $request ?: request();
        $tz = ActivityLog::appTimezone();
        $now = Carbon::now($tz);
        $ip = (string) ($req?->ip() ?? '127.0.0.1');

        $recentLoginCount = ActivityLog::where('user_id', $user->id)
            ->whereIn('action', ['LOGIN', 'SPAM_LOGIN'])
            ->where('created_at', '>=', $now->copy()->subSeconds(self::RAPID_LOGIN_WINDOW_SECONDS))
            ->count();

        if ($recentLoginCount < self::RAPID_LOGIN_THRESHOLD) {
            return null;
        }

        $actorName = $user->nama_lengkap ?: $user->name;
        $accountLabel = "{$actorName} ({$user->username} • {$user->role})";
        $targetKey = "rapid_u{$user->id}";
        $context = UserAgentParser::extractRequestContext($req);

        $log = ActivityLog::record([
            'user' => $user,
            'user_id' => $user->id,
            'user_name' => $actorName,
            'user_role' => $user->role,
            'user_seksi' => $user->seksi,
            'action' => 'SPAM_LOGIN',
            'module' => 'Autentikasi',
            'description' => "Peringatan spam login: akun {$accountLabel} masuk berulang {$recentLoginCount}x dalam 2 menit dari IP {$ip} pukul {$now->format('H:i:s')} WIB.",
            'properties' => array_filter([
                'is_suspicious' => true,
                'attempt_count' => $recentLoginCount,
                'trigger' => 'Login Berulang Cepat',
                'waktu_kejadian' => $now->format('d M Y, H:i:s') . ' WIB',
                'timezone' => $tz,
                'network' => $context['network'] ?: null,
                'client' => $context['client'] ?: null,
            ], static fn ($value) => $value !== null),
            'ip_address' => $ip,
            'user_agent' => $req?->userAgent(),
            'created_at' => $now,
        ]);

        $this->notifySuperadminSpam(
            $user,
            $accountLabel,
            $recentLoginCount,
            $ip,
            $now,
            'Login berulang cepat dalam 2 menit',
            $targetKey
        );

        return $log;
    }

    /**
     * Reset jendela percobaan gagal saat user akhirnya berhasil login normal.
     */
    public function clearFailedAttemptsForLogin(?Request $request, User $user): void
    {
        $ip = (string) ($request?->ip() ?? '127.0.0.1');
        Cache::forget('login_failed_window:' . $this->buildTargetKey($user, '', $ip));
    }

    /**
     * Kunci atau bekukan akun user yang bermasalah sekaligus hentikan seluruh sesi aktifnya.
     */
    public function lockUserAccount(User $targetUser, User $actor, string $source = 'Log Aktivitas Keamanan'): User
    {
        $updatedUser = DB::transaction(function () use ($targetUser) {
            $lockedUser = User::whereKey($targetUser->id)->lockForUpdate()->first() ?? $targetUser;
            $lockedUser->forceFill([
                'status_user' => 'Suspend',
                'remember_token' => null,
            ])->save();

            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $lockedUser->id)->delete();
            }

            return $lockedUser->fresh() ?? $lockedUser;
        });

        RealtimeBadgeCache::bump('activity_logs');
        RealtimeBadgeCache::bump('activities');

        $accountName = $updatedUser->nama_lengkap ?: ($updatedUser->name ?: $updatedUser->username);
        AppNotification::send([
            'role' => 'Superadmin',
            'title' => 'Akun Dikunci / Dibekukan',
            'message' => "Akun {$accountName} ({$updatedUser->username} • {$updatedUser->role}) dibekukan oleh {$actor->nama_lengkap} melalui {$source}.",
            'type' => 'warning',
            'url' => route('activity-logs.index', [], false),
        ]);

        return $updatedUser;
    }

    /**
     * Buka kembali akun user yang sempat dibekukan dan bersihkan cache pembatasan loginnya.
     */
    public function unlockUserAccount(User $targetUser, User $actor, string $source = 'Log Aktivitas Keamanan'): User
    {
        $updatedUser = DB::transaction(function () use ($targetUser) {
            $lockedUser = User::whereKey($targetUser->id)->lockForUpdate()->first() ?? $targetUser;
            $lockedUser->forceFill([
                'status_user' => 'Aktif',
            ])->save();

            return $lockedUser->fresh() ?? $lockedUser;
        });

        $this->clearSecurityLockCachesForUser($updatedUser);
        RealtimeBadgeCache::bump('activity_logs');
        RealtimeBadgeCache::bump('activities');

        $accountName = $updatedUser->nama_lengkap ?: ($updatedUser->name ?: $updatedUser->username);
        AppNotification::send([
            'role' => 'Superadmin',
            'title' => 'Akun Dibuka Kembali',
            'message' => "Akses akun {$accountName} ({$updatedUser->username} • {$updatedUser->role}) dibuka kembali (Aktif) oleh {$actor->nama_lengkap} melalui {$source}.",
            'type' => 'success',
            'url' => route('activity-logs.index', [], false),
        ]);

        return $updatedUser;
    }

    /**
     * Bersihkan seluruh counter percobaan gagal & rate limiter terkait akun ketika dibuka kembali.
     */
    public function clearSecurityLockCachesForUser(User $user): void
    {
        $cacheKey = "security:failed_context:{$user->id}";
        $contexts = Cache::get($cacheKey, []);
        $ips = is_array($contexts['ips'] ?? null) && $contexts['ips'] !== [] ? $contexts['ips'] : ['127.0.0.1'];
        $inputs = is_array($contexts['inputs'] ?? null) ? $contexts['inputs'] : [];

        $identifiers = array_values(array_unique(array_filter(array_merge(
            [$user->username, $user->email, $user->nik, $user->nrk],
            $inputs
        ))));

        foreach ($ips as $ip) {
            $targetKey = $this->buildTargetKey($user, '', (string) $ip);
            Cache::forget("login_failed_window:{$targetKey}");
            Cache::forget("security:spam_login_notified:{$targetKey}");

            foreach ($identifiers as $idStr) {
                $throttleKey = Str::transliterate(Str::lower(trim((string) $idStr)) . '|' . $ip);
                RateLimiter::clear($throttleKey);
            }
        }

        Cache::forget("security:spam_login_notified:rapid_u{$user->id}");
        Cache::forget($cacheKey);
    }

    protected function rememberFailedContextForUser(User $user, string $ip, string $loginInput): void
    {
        $cacheKey = "security:failed_context:{$user->id}";
        $existing = Cache::get($cacheKey, ['ips' => [], 'inputs' => []]);
        $ips = is_array($existing['ips'] ?? null) ? $existing['ips'] : [];
        $inputs = is_array($existing['inputs'] ?? null) ? $existing['inputs'] : [];

        if ($ip !== '' && !in_array($ip, $ips, true)) {
            $ips[] = $ip;
            $ips = array_slice($ips, -20);
        }

        if ($loginInput !== '' && !in_array($loginInput, $inputs, true)) {
            $inputs[] = $loginInput;
            $inputs = array_slice($inputs, -20);
        }

        Cache::put($cacheKey, ['ips' => $ips, 'inputs' => $inputs], 1800);
    }

    protected function resolveTargetUser(string $loginInput): ?User
    {
        if ($loginInput === '') {
            return null;
        }

        return User::where('username', $loginInput)
            ->orWhere('email', $loginInput)
            ->orWhere('nik', $loginInput)
            ->orWhere('nrk', $loginInput)
            ->first();
    }

    protected function buildTargetKey(?User $targetUser, string $loginInput, string $ip): string
    {
        if ($targetUser) {
            return "user_{$targetUser->id}_" . md5($ip);
        }

        $normalized = Str::lower(trim($loginInput));
        return 'anon_' . md5($normalized . '|' . $ip);
    }

    protected function incrementWindowCounter(string $cacheKey, int $windowSeconds): int
    {
        $nowTs = time();
        $timestamps = Cache::get($cacheKey, []);
        if (!is_array($timestamps)) {
            $timestamps = [];
        }

        $cutoff = $nowTs - $windowSeconds;
        $recent = array_values(array_filter($timestamps, static fn ($ts) => is_int($ts) && $ts >= $cutoff));
        $recent[] = $nowTs;

        Cache::put($cacheKey, $recent, $windowSeconds + 30);

        return count($recent);
    }

    protected function notifySuperadminSpam(
        ?User $targetUser,
        string $accountLabel,
        int $attemptCount,
        string $ip,
        Carbon $now,
        string $reason,
        string $targetKey
    ): void {
        $cooldownKey = "security:spam_login_notified:{$targetKey}";
        // Kirim notifikasi langsung saat ambang pertama/lockout, lalu batasi spam notif kembar selama cooldown kecuali kelipatan kritis
        $shouldNotify = Cache::add($cooldownKey, true, self::ALERT_COOLDOWN_SECONDS)
            || ($attemptCount > self::FAILED_SPAM_THRESHOLD && $attemptCount % 5 === 0);

        if (!$shouldNotify) {
            return;
        }

        $title = 'Peringatan Keamanan: Spam Login';
        $message = "Akun {$accountLabel} terdeteksi melakukan percobaan login mencurigakan ({$attemptCount}x) dari IP {$ip} pukul {$now->format('H:i:s')} WIB ({$reason}).";

        AppNotification::send([
            'role' => 'Superadmin',
            'title' => $title,
            'message' => $message,
            'type' => 'danger',
            'url' => route('activity-logs.index', [], false),
        ]);
    }
}
