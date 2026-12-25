<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\PagesResults;
use App\Http\Controllers\Controller;
use App\Http\Resources\AnimeCardResource;
use App\Http\Resources\ScheduleDayResource;
use App\Models\Anime;
use App\Services\AnimeQueryService;
use App\Services\ScheduleService;
use App\Services\SeasonService;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

/**
 * The lists of titles the site has as pages (card 7045), with the same queries.
 */
class CatalogueController extends Controller
{
    use PagesResults;

    /** The top lists stop here, as on the site. */
    private const TOP = 100;

    /** Browse, with the filters and sorts of /anime. */
    public function index(Request $request, AnimeQueryService $anime): JsonResponse
    {
        $request->validate($this->pageRules() + [
            'filter' => ['nullable', 'array'],
            'sort' => ['nullable', 'string'],
        ]);

        // By id last, so that titles that are equal don't show up on two pages.
        $page = $anime->query()->orderByDesc('id')->paginate($this->perPage($request));

        return response()->json($this->pageOf($page, $this->cards($page->items(), $request)));
    }

    /** One season: the current one unless `year` and `season` say otherwise. */
    public function season(Request $request, SeasonService $seasons): JsonResponse
    {
        if (is_string($request->input('season'))) {
            $request->merge(['season' => strtoupper($request->input('season'))]);
        }

        $validated = $request->validate($this->pageRules() + [
            'year' => ['nullable', 'integer', 'min:1940', 'max:'.(now()->year + 2)],
            'season' => ['nullable', 'string', Rule::in(['WINTER', 'SPRING', 'SUMMER', 'FALL'])],
        ]);

        $current = $seasons->currentSeason();
        $year = (int) ($validated['year'] ?? $current['year']);
        $season = $validated['season'] ?? $current['season'];

        $page = Anime::query()
            ->forSeason($year, $season)
            ->safeForWork()->visible()
            ->with(['genres', 'nextAiringEpisode'])
            ->orderByDesc('popularity')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return response()->json([
            'year' => $year,
            'season' => $season,
            ...$seasons->adjacentSeasons($year, $season),
            ...$this->pageOf($page, $this->cards($page->items(), $request)),
        ]);
    }

    /** What airs this week or next week, in the account's time zone. */
    public function schedule(Request $request, ScheduleService $schedule): JsonResponse
    {
        $request->validate($this->pageRules(200) + [
            'week' => ['nullable', 'integer', 'in:0,1'],
            'my_list' => ['nullable', 'in:0,1,true,false'],
        ]);

        $user = $request->user();
        $week = $schedule->week($user->timezone, $request->integer('week'));

        $page = $schedule
            ->between($week['from'], $week['until'], $request->boolean('my_list') ? $user : null)
            ->paginate($this->perPage($request, 100));

        return response()->json([
            'timezone' => $user->timezone,
            'from' => $week['from']->toIso8601String(),
            'until' => $week['until']->toIso8601String(),
            ...$this->pageOf($page, ScheduleDayResource::collection($page->items())->resolve($request)),
        ]);
    }

    public function topRated(Request $request): JsonResponse
    {
        return $this->top($request, Anime::query()->topRated());
    }

    public function topPopular(Request $request): JsonResponse
    {
        return $this->top($request, Anime::query()->mostPopular());
    }

    /** @param  Builder<Anime>  $query */
    private function top(Request $request, Builder $query): JsonResponse
    {
        $request->validate($this->pageRules());

        $perPage = $this->perPage($request);
        $number = max(1, $request->integer('page', 1));
        $offset = ($number - 1) * $perPage;
        $total = min(self::TOP, $query->count());

        $items = $offset >= $total
            ? []
            : $query->with(['genres', 'nextAiringEpisode'])
                ->offset($offset)
                ->limit(min($perPage, $total - $offset))
                ->get()
                ->all();

        $page = new LengthAwarePaginator($items, $total, $perPage, $number);

        return response()->json($this->pageOf($page, $this->cards($items, $request)));
    }

    /**
     * @param  array<int, Anime>  $anime
     * @return array<int, mixed>
     */
    private function cards(array $anime, Request $request): array
    {
        return AnimeCardResource::collection($anime)->resolve($request);
    }
}
