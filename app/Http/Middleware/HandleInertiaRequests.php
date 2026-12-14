<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user(),
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'pendingIssuesCount' => fn () => $request->user()
                ? ($request->user()->isSuperadmin()
                    ? \App\Models\IssueReport::where('status', 'Menunggu')->count()
                    : \App\Models\IssueReport::where('user_id', $request->user()->id)->whereIn('status', ['Menunggu', 'Diproses'])->count()
                ) : 0,
            'pendingSubmissionsCount' => fn () => $request->user() && $request->user()->isSuperadmin()
                ? \App\Models\RegistrationSubmission::where('status', 'pending')->count()
                : 0,
            'pendingActivitiesCount' => fn () => $request->user() ? (
                $request->user()->isKasi()
                    ? \App\Models\Activity::whereHas('user', fn($q) => $q->where('seksi', $request->user()->seksi))->menunggu()->count()
                    : ($request->user()->isSuperadmin() || $request->user()->isKasudin()
                        ? \App\Models\Activity::menunggu()->count()
                        : \App\Models\Activity::where('user_id', $request->user()->id)->menunggu()->count()
                    )
            ) : 0,
            'pendingDinasLuarCount' => fn () => $request->user() ? (
                $request->user()->isKasi()
                    ? \App\Models\DinasLuar::whereHas('user', fn($q) => $q->where('seksi', $request->user()->seksi))->menunggu()->count()
                    : ($request->user()->isSuperadmin() || $request->user()->isKasudin()
                        ? \App\Models\DinasLuar::menunggu()->count()
                        : \App\Models\DinasLuar::where('user_id', $request->user()->id)->menunggu()->count()
                    )
            ) : 0,
        ];
    }
}
