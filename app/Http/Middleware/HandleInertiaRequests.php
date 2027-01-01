<?php

namespace App\Http\Middleware;

use App\Services\FeatureFlagService;
use App\Support\ZiggyGroup;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;
use Tighten\Ziggy\Ziggy;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function title(string $title): string
    {
        return $title ? "{$title} — AniTrack" : 'AniTrack';
    }

    public function share(Request $request): array
    {
        // The browser keeps the pages of someone signed in encrypted in its history (card 7140).
        // Signing out throws the key away (Inertia::clearHistory()), so Back can't show them to the next person.
        Inertia::encryptHistory($request->user() !== null || config('inertia.history.encrypt', false));

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user() ? [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'username' => $request->user()->username,
                    'email' => $request->user()->email,
                    'avatar_url' => $request->user()->avatar_url,
                    'bio' => $request->user()->bio,
                    'timezone' => $request->user()->timezone,
                    // Card 6664: UTC because nobody asked, not because they picked it.
                    'timezone_is_default' => $request->user()->timezone === 'UTC' && $request->user()->timezone_chosen_at === null,
                    'is_admin' => (bool) $request->user()->is_admin,
                    'list_is_public' => (bool) $request->user()->list_is_public,
                    'roles' => $request->user()->roles->pluck('slug')->all(),
                ] : null,
            ],
            // No session when an error page renders before StartSession ran.
            // Always sent: a partial reload would otherwise keep the last visit's message in the
            // page, and the toast would show again (card 6715).
            'flash' => Inertia::always([
                'message' => $request->hasSession() ? $request->session()->get('message') : null,
                'status' => $request->hasSession() ? $request->session()->get('status') : null,
            ]),
            // Only the ones that are on: useFeature() reads a missing one as off.
            'features' => fn () => array_filter(app(FeatureFlagService::class)->allForUser($request->user())),
            // Card 6406: "3h ago" and "airs in 2d" are worked out from this in the server HTML and
            // in the browser's first render, so both say the same (useCountdown.ts).
            'server_now' => fn () => (int) now()->getTimestampMs(),
            'business' => config('business'),
            'adsense' => [
                'client' => config('adsense.client'),
                'slot' => config('adsense.slot'),
            ],
            // Card 5710: only the SSR server reads this (the browser uses the
            // list @routes printed in the first HTML), and SSR only renders
            // first loads, so Inertia visits leave it out (13 KB each).
            ...($request->header('X-Inertia') ? [] : [
                'ziggy' => fn () => [
                    ...(new Ziggy(ZiggyGroup::for($request)))->toArray(),
                    'location' => $request->url(),
                ],
            ]),
        ];
    }
}
