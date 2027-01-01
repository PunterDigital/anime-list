<?php

namespace App\Http\Controllers;

use App\Http\Resources\AnimeCardResource;
use App\Models\Anime;
use App\Services\FeatureFlagService;
use App\Support\ShareTags;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class WelcomeController extends Controller
{
    public function __construct(
        private readonly FeatureFlagService $featureFlags,
    ) {}

    public function __invoke(ShareTags $share): Response|RedirectResponse
    {
        // Card 8607: its text is on the front page. Someone who has the switch on for
        // themselves sees that page here, since signed-in people keep their own front page.
        if ($this->featureFlags->active('one-front-page', null)) {
            return redirect()->route('home', status: 301);
        }
        if (Auth::user() && $this->featureFlags->active('one-front-page', Auth::user())) {
            return app(DiscoverController::class)->forVisitors($share);
        }

        if (! $this->featureFlags->active('landing-page', Auth::user())) {
            abort(404);
        }

        $featuredAnime = Cache::remember('welcome:featured_anime', 21600, function () {
            return AnimeCardResource::collection(
                Anime::query()
                    ->safeForWork()->visible()
                    ->whereNotNull('cover_image_medium')
                    ->orderByDesc('popularity')
                    ->with('genres')
                    ->limit(12)
                    ->get()
            )->resolve();
        });

        $totalAnime = Cache::remember(
            'welcome:total_anime',
            86400,
            fn () => Anime::query()->safeForWork()->visible()->count(),
        );

        $share->set('AniTrack: track every anime you watch');

        return Inertia::render('WelcomePage', [
            'featuredAnime' => $featuredAnime,
            'totalAnime' => $totalAnime,
        ]);
    }
}
