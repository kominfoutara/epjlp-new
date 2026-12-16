<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\AppNotification;
use App\Models\DinasLuar;
use App\Models\IssueReport;
use App\Models\RegistrationSubmission;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

class RealtimeBadgeCache
{
    private static ?string $logoDataUri = null;

    public static function logoBase64(): string
    {
        if (self::$logoDataUri !== null) {
            return self::$logoDataUri;
        }

        $value = Cache::remember('app_logo_base64', 86400, function () {
            $logoPath = public_path('images/logo-jakarta-utara.png');
            if (! file_exists($logoPath)) {
                return '';
            }

            $bytes = @file_get_contents($logoPath);

            return $bytes !== false ? 'data:image/png;base64,' . base64_encode($bytes) : '';
        });

        return self::$logoDataUri = is_string($value) ? $value : '';
    }

    public static function version(string $domain): int
    {
        return (int) Cache::get("badge_ver:{$domain}", 1);
    }

    public static function bump(string $domain): void
    {
        Cache::put("badge_ver:{$domain}", self::version($domain) + 1, 86400);
    }

    public static function pendingIssuesCount(User $user): int
    {
        $ver = self::version('issues');
        $scope = $user->isSuperadmin() ? 'superadmin' : "u{$user->id}";

        return (int) Cache::remember("badge:issues:v{$ver}:{$scope}", 300, function () use ($user) {
            return $user->isSuperadmin()
                ? IssueReport::where('status', 'Menunggu')->count()
                : IssueReport::where('user_id', $user->id)
                    ->whereIn('status', ['Menunggu', 'Diproses'])
                    ->count();
        });
    }

    public static function pendingSubmissionsCount(User $user): int
    {
        if (! $user->isSuperadmin()) {
            return 0;
        }

        $ver = self::version('submissions');

        return (int) Cache::remember("badge:submissions:v{$ver}:superadmin", 300, function () {
            return RegistrationSubmission::where('status', 'pending')->count();
        });
    }

    public static function pendingActivitiesCount(User $user): int
    {
        $ver = self::version('activities');

        if ($user->isKasi()) {
            $seksiKey = md5((string) $user->seksi);

            return (int) Cache::remember("badge:activities:v{$ver}:kasi:{$seksiKey}", 300, function () use ($user) {
                return Activity::query()
                    ->join('users', 'users.id', '=', 'aktivitas.user_id')
                    ->where('users.seksi_id', $user->seksi_id)
                    ->where('aktivitas.status_validasi', 'Menunggu')
                    ->count();
            });
        }

        if ($user->isSuperadmin() || $user->isKasudin()) {
            return (int) Cache::remember("badge:activities:v{$ver}:admin", 300, function () {
                return Activity::menunggu()->count();
            });
        }

        if ($user->isPjlp()) {
            return (int) Cache::remember("badge:activities:v{$ver}:u{$user->id}", 300, function () use ($user) {
                return Activity::where('user_id', $user->id)->menunggu()->count();
            });
        }

        return 0;
    }

    public static function pendingDinasLuarCount(User $user): int
    {
        if ($user->isKasi()) {
            return DinasLuar::query()
                ->join('users', 'users.id', '=', 'dinas_luar.user_id')
                ->where('users.seksi_id', $user->seksi_id)
                ->where('dinas_luar.status_verifikasi', 'Menunggu')
                ->count();
        }

        if ($user->isSuperadmin() || $user->isKasudin()) {
            return DinasLuar::menunggu()->count();
        }

        if ($user->isPjlp()) {
            return DinasLuar::where('user_id', $user->id)->menunggu()->count();
        }

        return 0;
    }

    /**
     * @return array{unread_count: int, latest: array<int, array<string, mixed>>}
     */
    public static function unreadNotificationsSummary(User $user): array
    {
        $ver = self::version('notifications');

        return Cache::remember("badge:notifications:v{$ver}:u{$user->id}", 120, function () use ($user) {
            return [
                'unread_count' => AppNotification::forUser($user)->unread()->count(),
                'latest' => AppNotification::forUser($user)
                    ->latest()
                    ->limit(10)
                    ->get()
                    ->map->toArray()
                    ->all(),
            ];
        });
    }
}
