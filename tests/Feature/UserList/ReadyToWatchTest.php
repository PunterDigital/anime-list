<?php

namespace Tests\Feature\UserList;

use App\Models\Anime;
use App\Models\User;
use App\Models\UserAnimeList;
use App\Services\FeatureFlagService;
use App\Services\MalExportService;
use App\Services\MalImportService;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Card 6603: "Ready to watch", for something downloaded but not started.
 */
class ReadyToWatchTest extends TestCase
{
    private function userWithFlag(): User
    {
        $user = User::factory()->create();
        app(FeatureFlagService::class)->activateForUser('ready-to-watch', $user);

        return $user;
    }

    public function test_it_can_be_added_and_set_with_the_flag(): void
    {
        $user = $this->userWithFlag();
        [$first, $second] = Anime::factory()->count(2)->create(['episodes' => 12]);

        $this->actingAs($user)
            ->postJson('/api/list', ['anime_id' => $first->id, 'status' => 'ready_to_watch'])
            ->assertCreated()
            ->assertJsonPath('status', 'ready_to_watch')
            ->assertJsonPath('started_at', null);

        $entry = UserAnimeList::factory()->for($user)->for($second)->create();
        $this->patchJson("/api/list/{$entry->id}", ['status' => 'ready_to_watch'])
            ->assertOk()
            ->assertJsonPath('status', 'ready_to_watch');

        $this->get(route('list'))->assertInertia(fn ($page) => $page->where('counts.ready_to_watch', 2));
    }

    public function test_adding_progress_keeps_the_status_until_the_last_episode(): void
    {
        $user = $this->userWithFlag();
        $anime = Anime::factory()->create(['episodes' => 12]);
        $entry = UserAnimeList::factory()->for($user)->for($anime)->create(['status' => 'ready_to_watch', 'progress' => 0]);

        $this->actingAs($user)->patchJson("/api/list/{$entry->id}", ['progress' => 1])
            ->assertOk()->assertJsonPath('status', 'ready_to_watch');
        $this->patchJson("/api/list/{$entry->id}", ['progress' => 12])
            ->assertOk()->assertJsonPath('status', 'completed');
    }

    public function test_it_is_refused_without_the_flag(): void
    {
        $user = User::factory()->create();
        $anime = Anime::factory()->create();
        $entry = UserAnimeList::factory()->for($user)->create();

        $this->actingAs($user)
            ->postJson('/api/list', ['anime_id' => $anime->id, 'status' => 'ready_to_watch'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->patchJson("/api/list/{$entry->id}", ['status' => 'ready_to_watch'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_an_entry_that_has_it_can_still_be_saved_with_the_flag_off(): void
    {
        $user = User::factory()->create();
        $entry = UserAnimeList::factory()->for($user)->create(['status' => 'ready_to_watch']);

        $this->actingAs($user)
            ->patchJson("/api/list/{$entry->id}", ['status' => 'ready_to_watch', 'notes' => 'On the tablet'])
            ->assertOk()
            ->assertJsonPath('notes', 'On the tablet');
    }

    public function test_the_public_api_sets_and_filters_by_it(): void
    {
        $user = $this->userWithFlag();
        app(FeatureFlagService::class)->activateForUser('public-api', $user);
        $anime = Anime::factory()->create();
        UserAnimeList::factory()->for($user)->create();
        Sanctum::actingAs($user, ['*']);

        $this->postJson('/api/v1/list', ['anime_id' => $anime->id, 'status' => 'ready_to_watch'])->assertCreated();
        $this->getJson('/api/v1/list?status=ready_to_watch')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.anime_id', $anime->id);
    }

    public function test_mal_gets_plan_to_watch_and_importing_that_back_keeps_it(): void
    {
        $user = User::factory()->create();
        $ready = Anime::factory()->create(['mal_id' => 101]);
        $started = Anime::factory()->create(['mal_id' => 102]);
        $planned = Anime::factory()->create(['mal_id' => 103]);
        foreach ([$ready, $started] as $anime) {
            UserAnimeList::factory()->for($user)->for($anime)->create(['status' => 'ready_to_watch', 'progress' => 0]);
        }
        UserAnimeList::factory()->for($user)->for($planned)->create(['status' => 'on_hold', 'progress' => 0]);

        $xml = app(MalExportService::class)->generate($user);
        $this->assertSame(2, substr_count($xml, '<my_status>Plan to Watch</my_status>'));

        // On MyAnimeList, 102 was started and 103 went back to the plan list.
        $import = fn (int $id, string $status) => "<anime><series_animedb_id>{$id}</series_animedb_id><series_title>T{$id}</series_title>"
            ."<my_watched_episodes>0</my_watched_episodes><my_score>0</my_score><my_status>{$status}</my_status></anime>";
        $path = tempnam(sys_get_temp_dir(), 'mal');
        file_put_contents($path, '<myanimelist>'.$import(101, 'Plan to Watch').$import(102, 'Watching').$import(103, 'Plan to Watch').'</myanimelist>');

        $service = app(MalImportService::class);
        $result = $service->processEntries($user, $service->parse($path, $user->id)['token'], overwrite: true);
        unlink($path);

        $this->assertSame(3, $result['imported']);
        $statuses = $user->animeList()->pluck('status', 'anime_id');
        $this->assertSame('ready_to_watch', $statuses[$ready->id]);
        $this->assertSame('watching', $statuses[$started->id]);
        $this->assertSame('plan_to_watch', $statuses[$planned->id]);
    }
}
