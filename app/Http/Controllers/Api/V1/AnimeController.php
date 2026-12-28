<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AnimeResource;
use App\Models\Anime;
use App\Services\AnimeRatingService;
use App\Services\FeatureFlagService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AnimeController extends Controller
{
    public function __construct(
        private readonly AnimeRatingService $ratings,
        private readonly FeatureFlagService $flags,
    ) {}

    /**
     * Show an anime by its slug, with its related collections loaded.
     */
    public function show(Request $request, Anime $anime): JsonResponse
    {
        if ($anime->is_adult) {
            return $this->notFound();
        }

        if ($anime->isHidden()) {
            return $this->unavailable();
        }

        $anime->load(['genres', 'studios', 'externalIds', 'nextAiringEpisode']);

        return $this->detail($request, $anime);
    }

    /**
     * Show an anime by its AniList ID — the primary lookup path used by the
     * Chrome extension when the user is viewing an AniList page.
     */
    public function showByAnilistId(Request $request, int $anilistId): JsonResponse
    {
        $anime = Anime::where('anilist_id', $anilistId)
            ->with(['genres', 'studios', 'externalIds', 'nextAiringEpisode'])
            ->first();

        if (! $anime || $anime->is_adult) {
            return $this->notFound();
        }

        if ($anime->isHidden()) {
            return $this->unavailable();
        }

        return $this->detail($request, $anime);
    }

    /** The AniTrack rating is null until enough people have scored the title, as on its page. */
    private function detail(Request $request, Anime $anime): JsonResponse
    {
        return response()->json([
            ...(new AnimeResource($anime))->resolve($request),
            'anitrack_rating' => $this->flags->active('anitrack-rating', $request->user())
                ? $this->ratings->forAnime($anime->id)
                : null,
        ]);
    }

    /** Also for AniList's adult titles, as on the site. */
    private function notFound(): JsonResponse
    {
        return response()->json(['message' => 'Anime not found.'], 404);
    }

    /**
     * Response for a title page an admin has hidden (for example after a
     * copyright takedown request).
     */
    private function unavailable(): JsonResponse
    {
        return response()->json(['message' => 'This anime is not available.'], 451);
    }
}
