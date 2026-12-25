<?php

namespace Tests\Feature;

use App\Support\ShioriPicture;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Card 7082: which picture of AniTrack's mascot shows when. */
class ShioriPictureTest extends TestCase
{
    /** @return array<int, array{string, string}> */
    public static function days(): array
    {
        return [
            ['2026-12-25', 'christmas'], ['2026-12-26', 'christmas'], ['2026-12-27', 'new-year'], ['2027-01-07', 'new-year'],
            ['2027-01-08', 'everyday'], ['2027-02-07', 'everyday'], ['2027-02-08', 'valentines'], ['2027-02-14', 'valentines'],
            ['2027-02-15', 'everyday'], ['2028-02-29', 'everyday'], ['2027-03-01', 'spring'], ['2027-05-31', 'spring'],
            ['2027-06-01', 'summer'], ['2027-08-31', 'summer'], ['2027-09-01', 'autumn'], ['2027-10-16', 'autumn'],
            ['2027-10-17', 'halloween'], ['2027-10-31', 'halloween'], ['2027-11-01', 'autumn'], ['2027-11-30', 'autumn'],
            ['2027-12-01', 'christmas'],
        ];
    }

    #[DataProvider('days')]
    public function test_home_shows_the_picture_of_the_day(string $day, string $name): void
    {
        $this->travelTo("{$day} 12:00:00");

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->where('shiori', $name));
        $this->assertPictureExists($name);
    }

    public function test_the_season_page_shows_the_season_you_look_at(): void
    {
        foreach (['WINTER' => 'new-year', 'SPRING' => 'spring', 'SUMMER' => 'summer', 'FALL' => 'autumn'] as $season => $name) {
            $this->get("/seasonal?year=2026&season={$season}")
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where('shiori', $name));
            $this->assertPictureExists($name);
        }
        $this->assertSame(ShioriPicture::EVERYDAY, ShioriPicture::forSeason('nonsense'));
    }

    private function assertPictureExists(string $name): void
    {
        foreach ([640, 1280] as $width) {
            $this->assertFileExists(public_path("shiori/{$name}-{$width}.webp"));
        }
    }
}
