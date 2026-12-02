<?php

namespace App\Http\Middleware;

use App\Models\HotelSetting;
use App\Support\LocalUrl;
use App\Support\NavBadges;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'hotel' => fn () => [
                'name' => HotelSetting::displayName(),
                'timezone' => config('app.timezone'),
            ],
            'auth' => [
                'user' => $request->user(),
            ],
            'notifications' => fn () => [
                'unread' => $request->user()?->unreadNotifications()->count() ?? 0,
                'latest' => Inertia::optional(fn () => $request->user()
                    ?->notifications()
                    ->latest()
                    ->limit(20)
                    ->get(['id', 'data', 'read_at', 'created_at'])
                    ->each(fn (DatabaseNotification $notification) => $notification->data = [
                        ...$notification->data,
                        'url' => LocalUrl::from($notification->data['url'] ?? ''),
                    ])
                    ->values() ?? []),
            ],
            'duty' => function () use ($request) {
                $user = $request->user();
                $shift = $user === null || $user->isFrontOffice() ? null : $user->latestShift()->first();

                return [
                    'onShift' => $shift !== null && $shift->timed_out_at === null,
                    'timedInAt' => $shift?->timed_in_at->toIso8601String(),
                    'timedOutAt' => $shift?->timed_out_at?->toIso8601String(),
                ];
            },
            // Always sent, even on a page's partial refresh, so the red counts stay current.
            'badges' => Inertia::always(fn () => NavBadges::for($request->user())),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
