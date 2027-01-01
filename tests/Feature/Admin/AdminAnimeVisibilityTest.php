<?php

namespace Tests\Feature\Admin;

use App\Models\AiringSchedule;
use App\Models\Anime;
use App\Models\Genre;
use App\Services\FeatureFlagService;
use App\Services\SeasonService;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AdminAnimeVisibilityTest extends TestCase
{
    public function test_admin_can_hide_a_page_with_a_reason(): void
    {
        $this->actingAsAdmin();
        $anime = Anime::factory()->create();

        $this->patch("/admin/anime/{$anime->id}/visibility", [
            'shown' => false,
            'hidden_reason' => 'DMCA takedown request',
        ])->assertRedirect(route('admin.anime.edit', $anime));

        $anime->refresh();
        $this->assertTrue($anime->isHidden());
        $this->assertSame('DMCA takedown request', $anime->hidden_reason);
    }

    public function test_hiding_a_page_needs_a_reason(): void
    {
        $this->actingAsAdmin();
        $anime = Anime::factory()->create();

        $this->patch("/admin/anime/{$anime->id}/visibility", ['shown' => false])
            ->assertSessionHasErrors('hidden_reason');

        $this->assertFalse($anime->fresh()->isHidden());
    }

    public function test_admin_can_show_a_hidden_page_again(): void
    {
        $this->actingAsAdmin();
        $anime = Anime::factory()->create(['hidden_at' => now(), 'hidden_reason' => 'Takedown']);

        $this->patch("/admin/anime/{$anime->id}/visibility", ['shown' => true])->assertRedirect();

        $anime->refresh();
        $this->assertFalse($anime->isHidden());
        $this->assertNull($anime->hidden_reason);
    }

    public function test_hidden_page_returns_451(): void
    {
        $anime = Anime::factory()->create(['hidden_at' => now(), 'hidden_reason' => 'Takedown']);

        $this->get("/anime/{$anime->slug}")->assertStatus(451);
    }

    public function test_hidden_anime_is_left_out_of_the_visible_scope(): void
    {
        $shown = Anime::factory()->create();
        Anime::factory()->create(['hidden_at' => now()]);

        $this->assertSame([$shown->id], Anime::query()->visible()->pluck('id')->all());
    }

    /**
     * Card 8851: every public page without a parameter is opened, so a new list is checked too. No stored
     * answer may still name the title, except the ones that are filtered again on every view.
     */
    #[TestWith(['visibility', ['shown' => false, 'hidden_reason' => 'Takedown']])]
    #[TestWith(['nsfw', ['nsfw' => true]])]
    public function test_a_hidden_title_leaves_every_stored_list(string $action, array $change): void
    {
        foreach (['one-front-page', 'site-stats', 'company-pages', 'blog'] as $flag) {
            app(FeatureFlagService::class)->setGlobalStatus($flag, 'everyone');
        }
        $season = app(SeasonService::class)->currentSeason();
        $anime = Anime::factory()->create([
            'title_english' => 'Takedown Show', 'title_romaji' => 'Takedown Show', 'slug' => 'takedown-show',
            'format' => 'TV', 'status' => 'RELEASING', 'episodes' => 12, 'is_adult' => false,
            'season' => $season['season'], 'season_year' => $season['year'],
            'average_score' => 90, 'bayesian_score' => 9000, 'popularity' => 15000, 'trending' => 50,
            'synopsis' => str_repeat('A long enough story about a show. ', 30),
        ]);
        $anime->genres()->attach(Genre::firstOrCreate(['name' => config('moods')[array_key_first(config('moods'))]['genres_any'][0]]));
        AiringSchedule::create(['anime_id' => $anime->id, 'anilist_airing_id' => 1, 'episode' => 3, 'airs_at' => now()->subHour()]);

        $stored = [];
        Event::listen(KeyWritten::class, function (KeyWritten $event) use (&$stored): void {
            $stored[$event->key] = true;
        });
        $naming = function () use (&$stored): array {
            return array_values(array_filter(
                array_keys($stored),
                fn (string $key) => str_contains(serialize(Cache::get($key)), 'takedown-show'),
            ));
        };

        foreach ($this->publicPages() as $uri) {
            $this->get($uri);
        }
        // The flag sends /welcome to the front page; without it that page has a list of its own.
        app(FeatureFlagService::class)->setGlobalStatus('one-front-page', 'nobody');
        app(FeatureFlagService::class)->setGlobalStatus('landing-page', 'everyone');
        $this->get('/welcome')->assertOk();
        foreach (array_keys(config('moods')) as $mood) {
            $this->getJson("/api/discover/mood/{$mood}")->assertOk();
        }

        $before = $naming();
        foreach (['trending', 'recently_updated', 'hidden_gems', 'mood', 'top:v2:rated', 'top:v2:popular', 'seasonal', 'featured_anime', 'sitemap'] as $list) {
            $this->assertNotEmpty(array_filter($before, fn (string $key) => str_contains($key, $list)), "{$list} never had the title");
        }

        $this->actingAsAdmin();
        $this->patch("/admin/anime/{$anime->id}/{$action}", $change)->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame([], $naming());

        auth()->logout();
        $this->get('/')->assertOk()->assertDontSee('takedown-show');
    }

    /** @return list<string> */
    private function publicPages(): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => in_array('GET', $route->methods(), true) && ! str_contains($route->uri(), '{'))
            ->reject(fn ($route) => Str::startsWith($route->uri(), ['admin', 'horizon', 'oauth', '.well-known', 'api/v1']))
            ->map(fn ($route) => '/'.ltrim($route->uri(), '/'))
            ->unique()->values()->all();
    }
}
