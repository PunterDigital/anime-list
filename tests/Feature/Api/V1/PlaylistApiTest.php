<?php

namespace Tests\Feature\Api\V1;

use App\Models\Anime;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Tests\TestCase;

/** Playlists in the public API (card 7057). */
class PlaylistApiTest extends TestCase
{
    private User $user;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('scout.driver', 'null');

        $this->user = User::factory()->create();
        Feature::for($this->user)->activate('public-api');
        Feature::for($this->user)->activate('playlists');
        $this->token = $this->user->createToken('test')->plainTextToken;
    }

    /** @param  array<string, mixed>  $data */
    private function api(string $method, string $path, array $data = []): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$this->token}")->json($method, "/api/v1/playlists{$path}", $data);
    }

    private function strangers(bool $public): Playlist
    {
        $owner = User::factory()->create();
        Feature::for($owner)->activate('playlists');

        return Playlist::factory()->for($owner)->create(['is_public' => $public]);
    }

    public function test_you_get_only_your_own_playlists_in_pages(): void
    {
        $this->strangers(public: true);
        Playlist::factory()->count(3)->for($this->user)->create();
        $newest = Playlist::factory()->for($this->user)->create(['title' => 'Newest']);
        PlaylistItem::factory()->for($newest)->create();

        $this->api('GET', '?per_page=3')->assertOk()
            ->assertJsonPath('total', 4)
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('data.0.title', 'Newest')
            ->assertJsonPath('data.0.item_count', 1);
    }

    public function test_make_rename_and_delete_one(): void
    {
        $made = $this->api('POST', '', ['title' => 'Cosy evenings'])->assertCreated()
            ->assertJsonPath('slug', 'cosy-evenings')
            ->assertJsonPath('is_public', false)
            ->assertJsonPath('items', []);
        $id = $made->json('id');

        $this->api('PATCH', "/{$id}", ['title' => 'Rainy evenings', 'is_public' => true])->assertOk()
            ->assertJsonPath('title', 'Rainy evenings')
            ->assertJsonPath('is_public', true)
            ->assertJsonPath('slug', 'cosy-evenings');

        $this->api('DELETE', "/{$id}")->assertNoContent();
        $this->api('GET', '/cosy-evenings')->assertNotFound();

        $this->api('POST', '', ['title' => str_repeat('a', 256)])->assertUnprocessable()->assertJsonValidationErrors('title');
    }

    public function test_add_change_reorder_and_remove_titles(): void
    {
        $playlist = Playlist::factory()->for($this->user)->create();
        [$first, $second] = Anime::factory()->count(2)->create();

        $a = $this->api('POST', "/{$playlist->id}/items", ['anime_id' => $first->id])->assertCreated()->assertJsonPath('position', 1)->json('id');
        $b = $this->api('POST', "/{$playlist->id}/items", ['anime_id' => $second->id, 'position' => 1])->assertCreated()->assertJsonPath('position', 1)->json('id');

        $order = fn (): array => array_column($this->api('GET', "/{$playlist->slug}")->assertOk()->json('items'), 'id');
        $this->assertSame([$b, $a], $order());

        $this->api('PATCH', "/{$playlist->id}/reorder", ['item_ids' => [$a, $b]])->assertNoContent();
        $this->assertSame([$a, $b], $order());
        $this->api('PATCH', "/{$playlist->id}/reorder", ['item_ids' => [$a]])->assertUnprocessable();

        $this->api('PATCH', "/{$playlist->id}/items/{$a}", ['note' => 'Start here'])->assertOk()->assertJsonPath('note', 'Start here');

        $this->api('DELETE', "/{$playlist->id}/items/{$a}")->assertNoContent();
        $this->assertSame([$b], $order());
    }

    public function test_a_title_goes_in_once(): void
    {
        $playlist = Playlist::factory()->for($this->user)->create();
        $anime = Anime::factory()->create();
        PlaylistItem::factory()->for($playlist)->create(['anime_id' => $anime->id]);

        $this->api('POST', "/{$playlist->id}/items", ['anime_id' => $anime->id])
            ->assertUnprocessable()
            ->assertJsonPath('errors.anime_id.0', 'This anime is already in the playlist.');

        // In another playlist it can.
        $other = Playlist::factory()->for($this->user)->create();
        $this->api('POST', "/{$other->id}/items", ['anime_id' => $anime->id])->assertCreated();
    }

    public function test_somebody_elses_playlist_can_only_be_read_and_only_when_public(): void
    {
        foreach ([true, false] as $public) {
            $playlist = $this->strangers($public);
            $item = PlaylistItem::factory()->for($playlist)->create();
            $anime = Anime::factory()->create();

            $public
                ? $this->api('GET', "/{$playlist->slug}")->assertOk()->assertJsonPath('items.0.id', $item->id)
                : $this->api('GET', "/{$playlist->slug}")->assertForbidden()->assertJsonMissing(['title' => $playlist->title]);

            $this->api('PATCH', "/{$playlist->id}", ['title' => 'Mine now'])->assertForbidden();
            $this->api('DELETE', "/{$playlist->id}")->assertForbidden();
            $this->api('POST', "/{$playlist->id}/items", ['anime_id' => $anime->id])->assertForbidden();
            $this->api('PATCH', "/{$playlist->id}/items/{$item->id}", ['note' => 'x'])->assertForbidden();
            $this->api('DELETE', "/{$playlist->id}/items/{$item->id}")->assertForbidden();
            $this->api('PATCH', "/{$playlist->id}/reorder", ['item_ids' => [$item->id]])->assertForbidden();

            // Nor through a playlist of your own.
            $own = Playlist::factory()->for($this->user)->create();
            $this->api('PATCH', "/{$own->id}/items/{$item->id}", ['note' => 'x'])->assertNotFound();
            $this->api('DELETE', "/{$own->id}/items/{$item->id}")->assertNotFound();

            $this->assertSame($playlist->title, $playlist->refresh()->title);
            $this->assertNull($item->refresh()->note);
            $this->assertSame(1, $playlist->items()->count());
        }
    }

    public function test_it_needs_a_token_and_the_playlists_flag(): void
    {
        $this->getJson('/api/v1/playlists')->assertUnauthorized();
        $this->postJson('/api/v1/playlists', ['title' => 'No'])->assertUnauthorized();

        $public = $this->strangers(public: true);
        Feature::for($public->user)->deactivate('playlists');
        $this->api('GET', "/{$public->slug}")->assertNotFound();

        Feature::for($this->user)->deactivate('playlists');
        $this->api('GET', '')->assertNotFound();
        $this->api('POST', '', ['title' => 'No'])->assertNotFound();
        $this->assertSame(1, Playlist::query()->count());
    }

    public function test_a_public_playlist_goes_with_a_closed_account(): void
    {
        $playlist = $this->strangers(public: true);
        $playlist->user->delete();

        $this->api('GET', "/{$playlist->slug}")->assertNotFound();
    }
}
