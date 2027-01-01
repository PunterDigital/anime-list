<?php

namespace Tests\Feature\Discover;

use App\Jobs\ComputeUserRecommendations;
use App\Models\Anime;
use App\Models\Genre;
use App\Models\User;
use App\Models\UserAnimeList;
use App\Models\UserAnimeRecommendation;
use App\Services\AccountDataExportService;
use App\Services\DiscoverService;
use App\Services\FeatureFlagService;
use App\Services\Recommendations\RecommendationEngine;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class PickedForYouTest extends TestCase
{
    public function test_picked_for_you_is_null_when_feature_flag_is_off(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('DiscoverPage')
                ->where('pickedForYou', null)
            );
    }

    public function test_picked_for_you_surfaces_precomputed_recommendations_when_present(): void
    {
        $user = User::factory()->create();
        app(FeatureFlagService::class)->activateForUser('picked-for-you', $user);

        $target = Anime::factory()->create([
            'title_english' => 'Precomputed Pick',
            'is_adult' => false,
        ]);

        UserAnimeRecommendation::create([
            'user_id' => $user->id,
            'anime_id' => $target->id,
            'score' => 4.2,
            'strategy' => 'hybrid',
            'rank' => 1,
            'computed_at' => now(),
        ]);

        $this->actingAs($user)
            ->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('DiscoverPage')
                ->where('pickedForYou.source', 'precomputed')
                ->has('pickedForYou.items', 1)
                ->where('pickedForYou.items.0.title_english', 'Precomputed Pick'),
            );
    }

    public function test_picked_for_you_falls_back_to_live_compute_when_table_is_empty(): void
    {
        $user = User::factory()->create();
        app(FeatureFlagService::class)->activateForUser('picked-for-you', $user);

        $action = Genre::factory()->create(['name' => 'Action']);

        // Six rated entries push user past cold-start threshold.
        for ($i = 0; $i < 6; $i++) {
            $seed = Anime::factory()->create();
            $seed->genres()->attach($action);
            UserAnimeList::factory()->completed()->create([
                'user_id' => $user->id,
                'anime_id' => $seed->id,
                'score' => 9,
            ]);
        }

        $candidate = Anime::factory()->create([
            'title_english' => 'Live Match',
            'is_adult' => false,
        ]);
        $candidate->genres()->attach($action);

        $this->actingAs($user)
            ->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('DiscoverPage')
                ->where('pickedForYou.source', 'live')
                ->has('pickedForYou.items')
            );
    }

    /** Card 7141. */
    public function test_the_live_picks_are_worked_out_once_an_hour_and_hidden_titles_still_go(): void
    {
        $user = User::factory()->create();
        $titles = Anime::factory()->count(3)->create(['status' => 'FINISHED', 'is_adult' => false]);
        $order = [$titles[2], $titles[0], $titles[1]];

        $engine = Mockery::mock(RecommendationEngine::class);
        $engine->shouldReceive('recommendFor')->twice()->andReturn(new Collection($order));
        $this->app->instance(RecommendationEngine::class, $engine);
        $ids = fn () => array_column(app(DiscoverService::class)->pickedForYou($user)['items'], 'id');

        $this->assertSame([$order[0]->id, $order[1]->id, $order[2]->id], $ids());

        $order[1]->forceFill(['hidden_at' => now()])->save();
        $this->assertSame([$order[0]->id, $order[2]->id], $ids());

        $this->travel(61)->minutes();
        $ids();
    }

    public function test_picks_are_only_worked_out_for_who_sees_them_and_old_ones_go(): void
    {
        Queue::fake();
        [$with, $without, $quiet] = User::factory()->count(3)->create();
        app(FeatureFlagService::class)->activateForUser('picked-for-you', $with);
        app(FeatureFlagService::class)->activateForUser('picked-for-you', $quiet);
        UserAnimeList::factory()->for($with)->create();
        UserAnimeList::factory()->for($without)->create();
        $row = fn (User $user, int $days) => UserAnimeRecommendation::create([
            'user_id' => $user->id, 'anime_id' => Anime::factory()->create()->id, 'score' => 1, 'strategy' => 'hybrid', 'rank' => 1, 'computed_at' => now()->subDays($days),
        ]);
        $row($quiet, 31);
        $kept = $row($with, 1);

        $this->artisan('recommendations:precompute')->assertSuccessful();

        Queue::assertPushed(ComputeUserRecommendations::class, 1);
        Queue::assertPushed(ComputeUserRecommendations::class, fn ($job) => $job->userId === $with->id);
        $this->assertSame([$kept->id], UserAnimeRecommendation::pluck('id')->all());
    }

    public function test_the_data_export_has_the_picks(): void
    {
        $user = User::factory()->create();
        $anime = Anime::factory()->create(['title_english' => 'A pick']);
        UserAnimeRecommendation::create(['user_id' => $user->id, 'anime_id' => $anime->id, 'score' => 1, 'strategy' => 'hybrid', 'rank' => 1, 'computed_at' => now()]);

        $picks = app(AccountDataExportService::class)->forUser($user)['recommendations'];

        $this->assertCount(1, $picks);
        $this->assertSame(['A pick', 1], [$picks[0]['title'], $picks[0]['rank']]);
    }
}
