<?php

namespace Tests\Feature\Jobs;

use App\Console\Commands\SyncScheduleCommand;
use App\Jobs\ResolveAnimeRecommendations;
use App\Jobs\SyncAiringSchedulePage;
use App\Jobs\SyncAnimePage;
use App\Jobs\SyncRecommendationsPage;
use App\Models\AiringSchedule;
use App\Models\Anime;
use App\Models\SyncRun;
use App\Services\AniListClient;
use App\Services\SyncRunTracker;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Tests\TestCase;

/** Card 7127: a sync gets to its end, whatever one row or one older run does. */
class SyncPagesSkipBadRowsTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    protected function setUp(): void
    {
        parent::setUp();

        Redis::shouldReceive('rpush')->zeroOrMoreTimes()->byDefault();
        Queue::fake();
    }

    /** @param  array<string, mixed>  $page */
    private function fakeAniList(array $page, ?callable $meanwhile = null): void
    {
        $client = Mockery::mock(AniListClient::class);
        $client->shouldReceive('query')->once()->andReturnUsing(function () use ($page, $meanwhile) {
            $meanwhile && $meanwhile();

            return ['Page' => $page];
        });
        $client->shouldReceive('storeRawResponse')->zeroOrMoreTimes();
        $this->instance(AniListClient::class, $client);
    }

    private function noAniList(): void
    {
        $client = Mockery::mock(AniListClient::class);
        $client->shouldReceive('query')->never();
        $this->instance(AniListClient::class, $client);
    }

    public function test_an_impossible_airing_is_skipped_and_the_rest_is_stored(): void
    {
        $anime = Anime::factory()->create(['anilist_id' => 10]);
        $from = now()->timestamp;
        $airing = fn (int $id, mixed $episode, mixed $at) => ['id' => $id, 'episode' => $episode, 'airingAt' => $at, 'media' => ['id' => 10]];
        $this->fakeAniList([
            'pageInfo' => ['hasNextPage' => false],
            'airingSchedules' => [
                $airing(1, 4, $from + 100),
                $airing(2, 99999999999, $from + 200),
                $airing(3, 5, 99999999999),
                $airing(4, 6, null),
                $airing(5, 7, $from - 86400 * 400),
                null,
                $airing(6, 8, $from + 300),
            ],
        ]);

        $run = app(SyncRunTracker::class)->start(SyncRun::MODE_SCHEDULE);
        app()->call([new SyncAiringSchedulePage(page: 1, airingAtGreater: $from, airingAtLesser: $from + 1000, syncRunId: $run->id), 'handle']);

        $this->assertSame([4, 8], AiringSchedule::where('anime_id', $anime->id)->orderBy('episode')->pluck('episode')->all());
        $this->assertSame(SyncRun::STATUS_COMPLETED, $run->fresh()->status);
    }

    public function test_a_recommendations_sweep_that_goes_round_stops(): void
    {
        config(['anilist.sync.max_page_depth' => 100]);
        $this->fakeAniList(['pageInfo' => ['hasNextPage' => true, 'lastPage' => 9], 'media' => [['id' => 300, 'recommendations' => null], ['id' => 400]]]);

        $run = app(SyncRunTracker::class)->start(SyncRun::MODE_RECOMMENDATIONS);
        app()->call([new SyncRecommendationsPage(page: 2, perPage: 50, syncRunId: $run->id, idGreater: 400, pageOffset: 2), 'handle']);

        Queue::assertNotPushed(SyncRecommendationsPage::class);
        Queue::assertPushed(ResolveAnimeRecommendations::class);
        $this->assertStringContainsString('Stopped early', $run->fresh()->last_error);
    }

    public function test_a_page_of_a_replaced_run_asks_nothing_and_starts_nothing(): void
    {
        $this->noAniList();

        foreach ([
            SyncRun::MODE_SCHEDULE => fn (int $run) => new SyncAiringSchedulePage(page: 2, airingAtGreater: 0, airingAtLesser: 1, syncRunId: $run),
            SyncRun::MODE_RECOMMENDATIONS => fn (int $run) => new SyncRecommendationsPage(page: 2, syncRunId: $run),
            SyncRun::MODE_FULL => fn (int $run) => new SyncAnimePage(page: 2, mode: SyncRun::MODE_FULL, syncRunId: $run),
        ] as $mode => $job) {
            $old = app(SyncRunTracker::class)->start($mode);
            app(SyncRunTracker::class)->start($mode);
            $this->assertSame(SyncRun::STATUS_SUPERSEDED, $old->fresh()->status);

            app()->call([$job($old->id), 'handle']);

            $this->assertSame(SyncRun::STATUS_SUPERSEDED, $old->fresh()->status);
        }

        Queue::assertNothingPushed();
    }

    public function test_a_run_replaced_while_its_page_was_on_the_way_stays_replaced(): void
    {
        $old = app(SyncRunTracker::class)->start(SyncRun::MODE_FULL);
        $this->fakeAniList(
            ['pageInfo' => ['hasNextPage' => false, 'lastPage' => 1], 'media' => []],
            fn () => app(SyncRunTracker::class)->start(SyncRun::MODE_FULL),
        );

        app()->call([new SyncAnimePage(page: 1, mode: SyncRun::MODE_FULL, syncRunId: $old->id), 'handle']);

        $this->assertSame(SyncRun::STATUS_SUPERSEDED, $old->fresh()->status);
    }

    public function test_the_schedule_sync_waits_for_the_one_that_is_going(): void
    {
        $this->artisan(SyncScheduleCommand::class)->assertSuccessful();
        $this->artisan(SyncScheduleCommand::class)->expectsOutputToContain('already in progress')->assertSuccessful();
        Queue::assertPushed(SyncAiringSchedulePage::class, 1);

        $this->artisan(SyncScheduleCommand::class, ['--force' => true])->assertSuccessful();
        Queue::assertPushed(SyncAiringSchedulePage::class, 2);
    }
}
