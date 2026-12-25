<?php

namespace App\Services;

use App\Http\Resources\AnimeCardResource;
use App\Models\Anime;
use App\Models\Genre;
use App\Models\Studio;
use App\Support\CardFields;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;

class AnimeQueryService
{
    public function browse(int $perPage = 24): array
    {
        $perPage = min(max($perPage, 1), 100);

        $paginator = QueryBuilder::for(
            Anime::query()->safeForWork()->visible()
        )
            ->allowedFilters(
                AllowedFilter::exact('format'),
                AllowedFilter::exact('status'),
                AllowedFilter::exact('season'),
                AllowedFilter::exact('season_year'),
                AllowedFilter::callback('genre', function ($query, $value) {
                    $query->whereHas('genres', function ($q) use ($value) {
                        $q->where('name', $value);
                    });
                }),
                AllowedFilter::callback('studio', function ($query, $value) {
                    $query->whereHas('studios', function ($q) use ($value) {
                        $q->where('studios.id', $value);
                    });
                }),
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
                AllowedSort::field('aired_from'),
            )
            ->defaultSort('-popularity')
            ->with(['genres', 'nextAiringEpisode'])
            ->paginate($perPage)
            ->withQueryString();

        return [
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
