<?php

namespace Tests\Feature\UserList;

use App\Models\Anime;
use App\Models\User;
use App\Models\UserAnimeList;
use App\Services\FeatureFlagService;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Cards 6668 (statuses), 6677 (episode numbers and dates) and 6673 (undo). */
class ListRulesTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function entry(array $attributes = [], ?int $episodes = 12): UserAnimeList
    {
        return UserAnimeList::factory()->for($this->user)
            ->for(Anime::factory()->create(['episodes' => $episodes]))
            ->create($attributes);
    }

    private function save(UserAnimeList $entry, array $data): UserAnimeList
    {
        $this->patchJson("/api/list/{$entry->id}", $data)->assertOk();

        return $entry->fresh();
    }

    public function test_a_finished_title_can_go_to_any_status_and_keeps_its_progress(): void
    {
        foreach (['watching', 'on_hold', 'dropped', 'plan_to_watch'] as $status) {
            $entry = $this->entry(['status' => 'completed', 'progress' => 12]);

            $saved = $this->save($entry, ['status' => $status]);

            $this->assertSame($status, $saved->status);
            $this->assertSame(12, $saved->progress);
            $this->assertNull($saved->started_at, "a start date was made up for {$status}");

            // The dialog sends every field; saving it again changes nothing either.
            $saved = $this->save($entry, ['status' => $status, 'progress' => 12, 'started_at' => null, 'score' => 7]);
            $this->assertSame([$status, 12, null, 7], [$saved->status, $saved->progress, $saved->started_at, $saved->score]);
        }
    }

    public function test_the_last_episode_completes_a_title_but_not_against_a_picked_status(): void
    {
        $saved = $this->save($this->entry(['status' => 'watching', 'progress' => 11]), ['progress' => 12]);
        $this->assertSame('completed', $saved->status);
        $this->assertNotNull($saved->completed_at);

        // The dialog sends the unchanged status along.
        $saved = $this->save($this->entry(['status' => 'on_hold', 'progress' => 11]), ['status' => 'on_hold', 'progress' => 12]);
        $this->assertSame('completed', $saved->status);

        $saved = $this->save($this->entry(['status' => 'watching', 'progress' => 11]), ['status' => 'on_hold', 'progress' => 12]);
        $this->assertSame('on_hold', $saved->status);
        $this->assertNull($saved->completed_at);
    }

    public function test_the_first_episode_starts_a_planned_title(): void
    {
        foreach (['plan_to_watch', 'ready_to_watch'] as $status) {
            $saved = $this->save($this->entry(['status' => $status]), ['progress' => 1]);
            $this->assertSame('watching', $saved->status);
            $this->assertTrue($saved->started_at->isToday());
        }

        // One episode is all there is.
        $this->assertSame('completed', $this->save($this->entry(['status' => 'plan_to_watch'], 1), ['progress' => 1])->status);
        // Counting down, or a status in the same save, moves nothing.
        $this->assertSame('plan_to_watch', $this->save($this->entry(['status' => 'plan_to_watch', 'progress' => 3]), ['progress' => 2])->status);
        $this->assertSame('plan_to_watch', $this->save($this->entry(['status' => 'plan_to_watch']), ['status' => 'plan_to_watch', 'progress' => 2])->status);
        $this->assertSame('on_hold', $this->save($this->entry(['status' => 'on_hold', 'progress' => 3]), ['progress' => 4])->status);
    }

    public function test_the_extension_gets_the_same_rules(): void
    {
        app(FeatureFlagService::class)->activateForUser('public-api', $this->user);
        Sanctum::actingAs($this->user, ['*']);
        $planned = $this->entry(['status' => 'plan_to_watch']);
        $this->patchJson("/api/v1/list/{$planned->id}", ['progress' => 1])->assertOk()->assertJsonPath('status', 'watching');
        $this->patchJson("/api/v1/list/{$planned->id}", ['progress' => 12])->assertOk()->assertJsonPath('status', 'completed');
        $this->patchJson("/api/v1/list/{$planned->id}", ['status' => 'watching'])->assertOk()->assertJsonPath('status', 'watching');
        $this->patchJson("/api/v1/list/{$planned->id}", ['progress' => 13])->assertJsonValidationErrors('progress');

        $anime = Anime::factory()->create(['episodes' => 12]);
        $this->postJson('/api/v1/list', ['anime_id' => $anime->id, 'status' => 'completed', 'progress' => 999])
            ->assertJsonValidationErrors(['progress' => 'This anime has 12 episodes.']);
    }

    public function test_adding_has_the_same_episode_limit_as_editing(): void
    {
        $anime = Anime::factory()->create(['episodes' => 12]);
        $add = fn (array $data) => $this->postJson('/api/list', ['anime_id' => $anime->id, 'status' => 'completed', ...$data]);

        $add(['progress' => 999])->assertJsonValidationErrors(['progress' => 'This anime has 12 episodes.']);
        $add(['progress' => -1])->assertJsonValidationErrors(['progress' => "Episodes can't be less than 0."]);
        $this->assertSame(0, UserAnimeList::count());
        $add(['status' => 'watching', 'progress' => ''])->assertCreated()->assertJsonPath('progress', 0);

        $unknown = Anime::factory()->create(['episodes' => null]);
        $this->postJson('/api/list', ['anime_id' => $unknown->id, 'status' => 'watching', 'progress' => 10000])
            ->assertJsonValidationErrors(['progress' => 'Enter 9999 episodes or fewer.']);
        $this->postJson('/api/list', ['anime_id' => $unknown->id, 'status' => 'watching', 'progress' => 1200])->assertCreated();
        $this->postJson('/api/list', ['anime_id' => 'x', 'status' => 'watching', 'progress' => 1])->assertJsonValidationErrors('anime_id');
    }

    public function test_an_empty_episode_box_means_none(): void
    {
        $this->assertSame(0, $this->save($this->entry(['status' => 'watching', 'progress' => 5]), ['progress' => ''])->progress);
        $this->assertSame(0, $this->save($this->entry(['status' => 'watching', 'progress' => 5]), ['progress' => null])->progress);
    }

    public function test_the_finish_date_cannot_be_before_the_start_date(): void
    {
        $message = ['completed_at' => "The finish date can't be before the start date."];
        $anime = Anime::factory()->create(['episodes' => 12]);
        $this->postJson('/api/list', ['anime_id' => $anime->id, 'status' => 'completed', 'started_at' => '2026-05-02', 'completed_at' => '2026-05-01'])
            ->assertJsonValidationErrors($message);

        $entry = $this->entry(['status' => 'completed', 'progress' => 12, 'started_at' => '2026-05-02']);
        $this->patchJson("/api/list/{$entry->id}", ['completed_at' => '2026-05-01'])->assertJsonValidationErrors($message);
        $this->save($entry, ['completed_at' => '2026-05-02']);
        // An older entry with the dates the wrong way round can still get a score.
        $entry->forceFill(['completed_at' => '2026-05-01'])->save();
        $this->save($entry, ['score' => 8]);
    }

    public function test_numbers_over_the_total_are_shown_and_counted_capped(): void
    {
        $entry = $this->entry(['status' => 'completed', 'progress' => 999]);
        $this->entry(['status' => 'watching', 'progress' => 40], null);

        $this->get(route('list'))->assertInertia(fn ($page) => $page
            ->where('entries', fn ($entries) => collect($entries)->pluck('progress')->sort()->values()->all() === [12, 40]));
        $this->get(route('anime.show', $entry->anime))->assertInertia(fn ($page) => $page
            ->where('list_entry.progress', 12)->missing('list_entry.anime'));
        $this->get(route('profile.show', $this->user))->assertInertia(fn ($page) => $page->where('episodes_watched', 52));
        $this->assertSame(999, $entry->fresh()->progress);
    }

    public function test_undo_brings_back_every_field(): void
    {
        $fields = [
            'status' => 'on_hold', 'score' => 9, 'progress' => 7, 'rewatch_count' => 2, 'started_at' => '2026-01-02',
            'completed_at' => '2026-02-03', 'notes' => 'Stopped at the beach episode', 'tags' => ['summer'], 'is_private' => true, 'is_rewatching' => true,
        ];
        $entry = $this->entry($fields);
        $this->deleteJson("/api/list/{$entry->id}")->assertNoContent();

        $back = $this->postJson("/api/list/{$entry->id}/restore")->assertOk();
        foreach ($fields as $field => $value) {
            $back->assertJsonPath($field, $value);
        }
        $back->assertJsonPath('anime.id', $entry->anime_id);
        $this->assertFalse($entry->fresh()->trashed());

        // A second press, or an entry added again meanwhile: nothing changes.
        $this->postJson("/api/list/{$entry->id}/restore")->assertOk()->assertJsonPath('score', 9);
    }

    public function test_only_the_owner_can_undo(): void
    {
        $entry = UserAnimeList::factory()->create();
        $entry->delete();

        $this->postJson("/api/list/{$entry->id}/restore")->assertForbidden();
        auth()->logout();
        $this->postJson("/api/list/{$entry->id}/restore")->assertUnauthorized();
        $this->assertTrue($entry->fresh()->trashed());
    }
}
