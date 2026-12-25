<?php

namespace Tests\Feature;

use App\Models\AiringSchedule;
use App\Models\Anime;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Card 6663: /schedule sends every hour of the viewer's own week. The page puts the shows
 * under their days (schedule.spec.ts).
 */
class ScheduleWeekTest extends TestCase
{
    private int $episode = 0;

    /**
     * @param  list<string>  $inside
     * @param  list<string>  $outside
     */
    #[DataProvider('weeks')]
    public function test_the_whole_local_week_is_sent(
        ?string $zone,
        string $now,
        int $week,
        array $mondays,
        array $inside,
        array $outside,
    ): void {
        $this->travelTo(Carbon::parse($now, 'UTC'));

        $anime = Anime::factory()->create(['is_adult' => false]);
        foreach ([...$inside, ...$outside] as $airsAt) {
            AiringSchedule::create([
                'anime_id' => $anime->id,
                'anilist_airing_id' => 1000 + $this->episode,
                'episode' => ++$this->episode,
                'airs_at' => Carbon::parse($airsAt, 'UTC'),
            ]);
        }

        if ($zone !== null) {
            $this->actingAs(User::factory()->create(['timezone' => $zone]));
        }

        $this->get("/schedule?week={$week}")->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page
                ->component('SchedulePage')
                ->where('firstMonday', $mondays[0])
                ->where('lastMonday', $mondays[1])
                ->where('slots', fn ($slots) => collect($slots)->pluck('episode')->all() === range(1, count($inside))),
        );
    }

    /** @return iterable<string, array{?string, string, int, list<string>, list<string>, list<string>}> */
    public static function weeks(): iterable
    {
        yield 'a guest gets the week as it is anywhere, from UTC+14 to UTC-12' => [
            null, '2026-12-24 22:00', 0, ['2026-12-21', '2026-12-21'],
            ['2026-12-20 10:00', '2026-12-28 11:59'],
            ['2026-12-20 09:59', '2026-12-28 12:00'],
        ];
        yield 'a guest, next week' => [
            null, '2026-12-24 22:00', 1, ['2026-12-28', '2026-12-28'],
            ['2026-12-27 10:00', '2027-01-04 11:59'],
            ['2026-12-27 09:59', '2027-01-04 12:00'],
        ];
        yield 'a guest early on Monday: still Sunday in America' => [
            null, '2026-12-28 03:00', 0, ['2026-12-21', '2026-12-28'],
            ['2026-12-20 10:00', '2027-01-04 11:59'],
            ['2026-12-20 09:59', '2027-01-04 12:00'],
        ];
        yield 'a guest on Sunday evening: already Monday in Asia' => [
            null, '2026-12-27 18:00', 0, ['2026-12-21', '2026-12-28'],
            ['2026-12-20 10:00', '2027-01-04 11:59'],
            ['2026-12-20 09:59', '2027-01-04 12:00'],
        ];
        yield 'an account in Los Angeles on Sunday evening' => [
            'America/Los_Angeles', '2026-12-28 03:00', 0, ['2026-12-21', '2026-12-21'],
            ['2026-12-21 08:00', '2026-12-28 07:59'],
            ['2026-12-21 07:59', '2026-12-28 08:00'],
        ];
        yield 'an account in Tokyo on Monday morning' => [
            'Asia/Tokyo', '2026-12-27 18:00', 0, ['2026-12-28', '2026-12-28'],
            ['2026-12-27 15:00', '2027-01-03 14:59'],
            ['2026-12-27 14:59', '2027-01-03 15:00'],
        ];
        yield 'the week summer time starts in Los Angeles is an hour shorter' => [
            'America/Los_Angeles', '2026-03-05 12:00', 0, ['2026-03-02', '2026-03-02'],
            ['2026-03-02 08:00', '2026-03-09 06:59'],
            ['2026-03-02 07:59', '2026-03-09 07:00'],
        ];
    }
}
