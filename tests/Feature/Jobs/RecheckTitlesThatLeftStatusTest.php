<?php

namespace Tests\Feature\Jobs;

use App\Exceptions\AniListServiceUnavailableException;
use App\Jobs\RecheckTitlesThatLeftStatus;
use App\Jobs\SyncAnimePage;
use App\Models\Anime;
use App\Models\SyncRun;
use App\Services\AniListClient;
use App\Services\AniListQueryBuilder;
use App\Services\AnimeRefreshPolicy;
use App\Services\SyncRunTracker;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\Job as QueueJobContract;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Card 7773: a finished title kept its old status for weeks. The RELEASING and
 * NOT_YET_RELEASED syncs no longer get it from AniList, and the weekly sync
 * leaves finished titles out.
 */
class RecheckTitlesThatLeftStatusTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    protected function setUp(): void
    {
        parent::setUp();

        Redis::shouldReceive('rpush')->zeroOrMoreTimes();
        Queue::fake();
    }

    #[DataProvider('statuses')]
    public function test_a_title_that_finished_is_finished_here_after_the_next_sync(string $status): void
    {
        $still = $this->title(11, $status);
        $finished = $this->title(22, $status);
        $elsewhere = $this->title(33, 'HIATUS');

        $this->fakeAniList([$this->media(11, $status), $this->media(22, 'FINISHED')]);
        $this->artisan('sync:anime', ['--status' => $status])->assertSuccessful();
        $this->runQueued(SyncAnimePage::class);

        $this->assertSame($status, $finished->fresh()->status, 'The sync of one status never sees it.');

        $this->runQueued(RecheckTitlesThatLeftStatus::class);

        $this->assertSame('FINISHED', $finished->fresh()->status);
        $this->assertSame($status, $still->fresh()->status);
        $this->assertSame('HIATUS', $elsewhere->fresh()->status);
        $this->assertSame([[22]], $this->askedFor);
    }

    public static function statuses(): array
    {
        return ['airing' => ['RELEASING'], 'not released' => ['NOT_YET_RELEASED']];
    }

    /** Card 8328. */
    public function test_a_title_that_ends_while_on_a_break_is_finished_here_within_a_day(): void
    {
        $ended = $this->title(22, 'HIATUS');
        $still = $this->title(33, 'HIATUS');
        $airing = $this->title(44, 'RELEASING');

        $event = collect(app(Schedule::class)->events())->firstWhere('description', 'recheck-titles-on-a-break');
        $this->assertNotNull($event);
        $this->assertSame('20 4 * * *', $event->expression);

        $this->fakeAniList([$this->media(22, 'FINISHED'), $this->media(33, 'HIATUS'), $this->media(44, 'FINISHED')]);
        $this->travel(1)->minutes();
        $event->run(app());
        Queue::assertPushedOn('sync', RecheckTitlesThatLeftStatus::class);
        $this->runQueued(RecheckTitlesThatLeftStatus::class);

        $this->assertSame('FINISHED', $ended->fresh()->status);
        $this->assertSame('HIATUS', $still->fresh()->status);
        $this->assertSame('RELEASING', $airing->fresh()->status);
        $this->assertSame([[22, 33]], $this->askedFor);
    }

    public function test_the_weekly_sync_leaves_finished_titles_out(): void
    {
        $this->assertStringContainsString('status_not: FINISHED', AniListQueryBuilder::updatedSince());
    }

    public function test_nothing_is_rechecked_before_every_page_is_in(): void
    {
        $this->title(22, 'RELEASING');

        // Another page to come.
        $this->sweep(['hasNextPage' => true, 'lastPage' => 2]);
        Queue::assertNotPushed(RecheckTitlesThatLeftStatus::class);

        // AniList stops serving pages at its depth limit.
        config(['anilist.sync.max_page_depth' => 50]);
        $this->sweep(['hasNextPage' => true, 'lastPage' => 2]);
        Queue::assertNotPushed(RecheckTitlesThatLeftStatus::class);

        // An empty answer is a fault, not a week without anime.
        $this->sweep(['hasNextPage' => false, 'lastPage' => 1], []);
        Queue::assertNotPushed(RecheckTitlesThatLeftStatus::class);

        // One season isn't the whole status.
        $this->sweep(['hasNextPage' => false, 'lastPage' => 1], season: 'FALL');
        Queue::assertNotPushed(RecheckTitlesThatLeftStatus::class);

        $this->sweep(['hasNextPage' => false, 'lastPage' => 1]);
        Queue::assertPushed(RecheckTitlesThatLeftStatus::class, 1);
    }

    public function test_an_outage_changes_nothing_and_is_waited_out(): void
    {
        $title = $this->title(22, 'RELEASING');

        $client = Mockery::mock(AniListClient::class);
        $client->shouldReceive('query')->once()->andThrow(new AniListServiceUnavailableException(503, retryAfter: 900));
        $this->instance(AniListClient::class, $client);

        $queued = Mockery::mock(QueueJobContract::class);
        $queued->shouldReceive('release')->once()->with(900);

        $job = new RecheckTitlesThatLeftStatus('RELEASING', now()->timestamp);
        $job->setJob($queued);
        app()->call([$job, 'handle']);

        $this->assertSame('RELEASING', $title->fresh()->status);
        Queue::assertNotPushed(RecheckTitlesThatLeftStatus::class);
    }

    public function test_more_titles_than_one_request_holds_go_on_in_the_next(): void
    {
        config(['anilist.refresh.batch_size' => 2]);
        foreach ([11, 22, 33] as $id) {
            $this->title($id, 'RELEASING');
        }
        // 22 is gone from AniList: it is left alone and not asked for twice.
        $this->fakeAniList([$this->media(11, 'FINISHED'), $this->media(33, 'FINISHED')]);

        RecheckTitlesThatLeftStatus::dispatch('RELEASING', now()->timestamp);
        $this->runQueued(RecheckTitlesThatLeftStatus::class);
        $this->runQueued(RecheckTitlesThatLeftStatus::class);

        $this->assertSame([[11, 22], [33]], $this->askedFor);
        $this->assertSame(['FINISHED', 'RELEASING', 'FINISHED'], Anime::query()->orderBy('id')->pluck('status')->all());
        $this->assertNull(Anime::query()->firstWhere('anilist_id', 22)->refresh_excluded_at);
    }

    public function test_a_title_that_is_gone_from_anilist_is_not_asked_for_again(): void
    {
        $gone = $this->title(22, 'RELEASING');
        $gone->forceFill(['refresh_excluded_at' => now()->subDay(), 'refresh_exclusion_reason' => AnimeRefreshPolicy::REASON_MISSING_UPSTREAM])->save();
        // Marked as gone once, and seen in a sync since.
        $back = $this->title(33, 'RELEASING');
        $back->forceFill(['refresh_excluded_at' => now()->subDays(20), 'refresh_exclusion_reason' => AnimeRefreshPolicy::REASON_MISSING_UPSTREAM])->save();

        $this->fakeAniList([$this->media(33, 'FINISHED')]);
        RecheckTitlesThatLeftStatus::dispatch('RELEASING', now()->timestamp);
        $this->runQueued(RecheckTitlesThatLeftStatus::class);

        $this->assertSame([[33]], $this->askedFor);
        $this->assertSame('FINISHED', $back->fresh()->status);
    }

    /** @var list<list<int>> the ids of each request that asks by id */
    private array $askedFor = [];

    private function title(int $anilistId, string $status): Anime
    {
        return Anime::factory()->create(['anilist_id' => $anilistId, 'status' => $status, 'synced_at' => now()->subDays(8)]);
    }

    /**
     * Answers like AniList: by status or by id, from the same titles.
     *
     * @param  list<array<string, mixed>>  $catalogue
     */
    private function fakeAniList(array $catalogue): void
    {
        $client = Mockery::mock(AniListClient::class);
        $client->shouldReceive('storeRawResponse')->zeroOrMoreTimes();
        $client->shouldReceive('query')->andReturnUsing(function (string $query, array $variables) use ($catalogue): array {
            if (isset($variables['ids'])) {
                $this->askedFor[] = $variables['ids'];
            }

            return ['Page' => [
                'pageInfo' => ['hasNextPage' => false, 'currentPage' => 1, 'lastPage' => 1, 'total' => count($catalogue)],
                'media' => array_values(array_filter($catalogue, fn (array $media): bool => isset($variables['ids'])
                    ? in_array($media['id'], $variables['ids'], true)
                    : $media['status'] === $variables['status'])),
            ]];
        });
        $this->instance(AniListClient::class, $client);
    }

    /** Runs the newest queued job of a class, as a worker would. */
    private function runQueued(string $class): void
    {
        $job = Queue::pushed($class)->last();
        $this->assertNotNull($job, "{$class} wasn't queued.");
        app()->call([$job, 'handle']);
    }

    private function sweep(array $pageInfo, ?array $media = null, ?string $season = null): void
    {
        $client = Mockery::mock(AniListClient::class);
        $client->shouldReceive('storeRawResponse')->zeroOrMoreTimes();
        $client->shouldReceive('query')->once()->andReturn([
            'Page' => ['pageInfo' => $pageInfo, 'media' => $media ?? [$this->media(11, 'RELEASING')]],
        ]);
        $this->instance(AniListClient::class, $client);

        $run = app(SyncRunTracker::class)->start(SyncRun::MODE_TARGETED, 'RELEASING');
        app()->call([new SyncAnimePage(page: 1, mode: SyncRun::MODE_TARGETED, anilistStatus: 'RELEASING', anilistSeason: $season, syncRunId: $run->id), 'handle']);
    }

    /** @return array<string, mixed> */
    private function media(int $id, string $status): array
    {
        return [
            'id' => $id,
            'title' => ['romaji' => "Anime {$id}", 'english' => null, 'native' => null],
            'format' => 'TV',
            'status' => $status,
            'episodes' => 12,
            'isAdult' => false,
        ];
    }
}
