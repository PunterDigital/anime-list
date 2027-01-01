<?php

namespace Tests\Feature\Jobs;

use App\Jobs\ResolveAnimeRecommendations;
use App\Jobs\ResolveAnimeRelations;
use App\Jobs\SyncRecommendationsPage;
use App\Models\Anime;
use App\Models\AnimeRelation;
use App\Models\Recommendation;
use App\Models\SyncRun;
use App\Services\AniListClient;
use App\Services\AnimeDataPersistenceService;
use App\Services\SyncRunTracker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Mockery;
use Tests\Support\FakeRedisLists;
use Tests\TestCase;

/** Card 7135. */
class ResolvePendingLinksTest extends TestCase
{
    private FakeRedisLists $redis;

    private Anime $source;

    private Anime $target;

    protected function setUp(): void
    {
        parent::setUp();

        $this->redis = FakeRedisLists::install();
        $this->source = Anime::factory()->create(['anilist_id' => 111]);
        $this->target = Anime::factory()->create(['anilist_id' => 222]);
    }

    private function recommendation(int $to, int $id, int $rating, int $from = 111): string
    {
        return json_encode(['from_anilist_id' => $from, 'to_anilist_id' => $to, 'anilist_recommendation_id' => $id, 'rating' => $rating]);
    }

    private function relation(mixed $to, mixed $type = 'SEQUEL', mixed $from = 111): string
    {
        return json_encode(['from_anilist_id' => $from, 'to_anilist_id' => $to, 'relation_type' => $type]);
    }

    public function test_recommendations_are_stored_and_the_higher_rating_counts(): void
    {
        $this->redis->lists['sync:pending_recommendations'] = [
            $this->recommendation(222, 900, 10),
            $this->recommendation(222, 901, 75),
            $this->recommendation(111, 902, 100),
        ];

        (new ResolveAnimeRecommendations)->handle();

        $row = Recommendation::sole();
        $this->assertSame([$this->source->id, $this->target->id, 75], [$row->anime_id, $row->recommended_anime_id, $row->rating]);
        $this->assertEquals(901, $row->anilist_recommendation_id);
        $this->assertSame([], $this->redis->lists['sync:pending_recommendations']);
        $this->assertSame([], $this->redis->sets['sync:waiting_recommendations'] ?? []);
    }

    public function test_a_link_waits_for_its_title_and_is_dropped_after_90_days(): void
    {
        $this->redis->lists['sync:pending_relations'] = [$this->relation(333), $this->relation(444)];
        // Where links waited before.
        $this->redis->lists['sync:unresolved_relations'] = [$this->relation(555), $this->relation(222, 'PREQUEL')];

        (new ResolveAnimeRelations)->handle();

        $this->assertSame(['PREQUEL'], AnimeRelation::pluck('relation_type')->all());
        $this->assertSame([[], []], array_values($this->redis->lists));
        $this->assertCount(3, $this->redis->sets['sync:waiting_relations']);

        $this->travel(60)->days();
        $arrived = Anime::factory()->create(['anilist_id' => 333]);
        // Seen again, which doesn't start the 90 days over.
        $this->redis->lists['sync:pending_relations'] = [$this->relation(444)];
        (new ResolveAnimeRelations)->handle();

        $this->assertTrue(AnimeRelation::where('related_anime_id', $arrived->id)->exists());
        $this->assertSame([$this->relation(444), $this->relation(555)], $this->redis->zrange('sync:waiting_relations', 0, 9));
        $this->assertSame(1, count(array_unique($this->redis->sets['sync:waiting_relations'])));

        $this->travel(31)->days();
        (new ResolveAnimeRelations)->handle();
        $this->assertSame([], $this->redis->sets['sync:waiting_relations']);
    }

    public function test_links_that_make_no_sense_are_dropped_and_the_rest_is_stored(): void
    {
        $this->redis->lists['sync:pending_relations'] = [
            'not json', '7', $this->relation(null), $this->relation(222, null), $this->relation(222, str_repeat('X', 40)),
            $this->relation(222), $this->relation(222),
        ];

        (new ResolveAnimeRelations)->handle();

        $this->assertSame(1, AnimeRelation::count());
        $this->assertSame([], $this->redis->sets['sync:waiting_relations'] ?? []);
    }

