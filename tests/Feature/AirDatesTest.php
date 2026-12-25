<?php

namespace Tests\Feature;

use App\Models\AiringSchedule;
use App\Models\Anime;
use App\Models\Episode;
use App\Services\AniListClient;
use App\Services\AnimeDataPersistenceService;
use App\Support\AirDates;
use Inertia\Testing\AssertableInertia;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Card 6691: dates and episodes on the anime page are no more exact than AniList is.
 */
class AirDatesTest extends TestCase
{
    /**
     * @param  array{?int, ?int, ?int}|null  $start
     * @param  array{?int, ?int, ?int}|null  $end
     * @param  array{label: string, text: string}|null  $shown
     */
    #[DataProvider('dates')]
    public function test_a_synced_title_shows_what_anilist_knows(?array $start, ?array $end, string $status, ?array $shown): void
    {
        $anime = app(AnimeDataPersistenceService::class)->persistBatch([[
            'id' => 1,
            'title' => ['romaji' => 'Dan Da Dan 3'],
            'status' => $status,
            'startDate' => $this->fuzzy($start),
            'endDate' => $this->fuzzy($end),
        ]])->first();

        $this->assertSame($shown, AirDates::describe($anime));
    }

    /** @return iterable<string, array{?array{?int, ?int, ?int}, ?array{?int, ?int, ?int}, string, ?array{label: string, text: string}}> */
    public static function dates(): iterable
    {
        yield 'only the month' => [[2027, 7, null], null, 'NOT_YET_RELEASED', ['label' => 'Airs', 'text' => 'July 2027']];
        yield 'the same month twice' => [[2027, 5, null], [2027, 5, null], 'NOT_YET_RELEASED', ['label' => 'Airs', 'text' => 'May 2027']];
        yield 'only the year' => [[2004, null, null], [2004, null, null], 'FINISHED', ['label' => 'Aired', 'text' => '2004']];
        yield 'one day' => [[2022, 11, 11], [2022, 11, 11], 'FINISHED', ['label' => 'Aired', 'text' => 'Nov 11, 2022']];
        yield 'a real first of the month' => [[2027, 7, 1], null, 'NOT_YET_RELEASED', ['label' => 'Airs', 'text' => 'Jul 1, 2027']];
        yield 'from and to' => [[2023, 9, 29], [2024, 3, null], 'FINISHED', ['label' => 'Aired', 'text' => 'Sep 29, 2023 – March 2024']];
        yield 'still airing' => [[1999, 10, 20], null, 'RELEASING', ['label' => 'Aired', 'text' => 'Oct 20, 1999']];
        yield 'nothing known' => [[null, null, null], null, 'NOT_YET_RELEASED', null];
    }

    public function test_dates_from_before_the_precision_was_stored_say_less_not_more(): void
    {
        $text = fn (string $from) => AirDates::describe(new Anime(['aired_from' => $from, 'status' => 'FINISHED']))['text'];

        $this->assertSame('Jul 2, 2027', $text('2027-07-02'));
        $this->assertSame('July 2027', $text('2027-07-01'));
        $this->assertSame('2004', $text('2004-01-01'));
    }

    public function test_the_command_asks_only_about_dates_that_may_be_made_up(): void
    {
        $make = fn (int $id, string $from, ?string $to = null) => Anime::factory()->create([
            'anilist_id' => $id, 'aired_from' => $from, 'aired_to' => $to, 'popularity' => 100 - $id,
        ]);
        $month = $make(1, '2027-07-01');
        $moved = $make(2, '2020-01-01', '2020-03-15');
        $gone = $make(3, '2004-01-01', '2004-01-01');
        $exact = $make(4, '2020-04-10', '2020-06-20');

        $client = Mockery::mock(AniListClient::class);
        $client->shouldReceive('query')->once()
            ->withArgs(fn (string $query, array $variables) => $variables === ['ids' => [1, 2, 3]])
            ->andReturn(['Page' => ['media' => [
                ['id' => 1, 'startDate' => $this->fuzzy([2027, 7, null]), 'endDate' => $this->fuzzy(null)],
                ['id' => 2, 'startDate' => $this->fuzzy([2020, 1, 11]), 'endDate' => $this->fuzzy([2020, 3, 15])],
            ]]]);
        $this->instance(AniListClient::class, $client);

        $this->artisan('anime:fill-date-precision')->assertSuccessful();
        // Everything is known now, so the second run asks nothing (once() above).
        $this->artisan('anime:fill-date-precision')->assertSuccessful();

        $this->assertSame('July 2027', AirDates::describe($month->fresh())['text']);
        $this->assertSame('Jan 11, 2020 – Mar 15, 2020', AirDates::describe($moved->fresh())['text']);
        $this->assertSame('2004', AirDates::describe($gone->fresh())['text']);
        $this->assertNull($exact->fresh()->aired_from_precision);
        $this->assertSame('Apr 10, 2020 – Jun 20, 2020', AirDates::describe($exact->fresh())['text']);
    }

    public function test_episodes_that_must_have_aired_are_not_tba(): void
    {
        $this->travelTo('2026-12-24 12:00:00');

        $finished = Anime::factory()->create(['status' => 'FINISHED', 'episodes' => 3]);
        $this->episodes($finished, [1 => null, 2 => null, 3 => '2024-03-22']);
        $this->assertPage($finished, 3, [1 => 'aired', 2 => 'aired', 3 => 'aired']);

        // Like One Piece: no total, a list with gaps, and a next episode.
        $running = Anime::factory()->create(['status' => 'RELEASING', 'episodes' => null]);
        $this->episodes($running, [62 => null, 1147 => '2025-10-05', 1181 => '2026-12-27', 1182 => null]);
        AiringSchedule::create(['anime_id' => $running->id, 'anilist_airing_id' => 1, 'episode' => 1181, 'airs_at' => '2026-12-27 00:00:00']);
        $this->assertPage($running, 1180, [62 => 'aired', 1147 => 'aired', 1181 => 'upcoming', 1182 => 'unknown']);

        $announced = Anime::factory()->create(['status' => 'NOT_YET_RELEASED', 'episodes' => null]);
        $this->episodes($announced, [1 => null]);
        $this->assertPage($announced, null, [1 => 'unknown']);
    }

    /** @param  array<int, ?string>  $airDates */
    private function episodes(Anime $anime, array $airDates): void
    {
        foreach ($airDates as $number => $airDate) {
            Episode::create(['anime_id' => $anime->id, 'number' => $number, 'air_date' => $airDate]);
        }
    }

    /** @param  array<int, string>  $statuses */
    private function assertPage(Anime $anime, ?int $total, array $statuses): void
    {
        $this->get(route('anime.show', $anime))->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page
                ->where('anime.episodes_total', $total)
                ->where('anime.episodes_list', fn ($list) => collect($list)->pluck('status', 'number')->all() === $statuses),
        );
    }

    /**
     * @param  array{?int, ?int, ?int}|null  $date
     * @return array{year: ?int, month: ?int, day: ?int}
     */
    private function fuzzy(?array $date): array
    {
        return array_combine(['year', 'month', 'day'], $date ?? [null, null, null]);
    }
}
