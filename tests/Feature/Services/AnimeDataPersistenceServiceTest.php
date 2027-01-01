<?php

namespace Tests\Feature\Services;

use App\Models\Anime;
use App\Models\Genre;
use App\Services\AnimeDataPersistenceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Tests\TestCase;

class AnimeDataPersistenceServiceTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function test_persist_batch_pushes_recommendations_to_redis(): void
    {
        Redis::shouldReceive('rpush')
            ->withArgs(function (string $key, ...$items) {
                if ($key !== 'sync:pending_recommendations') {
                    return false;
                }
                $decoded = array_map(fn ($s) => json_decode($s, true), $items);
                $pairs = collect($decoded)->map(fn ($d) => [$d['from_anilist_id'], $d['to_anilist_id']])->all();

                return in_array([1, 2], $pairs) && in_array([1, 3], $pairs);
            })
            ->once();

        // Relations are empty in our fixture, so this should not be invoked —
        // but allow it for safety in case other edges are introduced later.
        Redis::shouldReceive('rpush')
            ->with('sync:pending_relations', Mockery::any())
            ->zeroOrMoreTimes();

        $media = [
            $this->minimalMedia(1, recommendations: [
                ['nodeId' => 100, 'recId' => 2, 'rating' => 90],
                ['nodeId' => 101, 'recId' => 3, 'rating' => 50],
            ]),
        ];

        app(AnimeDataPersistenceService::class)->persistBatch($media);
    }

    public function test_persist_batch_skips_non_anime_recommendations(): void
    {
        // A MANGA recommendation must not reach Redis at all. Because no anime
        // recommendations are produced, rpush should never be called.
        Redis::shouldReceive('rpush')
            ->with('sync:pending_recommendations', Mockery::any())
            ->never();
        Redis::shouldReceive('rpush')
            ->with('sync:pending_relations', Mockery::any())
            ->zeroOrMoreTimes();

        $media = [
            $this->minimalMedia(1, recommendationsRaw: [
                [
                    'node' => [
                        'id' => 999,
                        'rating' => 50,
                        'mediaRecommendation' => ['id' => 5, 'type' => 'MANGA'],
                    ],
                ],
            ]),
        ];

        app(AnimeDataPersistenceService::class)->persistBatch($media);
    }

    public function test_persist_batch_stores_the_synopsis_word_count(): void
    {
        Redis::shouldReceive('rpush')->zeroOrMoreTimes();

        $media = $this->minimalMedia(1);
        $media['description'] = "<i>One</i> two<br>three\nfour   five";

        app(AnimeDataPersistenceService::class)->persistBatch([$media, $this->minimalMedia(2)]);

        $this->assertSame(5, Anime::where('anilist_id', 1)->value('synopsis_word_count'));
        $this->assertSame(0, Anime::where('anilist_id', 2)->value('synopsis_word_count'));
    }

    public function test_persist_batch_keeps_the_word_count_of_a_rewritten_synopsis(): void
    {
        Redis::shouldReceive('rpush')->zeroOrMoreTimes();

        $rewritten = trim(str_repeat('word ', 160));
        Anime::factory()->create([
            'anilist_id' => 1,
            'synopsis' => $rewritten,
            'synopsis_rewritten_at' => now(),
        ]);

        $media = $this->minimalMedia(1);
        $media['description'] = 'short synced text';

        app(AnimeDataPersistenceService::class)->persistBatch([$media]);

        $anime = Anime::where('anilist_id', 1)->first();
        $this->assertSame($rewritten, $anime->synopsis);
        $this->assertSame(160, $anime->synopsis_word_count);
    }

    public function test_persist_single_stores_the_synopsis_word_count(): void
    {
        Redis::shouldReceive('rpush')->zeroOrMoreTimes();

        $media = $this->minimalMedia(7);
        $media['description'] = 'alpha beta gamma';

        $anime = app(AnimeDataPersistenceService::class)->persistSingle($media);

        $this->assertSame(3, $anime->fresh()->synopsis_word_count);
    }

    public function test_persist_batch_stores_the_search_text(): void
    {
        Redis::shouldReceive('rpush')->zeroOrMoreTimes();

        $media = $this->minimalMedia(1);
        $media['title'] = ['romaji' => 'Komi-san wa, Komyushou desu.', 'english' => "Komi Can't Communicate", 'native' => null];

        app(AnimeDataPersistenceService::class)->persistBatch([$media]);

        $this->assertSame(
            'komi san wa komyushou desu | komisanwakomyushoudesu | komi cant communicate | komicantcommunicate',
            Anime::where('anilist_id', 1)->value('search_text'),
        );
    }

    public function test_persist_batch_survives_a_genre_listed_twice(): void
    {
        // Card 4394: AniList listed one genre twice for one anime, the pivot
        // insert hit the primary key and the whole page's batch rolled back.
        Redis::shouldReceive('rpush')->zeroOrMoreTimes();
        Genre::create(['name' => 'Comedy']);

        $first = $this->minimalMedia(1);
        $first['genres'] = ['Action', 'Drama', 'Drama', 'comedy'];
        $second = $this->minimalMedia(2);
        $second['genres'] = ['Drama', 'Action'];

        app(AnimeDataPersistenceService::class)->persistBatch([$first, $second]);

        $anime = Anime::where('anilist_id', 1)->first();
        $this->assertEqualsCanonicalizing(['Action', 'Comedy', 'Drama'], $anime->genres()->pluck('name')->all());
        $this->assertSame(2, Anime::where('anilist_id', 2)->first()->genres()->count());
        $this->assertSame(3, Genre::count());
    }

    public function test_persist_single_survives_a_genre_listed_twice(): void
    {
        Redis::shouldReceive('rpush')->zeroOrMoreTimes();

        $media = $this->minimalMedia(7);
        $media['genres'] = ['Romance', 'Romance', 'ROMANCE'];

        $anime = app(AnimeDataPersistenceService::class)->persistSingle($media);

        $this->assertSame(['Romance'], $anime->fresh()->genres()->pluck('name')->all());
        $this->assertSame(1, Genre::count());
    }

    /** Card 7127: one bad title used to roll back the page and stop the sweep. */
    public function test_a_title_that_cant_be_read_or_stored_doesnt_stop_the_others(): void
    {
        Redis::shouldReceive('rpush')->zeroOrMoreTimes();
        DB::listen(function ($query): void {
            if (str_contains(str_replace('`', '"', $query->sql), 'insert into "anime"') && in_array('Refused', $query->bindings, true)) {
                throw new \RuntimeException('The database refuses this one');
            }
        });
        $refused = $this->minimalMedia(2);
        $refused['title']['romaji'] = 'Refused';

        $stored = app(AnimeDataPersistenceService::class)->persistBatch([$this->minimalMedia(1), $refused, ['title' => null], 'nonsense', $this->minimalMedia(3)]);

        $this->assertEqualsCanonicalizing([1, 3], $stored->keys()->all());
        $this->assertEqualsCanonicalizing([1, 3], Anime::pluck('anilist_id')->all());
    }

    public function test_a_fault_that_hits_every_title_is_still_an_error(): void
    {
        Redis::shouldReceive('rpush')->zeroOrMoreTimes();
        DB::listen(fn ($query) => str_contains(str_replace('`', '"', $query->sql), 'insert into "anime"') ? throw new \RuntimeException('No room left') : null);

        $this->expectExceptionMessage('No room left');
        app(AnimeDataPersistenceService::class)->persistBatch([$this->minimalMedia(1), $this->minimalMedia(2)]);
    }

    public function test_a_lost_connection_is_not_taken_for_bad_titles(): void
    {
        Redis::shouldReceive('rpush')->zeroOrMoreTimes();
        $tries = 0;
        DB::listen(function ($query) use (&$tries): void {
            if (str_contains(str_replace('`', '"', $query->sql), 'insert into "anime"')) {
                $tries++;
                throw new \RuntimeException('MySQL server has gone away');
            }
        });

        try {
            app(AnimeDataPersistenceService::class)->persistBatch([$this->minimalMedia(1), $this->minimalMedia(2)]);
            $this->fail('The job has to try the page again.');
        } catch (\RuntimeException $e) {
            $this->assertSame('MySQL server has gone away', $e->getMessage());
        }
        $this->assertSame(1, $tries);
    }

    public function test_only_the_title_with_a_taken_mal_id_goes_without(): void
    {
        Redis::shouldReceive('rpush')->zeroOrMoreTimes();
        Anime::factory()->create(['anilist_id' => 50, 'mal_id' => 500]);
        $media = fn (int $id, int $malId) => [...$this->minimalMedia($id), 'idMal' => $malId];

        app(AnimeDataPersistenceService::class)->persistBatch([$media(1, 500), $media(2, 200), $media(3, 200), $media(4, 400)]);

        $this->assertSame(
            [1 => null, 2 => 200, 3 => null, 4 => 400, 50 => 500],
            Anime::orderBy('anilist_id')->pluck('mal_id', 'anilist_id')->all(),
        );
    }

    public function test_a_missing_adult_flag_keeps_what_we_know(): void
    {
        Redis::shouldReceive('rpush')->zeroOrMoreTimes();
        Anime::factory()->create(['anilist_id' => 1, 'is_adult' => false]);
        Anime::factory()->create(['anilist_id' => 2, 'is_adult' => true]);
        $media = function (int $id): array {
            $media = $this->minimalMedia($id);
            unset($media['isAdult']);

            return $media;
        };

        app(AnimeDataPersistenceService::class)->persistBatch([$media(1), $media(2), $media(3)]);
        app(AnimeDataPersistenceService::class)->persistSingle($media(1));
        app(AnimeDataPersistenceService::class)->persistSingle($media(4));

        $this->assertSame(
            [1 => false, 2 => true, 3 => true, 4 => true],
            Anime::orderBy('anilist_id')->get()->pluck('is_adult', 'anilist_id')->all(),
        );
    }

    /**
     * @param  array<int, array{nodeId:int, recId:int, rating:int}>  $recommendations
     * @param  array<int, array<string, mixed>>|null  $recommendationsRaw
     */
    public function test_persist_batch_gives_new_anime_a_unique_slug_and_keeps_existing_ones(): void
    {
        Redis::shouldReceive('rpush')->zeroOrMoreTimes();

        $existing = Anime::factory()->create(['anilist_id' => 3, 'title_romaji' => 'Old Title']);
        Anime::query()->whereKey($existing->id)->update(['slug' => 'kept-slug']);
        $first = $this->minimalMedia(1);
        $first['title'] = ['romaji' => 'Sousou no Frieren', 'english' => 'Frieren', 'native' => null];
        $second = $this->minimalMedia(2);
        $second['title'] = ['romaji' => 'Frieren', 'english' => null, 'native' => null];
        $renamed = $this->minimalMedia(3);
        $renamed['title'] = ['romaji' => 'New Title', 'english' => null, 'native' => null];

        app(AnimeDataPersistenceService::class)->persistBatch([$first, $second, $renamed]);

        $this->assertSame('frieren', Anime::where('anilist_id', 1)->value('slug'));
        $this->assertSame('frieren-2', Anime::where('anilist_id', 2)->value('slug'));
        $this->assertSame('kept-slug', $existing->refresh()->slug);
        $this->assertSame(0, Anime::whereNull('slug')->count());
    }

    private function minimalMedia(int $id, array $recommendations = [], ?array $recommendationsRaw = null): array
    {
        $edges = $recommendationsRaw ?? array_map(fn (array $r) => [
            'node' => [
                'id' => $r['nodeId'],
                'rating' => $r['rating'],
                'mediaRecommendation' => ['id' => $r['recId'], 'type' => 'ANIME'],
            ],
        ], $recommendations);

        return [
            'id' => $id,
            'idMal' => null,
            'title' => ['romaji' => "Anime #{$id}", 'english' => null, 'native' => null],
            'synonyms' => [],
            'format' => 'TV',
            'status' => 'FINISHED',
            'season' => null,
            'seasonYear' => null,
            'source' => null,
            'episodes' => 12,
            'duration' => 24,
            'startDate' => null,
            'endDate' => null,
            'description' => null,
            'coverImage' => ['large' => null, 'medium' => null, 'color' => null],
            'bannerImage' => null,
            'trailer' => null,
            'averageScore' => null,
            'meanScore' => null,
            'popularity' => null,
            'trending' => null,
            'favourites' => null,
            'isAdult' => false,
            'updatedAt' => null,
            'genres' => [],
            'studios' => ['edges' => []],
            'relations' => ['edges' => []],
            'externalLinks' => [],
            'nextAiringEpisode' => null,
            'streamingEpisodes' => [],
            'airingSchedule' => ['nodes' => []],
            'characters' => ['edges' => []],
            'recommendations' => ['edges' => $edges],
        ];
    }
}