    public function test_a_job_that_is_cut_off_loses_nothing(): void
    {
        $items = [$this->relation(222), $this->relation(333)];
        $this->redis->lists['sync:pending_relations'] = $items;
        $down = true;
        DB::listen(function ($query) use (&$down): void {
            if ($down && str_contains(str_replace('`', '"', $query->sql), 'insert into "anime_relations"')) {
                throw new \RuntimeException('MySQL server has gone away');
            }
        });

        try {
            (new ResolveAnimeRelations)->handle();
            $this->fail('The job has to be tried again.');
        } catch (\RuntimeException) {
            $this->assertSame($items, $this->redis->lists['sync:pending_relations']);
        }

        $down = false;
        (new ResolveAnimeRelations)->handle();
        $this->assertSame(1, AnimeRelation::count());
        $this->assertCount(1, $this->redis->sets['sync:waiting_relations']);
    }

    public function test_one_link_the_database_refuses_doesnt_stop_the_others(): void
    {
        $this->redis->lists['sync:pending_relations'] = [$this->relation(222, 'SEQUEL'), $this->relation(222, 'REFUSED'), $this->relation(222, 'OTHER')];
        DB::listen(function ($query): void {
            if (str_contains(str_replace('`', '"', $query->sql), 'insert into "anime_relations"') && in_array('REFUSED', $query->bindings, true)) {
                DB::table('anime_relations')->where('relation_type', 'REFUSED')->delete();
                throw new \RuntimeException('Data too long');
            }
        });

        (new ResolveAnimeRelations)->handle();

        $this->assertEqualsCanonicalizing(['SEQUEL', 'OTHER'], AnimeRelation::pluck('relation_type')->all());
        $this->assertSame([], $this->redis->lists['sync:pending_relations']);
    }

    public function test_long_lists_are_taken_in_parts(): void
    {
        $this->redis->lists['sync:pending_relations'] = array_map(fn (int $id) => $this->relation($id), [...range(1000, 2200), 222]);

        (new ResolveAnimeRelations)->handle();
        $this->assertCount(1201, $this->redis->sets['sync:waiting_relations']);

        Anime::factory()->create(['anilist_id' => 2200]);
        (new ResolveAnimeRelations)->handle();
        $this->assertCount(1200, $this->redis->sets['sync:waiting_relations']);
        $this->assertSame(2, AnimeRelation::count());
    }

    public function test_one_waiting_job_is_enough(): void
    {
        Queue::fake();

        ResolveAnimeRelations::dispatch();
        ResolveAnimeRelations::dispatch();
        ResolveAnimeRecommendations::dispatch();

        Queue::assertPushed(ResolveAnimeRelations::class, 1);
        Queue::assertPushed(ResolveAnimeRecommendations::class, 1);
    }

    public function test_a_recommendations_sweep_stores_along_the_way(): void
    {
        Queue::fake();
        $client = Mockery::mock(AniListClient::class);
        $client->shouldReceive('query')->twice()->andReturn(['Page' => ['pageInfo' => ['hasNextPage' => true, 'lastPage' => 20], 'media' => [['id' => 1]]]]);
        $client->shouldReceive('storeRawResponse')->zeroOrMoreTimes();
        $this->instance(AniListClient::class, $client);
        $run = app(SyncRunTracker::class)->start(SyncRun::MODE_RECOMMENDATIONS);

        app()->call([new SyncRecommendationsPage(page: 9, syncRunId: $run->id), 'handle']);
        Queue::assertNotPushed(ResolveAnimeRecommendations::class);
        app()->call([new SyncRecommendationsPage(page: 10, syncRunId: $run->id), 'handle']);
        Queue::assertPushed(ResolveAnimeRecommendations::class, 1);

    }

    public function test_a_recommendations_sweep_that_fails_stores_what_it_has(): void
    {
        Queue::fake();

        (new SyncRecommendationsPage(page: 11))->failed(new \RuntimeException('x'));

        Queue::assertPushed(ResolveAnimeRecommendations::class, 1);
    }

    public function test_a_sync_fails_when_links_cant_be_kept_and_a_visitor_doesnt_notice(): void
    {
        Redis::shouldReceive('rpush')->andThrow(new \RuntimeException('Redis is away'));
        $media = ['id' => 5, 'title' => ['romaji' => 'Five'], 'relations' => ['edges' => [['relationType' => 'SEQUEL', 'node' => ['id' => 6, 'type' => 'ANIME']]]]];
        $service = app(AnimeDataPersistenceService::class);

        $this->assertSame('Five', $service->persistSingle($media)->title_romaji);
        $this->assertCount(1, $service->persistBatch([$media]));

        $this->expectExceptionMessage('Redis is away');
        $service->persistBatch([$media], linksMatter: true);
    }
}
