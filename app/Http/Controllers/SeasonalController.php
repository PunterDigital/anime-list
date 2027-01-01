<?php

namespace App\Http\Controllers;

use App\Http\Resources\AnimeCardResource;
use App\Models\Anime;
use App\Services\SeasonService;
use App\Support\CardFields;
use App\Support\QueryText;
use App\Support\ShioriPicture;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class SeasonalController extends Controller
{
    public function index(Request $request, SeasonService $seasonService): Response
    {
        $current = $seasonService->currentSeason();
        $year = (int) QueryText::from($request, 'year', (string) $current['year']);
        $year = max(1940, min((int) now()->format('Y') + 2, $year));
        $season = strtoupper(QueryText::from($request, 'season', $current['season']));

        if (! in_array($season, ['WINTER', 'SPRING', 'SUMMER', 'FALL'])) {
            $season = $current['season'];
        }

        $isCurrent = $seasonService->isCurrentSeason($year, $season);
        $ttl = $isCurrent ? 21600 : 86400; // 6h current, 24h past

        $groups = Cache::remember("anime:seasonal:v2:{$year}:{$season}", $ttl, function () use ($year, $season, $seasonService) {
            $anime = Anime::query()
                ->forSeason($year, $season)
                ->safeForWork()->visible()
                ->with(['genres', 'nextAiringEpisode'])
                ->orderByDesc('popularity')
                ->get();

            $grouped = [];
            foreach ($seasonService->formatOrder() as $format) {
                $items = $anime->where('format', $format)->values();
                if ($items->isNotEmpty()) {
                    $grouped[] = [
                        'format' => $format,
                        'anime' => AnimeCardResource::plain($items),
                    ];
                }
            }

            // Catch any formats not in the defined order
            $knownFormats = $seasonService->formatOrder();
            $other = $anime->whereNotIn('format', $knownFormats)->values();
            if ($other->isNotEmpty()) {
                $grouped[] = [
                    'format' => 'OTHER',
                    'anime' => AnimeCardResource::plain($other),
                ];
            }

            return $grouped;
        });

        return Inertia::render('SeasonalPage', [
            'groups' => array_map(
                fn (array $group) => ['format' => $group['format'], 'anime' => CardFields::only($group['anime'], CardFields::GRID)],
                $groups,
            ),
            'shiori' => ShioriPicture::forSeason($season),
            'year' => $year,
            'season' => $season,
            'adjacentSeasons' => $seasonService->adjacentSeasons($year, $season),
        ]);
    }
}
