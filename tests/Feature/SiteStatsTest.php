<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\Genre;
use App\Models\User;
use App\Models\UserAnimeList;
use App\Services\FeatureFlagService;
use App\Services\SiteStatsService;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Card 7037: /stats, totals from everyone's lists. */
class SiteStatsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        app(FeatureFlagService::class)->setGlobalStatus('site-stats', 'everyone');
    }

    private function track(Anime $anime, int $people, array $attributes = []): void
    {
        UserAnimeList::factory()->count($people)->create(['anime_id' => $anime->id, ...$attributes]);
    }

    private function stats(): array
    {
        SiteStatsService::forget();

        return app(SiteStatsService::class)->get();
    }

    public function test_the_page_is_404_without_the_flag(): void
    {
        app(FeatureFlagService::class)->setGlobalStatus('site-stats', 'nobody');

        $this->get('/stats')->assertNotFound();
        $this->get('/sitemap.xml')->assertDontSee(route('stats').'</loc>', false);
    }

    public function test_a_guest_sees_the_page_and_the_sitemap_lists_it(): void
    {
        $this->track(Anime::factory()->create(['episodes' => 12, 'duration' => 24]), 1, ['progress' => 5]);

        $this->get('/stats')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('SiteStatsPage')
            ->where('totals.minutes', 120)
            ->where('totals.episodes', 5));
        $this->get('/sitemap.xml')->assertSee(route('stats').'</loc>', false);
    }

    public function test_an_empty_site_has_only_zeros(): void
    {
        $stats = $this->stats();

        $this->assertSame(
            ['minutes' => 0, 'episodes' => 0, 'entries' => 0, 'anime' => 0, 'completed' => 0, 'average_score' => null, 'scores' => 0],
            $stats['totals'],
        );
        $this->assertSame([], $stats['top_anime']);
        $this->assertSame([], $stats['top_genres']);
    }

    public function test_totals_add_up_over_every_list(): void
    {
        $user = User::factory()->create();
        $series = Anime::factory()->create(['episodes' => 12, 'duration' => 24]);
        $film = Anime::factory()->create(['episodes' => 1, 'duration' => 100]);
        $unknownLength = Anime::factory()->create(['episodes' => null, 'duration' => null]);

        // Over the total: counts as 12 (card 6677).
        UserAnimeList::factory()->completed()->create(['user_id' => $user->id, 'anime_id' => $series->id, 'progress' => 99, 'score' => 9]);
        UserAnimeList::factory()->completed()->create(['user_id' => $user->id, 'anime_id' => $film->id, 'progress' => 1, 'score' => 6]);
        UserAnimeList::factory()->watching()->private()->create(['anime_id' => $series->id, 'progress' => 2, 'score' => 0]);
        UserAnimeList::factory()->watching()->create(['anime_id' => $unknownLength->id, 'progress' => 30]);

        $stats = $this->stats();

        $this->assertSame([
            'minutes' => 14 * 24 + 100,
            'episodes' => 12 + 1 + 2 + 30,
            'entries' => 4,
            'anime' => 3,
            'completed' => 2,
            'average_score' => 7.5,
            'scores' => 2,
        ], $stats['totals']);
        $this->assertSame(UserAnimeList::STATUSES, array_keys($stats['statuses']));
        $this->assertSame(2, $stats['statuses']['watching']);
        $this->assertSame(0, $stats['statuses']['dropped']);
        $this->assertSame([1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0, 6 => 1, 7 => 0, 8 => 0, 9 => 1, 10 => 0], $stats['scores']);
    }

    public function test_closed_accounts_and_removed_entries_do_not_count(): void
    {
        $anime = Anime::factory()->create(['episodes' => 12, 'duration' => 24]);
        $this->track($anime, 3, ['progress' => 1]);
        UserAnimeList::query()->first()->delete();
        UserAnimeList::query()->first()->user->delete();

        $stats = $this->stats();

        $this->assertSame(1, $stats['totals']['entries']);
        $this->assertSame(24, $stats['totals']['minutes']);
        $this->assertSame([], $stats['top_anime']);
    }

    public function test_an_anime_or_genre_is_named_from_three_people_on(): void
    {
        $known = Anime::factory()->create();
        $known->genres()->attach(Genre::factory()->create(['name' => 'Known Genre']));
        $popular = Anime::factory()->create();
        $rare = Anime::factory()->create();
        $rare->genres()->attach(Genre::factory()->create(['name' => 'Rare Genre']));
        $this->track($known, 3);
        $this->track($popular, 4);
        $this->track($rare, 2);

        $stats = $this->stats();

        $this->assertSame([$popular->id, $known->id], array_column($stats['top_anime'], 'id'));
        $this->assertSame([4, 3], array_column($stats['top_anime'], 'people'));
        $this->assertSame([['name' => 'Known Genre', 'entries' => 3]], $stats['top_genres']);
        $this->assertSame(9, $stats['totals']['entries']);
    }

    public function test_adult_nsfw_and_hidden_titles_are_never_named(): void
    {
        foreach ([['is_adult' => true], ['nsfw_at' => now()], ['hidden_at' => now()]] as $i => $attributes) {
            $anime = Anime::factory()->create();
            $anime->forceFill($attributes)->save();
            $anime->genres()->attach(Genre::factory()->create(['name' => "Genre {$i}"]));
            $this->track($anime, 3);
        }

        $stats = $this->stats();

        $this->assertSame(9, $stats['totals']['entries']);
        $this->assertSame([], $stats['top_anime']);
        $this->assertSame([], $stats['top_genres']);
    }

    public function test_the_number_of_anime_is_every_title_people_can_open(): void
    {
        Anime::factory()->count(2)->create();
        Anime::factory()->create()->forceFill(['nsfw_at' => now()])->save();
        Anime::factory()->create()->forceFill(['is_adult' => true])->save();
        Anime::factory()->create()->forceFill(['hidden_at' => now()])->save();

        $this->assertSame(3, $this->stats()['totals']['anime']);
    }

    public function test_the_numbers_are_cached(): void
    {
        $this->assertSame(0, $this->stats()['totals']['entries']);
        $this->track(Anime::factory()->create(), 1);

        $this->assertSame(0, app(SiteStatsService::class)->get()['totals']['entries']);
        $this->assertSame(1, $this->stats()['totals']['entries']);
    }
}
