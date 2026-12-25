<?php

namespace App\Services;

use App\Http\Resources\AnimeCardResource;
use App\Models\Anime;
use App\Models\Genre;
use App\Models\Studio;
use App\Support\CardFields;
use App\Support\LastPage;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;

class AnimeQueryService
{
    public function __construct(private readonly CloseTitleSearch $closeTitles) {}

    /**
     * The listable titles with the filters and sorts of the current request, for
     * /anime and the public API.
     *
     * @return QueryBuilder<Anime>
     */
    public function query(): QueryBuilder
    {
        // The first moment that hasn't come yet: aired_from is a day, without a time.
        $tomorrow = now()->addDay()->toDateString();

        return QueryBuilder::for(
            Anime::query()->safeForWork()->visible()
        )
            ->allowedFilters(
                AllowedFilter::exact('format'),
                AllowedFilter::exact('status'),
                AllowedFilter::exact('season'),
                AllowedFilter::exact('season_year'),
                // Card 6682: a title has to have every genre, but only one of the formats,
                // statuses or studios.
                AllowedFilter::callback('genre', function ($query, $value) {
                    foreach (self::values($value) as $genre) {
                        $query->whereHas('genres', fn ($q) => $q->where('name', $genre));
                    }
                }),
                AllowedFilter::callback('studio', function ($query, $value) {
                    $query->whereHas('studios', fn ($q) => $q->whereIn('studios.id', self::values($value)));
                }),
                AllowedFilter::callback('year_from', fn ($query, $value) => $query->where('season_year', '>=', (int) (self::values($value)[0] ?? 0))),
                AllowedFilter::callback('year_to', fn ($query, $value) => $query->where('season_year', '<=', (int) (self::values($value)[0] ?? 9999))),
                AllowedFilter::callback('search', function ($query, $value) {
                    // The query builder splits values at commas: "One, Piece" arrives as a list.
                    $term = trim(implode(' ', Arr::flatten(Arr::wrap($value))));
                    if ($term === '') {
                        return;
                    }
                    $query->searchTitle($term);
                }),
            )
            ->allowedSorts(
                AllowedSort::field('popularity'),
                AllowedSort::field('average_score'),
                AllowedSort::field('trending'),
                AllowedSort::field('favourites'),
                AllowedSort::field('title_romaji'),
                AllowedSort::field('season_year'),
                // Card 6681: Newest is about what can be watched. Someone who asked for titles
                // that aren't out yet still gets them.
                AllowedSort::callback('aired_from', function (Builder $query, bool $descending) use ($tomorrow) {
                    if ($descending && ! str_contains(implode(',', Arr::flatten(Arr::wrap(request()->input('filter.status')))), 'NOT_YET_RELEASED')) {
                        $query->where('aired_from', '<', $tomorrow);
                    }
                    $query->orderBy('aired_from', $descending ? 'desc' : 'asc')->orderByDesc('popularity');
                }),
                AllowedSort::callback('upcoming', fn (Builder $query) => $query
                    ->where('aired_from', '>=', $tomorrow)->orderBy('aired_from')->orderByDesc('popularity')),
            )
            ->defaultSort('-popularity')
            ->with(['genres', 'nextAiringEpisode']);
    }

    public function browse(int $perPage = 24): array
    {
        $paginator = $this->query()
            ->paginate(min(max($perPage, 1), 100))
            ->withQueryString();
        LastPage::orRedirect($paginator);

        $search = request()->input('filter.search');
        $studio = request()->input('filter.studio');

        return [
            // Card 6680: only when the search itself is why nothing was found.
            'suggestion' => is_string($search) && $paginator->isEmpty() && ! Anime::query()->safeForWork()->visible()->searchTitle($search)->exists()
                ? $this->closeTitles->find($search, 1)['query'] ?? null
                : null,
            // The name for the filter's chip (card 6681); the full list is a download of its own.
            'studio' => is_numeric($studio) ? Studio::query()->find((int) $studio, ['id', 'name']) : null,
            // The filter options come from FilterOptionsController (card 6406).
            'anime' => [
                'data' => CardFields::only(AnimeCardResource::collection($paginator->getCollection())->resolve(), CardFields::BROWSE),
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'total' => $paginator->total(),
                ],
            ],
        ];
    }

    /**
     * The values of a filter: one, or several with commas between them.
     *
     * @return list<string>
     */
    private static function values(mixed $value): array
    {
        return array_slice(array_values(array_unique(array_map(strval(...), Arr::flatten(Arr::wrap($value))))), 0, 10);
    }

    public function cachedGenres(): array
    {
        return Cache::remember('filter:genres', 86400, function () {
            return Genre::query()
                ->whereHas('anime')
                ->orderBy('name')
                ->get(['id', 'name'])
                ->toArray();
        });
    }

    public function cachedStudios(): array
    {
        return Cache::remember('filter:studios', 86400, function () {
            return Studio::query()
                ->where('is_animation_studio', true)
                ->whereHas('anime')
                ->orderBy('name')
                ->get(['id', 'name'])
                ->toArray();
        });
    }
}
