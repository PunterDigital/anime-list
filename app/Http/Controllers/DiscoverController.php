<?php

namespace App\Http\Controllers;

use App\Services\DiscoverService;
use App\Services\FeatureFlagService;
use App\Services\UserListService;
use App\Support\CardFields;
use App\Support\QueryText;
use App\Support\ShareTags;
use App\Support\ShioriPicture;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class DiscoverController extends Controller
{
    public function __construct(
        private readonly DiscoverService $service,
        private readonly FeatureFlagService $featureFlags,
    ) {}

    public function index(UserListService $lists, ShareTags $share): Response
    {
        $user = Auth::user();

        if ($user === null && $this->featureFlags->active('one-front-page', null)) {
            return $this->forVisitors($share);
        }

        $moreLikeIt = $user ? $this->service->moreLikeIt($user) : null;
        $picked = $user && $this->featureFlags->active('picked-for-you', $user)
            ? $this->service->pickedForYou($user)
            : null;

        $props = [
            ...$this->forEveryone(),
            'moreLikeIt' => $moreLikeIt ? [
                'anchor' => CardFields::card($moreLikeIt['anchor'], CardFields::ROW),
                'similar' => CardFields::only($moreLikeIt['similar'], CardFields::GRID),
            ] : null,
            'pickedForYou' => $picked ? [
                'items' => CardFields::only($picked['items'], CardFields::GRID),
                // Without a score of their own these are only popular titles (card 6679).
                'tuned' => $user->animeList()->where('score', '>', 0)->exists(),
            ] + $picked : null,
        ];

        // Left out, not null, for everyone else: guests get no extra bytes (card 6679).
        if ($user && $this->featureFlags->active('continue-watching', $user) && ($watching = $lists->continueWatching($user))) {
            $props['continueWatching'] = $watching;
        }

        $share->set('AniTrack: discover, track and manage your anime');

        return Inertia::render('DiscoverPage', $props);
    }

    /**
     * The front page for visitors (card 8607): anime first, then the text that was on /welcome.
     */
    public function forVisitors(ShareTags $share): Response
    {
        $share->set('AniTrack: find anime and track what you watch');

        return Inertia::render('DiscoverPage', [
            ...$this->forEveryone(),
            'moreLikeIt' => null,
            'pickedForYou' => null,
            'forVisitors' => true,
        ]);
    }

    /** @return array<string, mixed> */
    private function forEveryone(): array
    {
        return [
            'shiori' => ShioriPicture::forDate(now()),
            'moods' => $this->service->moods(),
            'trending' => CardFields::only($this->service->trendingTop10(), CardFields::ROW),
            'recentlyUpdated' => array_map(
                fn (array $item) => ['anime' => CardFields::card($item['anime'], CardFields::ROW)] + $item,
                $this->service->recentlyUpdated(),
            ),
            'hiddenGems' => CardFields::only($this->service->hiddenGems(), CardFields::GRID),
            'lengths' => [
                ['value' => DiscoverService::LENGTH_SHORT, 'label' => 'Short (1–12 eps)'],
                ['value' => DiscoverService::LENGTH_STANDARD, 'label' => 'Standard (13–26 eps)'],
                ['value' => DiscoverService::LENGTH_LONG, 'label' => 'Long (27+ eps)'],
                ['value' => DiscoverService::LENGTH_MOVIE, 'label' => 'Movies'],
            ],
        ];
    }

    public function mood(Request $request, string $slug): JsonResponse
    {
        $length = QueryText::from($request, 'length') ?: null;
        if ($length && ! in_array($length, DiscoverService::LENGTHS, true)) {
            $length = null;
        }

        $results = $this->service->byMood($slug, $length);

        return response()->json([
            'slug' => $slug,
            'length' => $length,
            'data' => $results,
        ]);
    }
}
