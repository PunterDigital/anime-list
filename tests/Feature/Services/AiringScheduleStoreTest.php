<?php

namespace Tests\Feature\Services;

use App\Jobs\SyncAiringSchedulePage;
use App\Models\AiringSchedule;
use App\Models\Anime;
use App\Services\AniListClient;
use Illuminate\Database\UniqueConstraintViolationException;
use Mockery;
use Tests\TestCase;

/**
 * Card 6683: one row per anime and episode, also when AniList gives an airing a new id.
 */
class AiringScheduleStoreTest extends TestCase
{
    public function test_an_airing_with_a_new_id_replaces_the_old_row(): void
    {
        $anime = Anime::factory()->create(['anilist_id' => 204011]);
        $other = Anime::factory()->create(['anilist_id' => 5]);
        $this->sync([[100, 204011, 9, 1_000_000], [101, 204011, 10, 2_000_000], [102, 5, 10, 2_000_000]]);

        $this->sync([[425855, 204011, 10, 2_600_000]]);

        $this->assertSame(
            [[$anime->id, 9, 100, 1_000_000], [$anime->id, 10, 425855, 2_600_000], [$other->id, 10, 102, 2_000_000]],
            $this->stored(),
        );
    }

    public function test_a_known_airing_is_updated_in_place(): void
    {
        Anime::factory()->create(['anilist_id' => 5]);
        $this->sync([[100, 5, 1, 1_000_000]]);
        $id = AiringSchedule::sole()->id;

        $this->sync([[100, 5, 1, 1_700_000]]);

        $this->assertSame($id, AiringSchedule::sole()->id);
        $this->assertSame(1_700_000, AiringSchedule::sole()->airs_at->getTimestamp());
    }

    public function test_airings_whose_episode_numbers_move_along_do_not_collide(): void
    {
        $anime = Anime::factory()->create(['anilist_id' => 5]);
        $this->sync([[100, 5, 1, 1_000_000], [101, 5, 2, 2_000_000]]);

        // Episode 1 became a recap: everything moves up one.
        $this->sync([[100, 5, 2, 1_000_000], [101, 5, 3, 2_000_000]]);

        $this->assertSame([[$anime->id, 2, 100, 1_000_000], [$anime->id, 3, 101, 2_000_000]], $this->stored());
    }

    public function test_an_episode_sent_twice_is_stored_once_with_the_latest_id(): void
    {
        $anime = Anime::factory()->create(['anilist_id' => 5]);

        $this->sync([[201, 5, 1, 2_000_000], [200, 5, 1, 1_000_000]]);

        $this->assertSame([[$anime->id, 1, 201, 2_000_000]], $this->stored());
    }

    public function test_the_migration_keeps_the_row_the_sync_touched_last(): void
    {
        $migration = require database_path('migrations/2026_12_25_000002_keep_one_airing_per_episode.php');
        $migration->down();

        $anime = Anime::factory()->create();
        foreach ([[1, 10, 2], [2, 10, 0], [3, 10, 5], [4, 11, 9]] as [$airingId, $episode, $daysAgo]) {
            AiringSchedule::forceCreate([
                'anime_id' => $anime->id,
                'anilist_airing_id' => $airingId,
                'episode' => $episode,
                'airs_at' => now(),
                'updated_at' => now()->subDays($daysAgo),
            ]);
        }

        $migration->up();

        $this->assertSame([2, 4], AiringSchedule::orderBy('id')->pluck('anilist_airing_id')->all());
        $this->expectException(UniqueConstraintViolationException::class);
        AiringSchedule::create(['anime_id' => $anime->id, 'anilist_airing_id' => 9, 'episode' => 10, 'airs_at' => now()]);
    }

    /**
     * @param  list<array{int, int, int, int}>  $airings  id, AniList anime id, episode, time
     */
    private function sync(array $airings): void
    {
        $client = Mockery::mock(AniListClient::class);
        $client->shouldReceive('query')->once()->andReturn(['Page' => [
            'pageInfo' => ['hasNextPage' => false, 'currentPage' => 1, 'lastPage' => 1, 'total' => count($airings)],
            'airingSchedules' => array_map(fn (array $airing) => [
                'id' => $airing[0],
                'media' => ['id' => $airing[1]],
                'episode' => $airing[2],
                'airingAt' => $airing[3],
            ], $airings),
        ]]);
        $client->shouldReceive('storeRawResponse');
        $this->instance(AniListClient::class, $client);

        app()->call([new SyncAiringSchedulePage(page: 1, airingAtGreater: 0, airingAtLesser: 3_000_000), 'handle']);
    }

    /** @return list<array{int, int, int, int}> */
    private function stored(): array
    {
        return AiringSchedule::orderBy('anime_id')->orderBy('episode')->get()
            ->map(fn (AiringSchedule $row) => [$row->anime_id, $row->episode, $row->anilist_airing_id, $row->airs_at->getTimestamp()])
            ->all();
    }
}
