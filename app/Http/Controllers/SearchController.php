<?php

namespace App\Http\Controllers;

use App\Http\Resources\AnimeCardResource;
use App\Jobs\SearchAniListForQuery;
use App\Models\Anime;
use App\Models\Person;
use App\Models\Studio;
use App\Services\CloseTitleSearch;
use App\Services\FeatureFlagService;
use App\Support\ClientNetwork;
use App\Support\SearchCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

class SearchController extends Controller
{
    /** AniList lookups that searches may queue in a minute, out of the 85 calls everything shares (card 7137). */
    public const LOOKUPS_PER_IP = 10;

    public const LOOKUPS_PER_SITE = 20;

    public function __construct(
        private readonly CloseTitleSearch $closeTitles,
        private readonly FeatureFlagService $featureFlags,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $query = is_string($request->input('q')) ? trim($request->input('q')) : '';

        if (mb_strlen($query) < 2 || mb_strlen($query) > 200) {
            return response()->json(['data' => [], 'query' => $query, 'total' => 0]);
        }

        $cacheKey = SearchCache::resultKey($query);

        try {
            $result = Cache::get($cacheKey);

            if (! is_array($result)) {
                // Card 6680: "View all N" opens Browse, so N is what Browse finds. Counted in the
                // same pass: a second query would read every title again.
                $matches = Anime::query()
                    ->safeForWork()->visible()
                    ->searchTitle($query)
                    ->orderByDesc('popularity')
                    ->limit(20)
                    ->toBase()->selectRaw('id, COUNT(*) OVER () AS matches')->get();
                $items = Anime::query()->whereKey($matches->pluck('id'))
                    ->orderByDesc('popularity')
                    ->with('genres')
                    ->get();

                if ($items->isNotEmpty()) {
                    $result = [
                        'data' => AnimeCardResource::plain($items),
                        'total' => (int) $matches->first()->matches,
                        'source' => 'local',
                        ...$this->names($query),
                    ];
                    Cache::put($cacheKey, $result, SearchCache::HIT_TTL);
                } else {
                    // Card 5707: no AniList call inside the request. A queued
                    // job looks the text up and stores what it finds; the miss
                    // is cached so pauses in typing don't repeat the search.
                    $close = $this->closeTitles->find($query);
                    $result = [
                        'data' => [],
                        'total' => 0,
                        'source' => 'local',
                        'suggestion' => $close['query'] ?? null,
                        'close' => $close ? AnimeCardResource::plain($close['anime']) : [],
                        ...$this->names($query),
                    ];
                    // Over the limit there is no lookup, so this answer is kept only until there can be one.
                    $mayLookUp = $this->mayLookUp($request);
                    Cache::put($cacheKey, $result, $mayLookUp ? SearchCache::MISS_TTL : SearchCache::LIMITED_TTL);

                    if ($mayLookUp && SearchCache::startLookup($query)) {
                        foreach (array_keys($this->lookupLimits($request)) as $key) {
                            RateLimiter::hit($key, 60);
                        }
                        SearchAniListForQuery::dispatch($query)->onQueue('import');
                    }
                }
            }
        } catch (\Exception $e) {
            Log::error('Search failed', ['query' => $query, 'exception' => $e]);

            return response()->json([
                'data' => [],
                'query' => $query,
                'total' => 0,
                'error' => 'Search is temporarily unavailable.',
            ], 503);
        }

        // Card 4198: results are cached for 15 minutes, so drop titles an
        // admin hid or marked NSFW since then (one id lookup).
        $close = $result['close'] ?? [];
        $ids = array_column([...$result['data'], ...$close], 'id');
        if ($ids !== []) {
            $removed = Anime::query()->whereIn('id', $ids)
                ->where(fn ($q) => $q->where('is_adult', true)->orWhereNotNull('nsfw_at')->orWhereNotNull('hidden_at'))
                ->pluck('id')->all();
            if ($removed !== []) {
                $kept = fn (array $items) => array_values(array_filter($items, fn (array $item) => ! in_array($item['id'] ?? null, $removed, true)));
                $result['total'] -= count($result['data']) - count($kept($result['data']));
                $result['data'] = $kept($result['data']);
                $close = $kept($close);
            }
        }

        return response()->json([
            'data' => $result['data'],
            'query' => $query,
            'total' => $result['total'],
            'source' => $result['source'] ?? 'local',
            // While an AniList lookup for this text is queued, the browser
            // asks again shortly (useAnimeSearch).
            'pending' => $result['data'] === [] && SearchCache::lookupPending($query),
            'suggestion' => $close === [] ? null : $result['suggestion'],
            'close' => $close,
            'studios' => $this->pagesOn('studio-pages', $request) ? $result['studios'] ?? [] : [],
            'people' => $this->pagesOn('voice-actor-pages', $request) ? $result['people'] ?? [] : [],
        ]);
    }

    /**
     * Anyone can search, and every new text without a match asks AniList. Without a limit a script
     * could use up the calls that the sync jobs and imports need (card 7137).
     */
    private function mayLookUp(Request $request): bool
    {
        foreach ($this->lookupLimits($request) as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return false;
            }
        }

        return true;
    }

    /** @return array<string, int> */
    private function lookupLimits(Request $request): array
    {
        return [
            'search-lookup:ip:'.ClientNetwork::of($request->ip()) => self::LOOKUPS_PER_IP,
            'search-lookup:site' => self::LOOKUPS_PER_SITE,
        ];
    }

    private function pagesOn(string $flag, Request $request): bool
    {
        return $this->featureFlags->active($flag, $request->user());
    }

    /**
     * Studios and people with these words in their name (card 6680).
     *
     * @return array{studios: list<array{name: string, url: string}>, people: list<array{name: string, url: string}>}
     */
    private function names(string $query): array
    {
        // Names have no index for this either, but the tables are small and it's cached.
        $studios = Studio::query()->searchName($query)->whereNotNull('slug')
            ->whereHas('anime', fn ($q) => $q->safeForWork()->visible())
            ->orderByDesc('is_animation_studio')->orderByRaw('LENGTH(name)')->limit(2)->get();
        $people = Person::query()->searchName($query)->whereNotNull('slug')
            ->where('role_count', '>', 0)->orderByDesc('role_count')->limit(2)->get(['name_full', 'slug']);

        return [
            'studios' => $studios->map(fn (Studio $studio) => [
                'name' => $studio->name,
                'url' => route($studio->is_animation_studio ? 'studios.show' : 'producers.show', $studio, false),
            ])->all(),
            'people' => $people->map(fn (Person $person) => [
                'name' => $person->name_full,
                'url' => route('people.show', $person, false),
            ])->all(),
        ];
    }
}
