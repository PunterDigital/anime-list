<?php

namespace App\Http\Controllers;

use App\Services\AnimeQueryService;
use Illuminate\Http\JsonResponse;

/**
 * The genre and studio lists for the filters on /anime (card 6406). They were 40% of that
 * page's HTML, so the page asks for them once its filters are on screen.
 */
class FilterOptionsController extends Controller
{
    public function __invoke(AnimeQueryService $queryService): JsonResponse
    {
        return response()->json([
            'genres' => $queryService->cachedGenres(),
            'studios' => $queryService->cachedStudios(),
        ])->header('Cache-Control', 'private, max-age=3600');
    }
}
