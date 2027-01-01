<?php

namespace Tests\Feature\Playlists;

use App\Models\Anime;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Models\User;
use App\Services\FeatureFlagService;
use Tests\TestCase;

class PlaylistCrudTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Turn on the playlists feature globally for these tests.
        app(FeatureFlagService::class)->setGlobalStatus('playlists', 'everyone');
    }

    public function test_user_can_create_a_playlist(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/playlists', [
            'title' => 'My Shounen Picks',
            'description' => 'Only the best',
            'is_public' => true,
        ]);

        $response->assertCreated()
            ->assertJsonPath('playlist.title', 'My Shounen Picks')
            ->assertJsonPath('playlist.is_public', true);

        $this->assertDatabaseHas('playlists', [
            'user_id' => $user->id,
            'title' => 'My Shounen Picks',
            'is_public' => true,
        ]);
    }

    public function test_creating_a_playlist_requires_a_title(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/playlists', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('title');
    }

    public function test_user_can_update_their_own_playlist(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for($user)->create();

        $this->actingAs($user)->patchJson("/api/playlists/{$playlist->id}", [
            'title' => 'Updated Title',
        ])->assertOk();

        $this->assertDatabaseHas('playlists', [
            'id' => $playlist->id,
            'title' => 'Updated Title',
        ]);
    }

    public function test_user_cannot_update_another_users_playlist(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $playlist = Playlist::factory()->for($alice)->create();

        // update() uses implicit route-model binding with authorize rule;
        // Non-owners typically can't even reach it via Pennant scoping, so expect an auth failure.
        $response = $this->actingAs($bob)->patchJson("/api/playlists/{$playlist->id}", [
            'title' => 'Hacked',
        ]);

        // Behavior: UpdatePlaylistRequest->authorize() returns false for non-owner, yielding 403.
        $response->assertForbidden();
    }

    public function test_user_can_delete_their_playlist(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for($user)->create();

        $this->actingAs($user)->deleteJson("/api/playlists/{$playlist->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('playlists', ['id' => $playlist->id]);
    }

    public function test_user_can_add_an_item_to_their_playlist(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for($user)->create();
        $anime = Anime::factory()->create();

        $this->actingAs($user)->postJson("/api/playlists/{$playlist->id}/items", [
            'anime_id' => $anime->id,
        ])->assertCreated();

        $this->assertDatabaseHas('playlist_items', [
            'playlist_id' => $playlist->id,
            'anime_id' => $anime->id,
            'position' => 1,
        ]);
    }

    public function test_adding_an_item_assigns_the_next_position(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for($user)->create();
        PlaylistItem::factory()->for($playlist)->create(['position' => 1]);
        PlaylistItem::factory()->for($playlist)->create(['position' => 2]);
        $newAnime = Anime::factory()->create();

        $response = $this->actingAs($user)->postJson("/api/playlists/{$playlist->id}/items", [
            'anime_id' => $newAnime->id,
        ]);

        $response->assertCreated()->assertJsonPath('position', 3);
    }

    public function test_a_shared_link_still_works_after_a_rename(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for($user)->public()->create(['title' => 'Old name']);

        $this->actingAs($user)->patchJson("/api/playlists/{$playlist->id}", ['title' => 'New name'])->assertOk();

        $this->get('/playlist/old-name')->assertOk();
    }

    public function test_an_item_can_be_put_back_in_its_place(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for($user)->create();
        // The second of three was removed, which leaves a gap.
        $first = PlaylistItem::factory()->for($playlist)->create(['position' => 1]);
        $third = PlaylistItem::factory()->for($playlist)->create(['position' => 3]);
        $anime = Anime::factory()->create();

        $this->actingAs($user)->postJson("/api/playlists/{$playlist->id}/items", [
            'anime_id' => $anime->id,
            'note' => 'After episode 12',
            'is_optional' => true,
            'position' => 2,
        ])->assertCreated()
            ->assertJsonPath('position', 2)
            ->assertJsonPath('note', 'After episode 12')
            ->assertJsonPath('is_optional', true);

        $this->assertSame(
            [$first->anime_id, $anime->id, $third->anime_id],
            $playlist->items()->pluck('anime_id')->all(),
        );
        $this->assertSame([1, 2, 3], $playlist->items()->pluck('position')->all());
    }

    public function test_user_can_reorder_items_in_their_playlist(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for($user)->create();
        $items = PlaylistItem::factory()->for($playlist)->count(3)->sequence(
            ['position' => 1],
            ['position' => 2],
            ['position' => 3],
        )->create();

        $reversed = $items->pluck('id')->reverse()->values()->all();

        $this->actingAs($user)->patchJson("/api/playlists/{$playlist->id}/reorder", [
            'item_ids' => $reversed,
        ])->assertNoContent();

        $this->assertDatabaseHas('playlist_items', ['id' => $reversed[0], 'position' => 1]);
        $this->assertDatabaseHas('playlist_items', ['id' => $reversed[2], 'position' => 3]);
    }

    public function test_public_playlist_is_viewable_by_anyone(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for($owner)->public()->create();

        $this->get("/playlist/{$playlist->slug}")->assertOk();
    }

    public function test_private_playlist_is_forbidden_to_non_owners(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $playlist = Playlist::factory()->for($owner)->create(['is_public' => false]);

        $this->actingAs($other)->get("/playlist/{$playlist->slug}")->assertForbidden();
    }

    /** Card 7112. */
    public function test_an_account_and_a_playlist_can_be_full(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for($user)->create();
        Playlist::insert(array_map(fn (int $n) => ['user_id' => $user->id, 'title' => "P {$n}", 'slug' => "p-{$n}", 'is_public' => false], range(2, Playlist::MAX_PER_USER)));
        $this->actingAs($user);

        $this->postJson('/api/playlists', ['title' => 'One too many'])->assertJsonValidationErrors(['title' => 'Delete one to make room']);
        Playlist::where('slug', 'p-2')->firstOrFail()->delete();
        $this->postJson('/api/playlists', ['title' => 'Fits now'])->assertCreated();

        // A fixed id: the factory's random one can be above 900000, and then it counts as one of those below.
        $anime = Anime::factory()->create(['anilist_id' => 1]);
        Anime::insert(array_map(fn (int $n) => ['anilist_id' => 900000 + $n, 'title_romaji' => "A {$n}", 'slug' => "a-{$n}"], range(1, Playlist::MAX_ITEMS)));
        $ids = Anime::where('anilist_id', '>', 900000)->pluck('id');
        $playlist->items()->insert($ids->map(fn (int $id, int $i) => ['playlist_id' => $playlist->id, 'anime_id' => $id, 'position' => $i + 1])->all());

        $this->postJson("/api/playlists/{$playlist->id}/items", ['anime_id' => $anime->id])->assertJsonValidationErrors(['anime_id' => 'the most it can hold']);
    }

    public function test_the_overview_has_pages_and_reads_only_the_covers_it_shows(): void
    {
        $user = User::factory()->create();
        Playlist::factory()->for($user)->count(25)->create(['created_at' => now()->subDay()]);
        $newest = Playlist::factory()->for($user)->create();
        foreach (range(1, 5) as $position) {
            $newest->items()->create(['anime_id' => Anime::factory()->create(['cover_image_medium' => "https://img.test/{$position}.jpg"])->id, 'position' => $position]);
        }
        $this->actingAs($user);

        $this->get('/playlists')->assertInertia(fn ($page) => $page
            ->has('playlists.data', 24)
            ->where('playlists.data.0.item_count', 5)
            ->where('playlists.data.0.cover_images', ['https://img.test/1.jpg', 'https://img.test/2.jpg', 'https://img.test/3.jpg'])
            ->where('playlists.meta.total', 26));
        $this->get('/playlists?page=2')->assertInertia(fn ($page) => $page->has('playlists.data', 2));
        $this->get('/playlists?page=3')->assertRedirect(url('/playlists?page=2'));
    }
}
