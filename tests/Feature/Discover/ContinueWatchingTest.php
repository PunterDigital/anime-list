<?php

namespace Tests\Feature\Discover;

use App\Models\Anime;
use App\Models\User;
use App\Models\UserAnimeList;
use App\Services\FeatureFlagService;
use Tests\TestCase;

/** Card 6679: home's "Continue watching" row, and what "Picked for you" says without scores. */
class ContinueWatchingTest extends TestCase
{
    private function entry(User $user, string $title, array $attributes = [], array $anime = []): UserAnimeList
    {
        return UserAnimeList::factory()->for($user)
            ->for(Anime::factory()->create(['title_english' => $title, 'episodes' => 12, ...$anime]))
            ->create(['status' => 'watching', 'progress' => 3, ...$attributes]);
    }

    public function test_it_lists_what_someone_is_watching_newest_change_first(): void
    {
        $user = User::factory()->create();
        app(FeatureFlagService::class)->activateForUser('continue-watching', $user);
        $this->entry($user, 'Older', ['updated_at' => now()->subDays(3)]);
        $this->entry($user, 'Newer', ['updated_at' => now()->subDay()]);
        $this->entry($user, 'Planned', ['status' => 'plan_to_watch']);
        $this->entry($user, 'Taken down', [], ['hidden_at' => now()]);
        $this->entry(User::factory()->create(), 'Someone else');

        $this->actingAs($user)->get('/')->assertInertia(fn ($page) => $page
            ->has('continueWatching', 2)
            ->where('continueWatching.0.anime.title_english', 'Newer')
            ->where('continueWatching.0.progress', 3)
            ->where('continueWatching.1.anime.title_english', 'Older'));
    }

    public function test_guests_empty_lists_and_accounts_without_the_flag_get_nothing(): void
    {
        $this->get('/')->assertInertia(fn ($page) => $page->missing('continueWatching'));

        $user = User::factory()->create();
        $this->entry($user, 'Watching');
        $this->actingAs($user)->get('/')->assertInertia(fn ($page) => $page->missing('continueWatching'));

        $empty = User::factory()->create();
        app(FeatureFlagService::class)->activateForUser('continue-watching', $empty);
        $this->actingAs($empty)->get('/')->assertInertia(fn ($page) => $page->missing('continueWatching'));
    }

    public function test_picks_are_only_called_tuned_with_a_score_to_tune_to(): void
    {
        $user = User::factory()->create();
        app(FeatureFlagService::class)->activateForUser('picked-for-you', $user);
        $entry = $this->entry($user, 'Unrated', ['score' => 0]);
        $this->actingAs($user)->get('/')->assertInertia(fn ($page) => $page->where('pickedForYou.tuned', false));

        $entry->update(['score' => 8]);
        $this->actingAs($user)->get('/')->assertInertia(fn ($page) => $page->where('pickedForYou.tuned', true));
    }
}
