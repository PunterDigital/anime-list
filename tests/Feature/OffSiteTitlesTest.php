<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Models\User;
use App\Models\UserAnimeList;
use App\Models\UserAnimeRecommendation;
use App\Services\DiscoverService;
use App\Services\FeatureFlagService;
use App\Services\MalImportService;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Card 7143: titles that are off the site (AniList's adult ones, and the ones an admin hid)
 * stay out of lists, playlists, imports, the API and the picks.
 */
class OffSiteTitlesTest extends TestCase
{
    /** @return array<string, array{array<string, mixed>}> */
    public static function offSite(): array
    {
        return [
            'adult' => [['is_adult' => true]],
            'hidden' => [['hidden_at' => '2026-12-01 00:00:00']],
        ];
    }

    /** @param array<string, mixed> $attributes */
    #[DataProvider('offSite')]
    public function test_it_cant_be_added_to_a_list_or_a_playlist(array $attributes): void
    {
        $user = $this->member();
        $playlist = Playlist::factory()->for($user)->create();
        $offSite = Anime::factory()->create($attributes);
        $nsfw = Anime::factory()->create(['nsfw_at' => now()]);
        $this->actingAs($user);

        $this->postJson('/api/list', ['anime_id' => $offSite->id, 'status' => 'watching'])
            ->assertUnprocessable()->assertJsonValidationErrors('anime_id');
        $this->postJson("/api/playlists/{$playlist->id}/items", ['anime_id' => $offSite->id])
            ->assertUnprocessable()->assertJsonValidationErrors('anime_id');

        // Signed-in people can open an NSFW title, so they can still add it.
        $this->postJson('/api/list', ['anime_id' => $nsfw->id, 'status' => 'watching'])->assertCreated();
        $this->postJson("/api/playlists/{$playlist->id}/items", ['anime_id' => $nsfw->id])->assertCreated();
    }

    /** @param array<string, mixed> $attributes */
    #[DataProvider('offSite')]
    public function test_only_the_owner_still_sees_it_on_a_public_list(array $attributes): void
    {
        $owner = $this->member(['list_is_public' => true]);
        UserAnimeList::factory()->for($owner)->for(Anime::factory()->create($attributes))->create(['status' => 'watching', 'is_private' => false]);
        $shown = Anime::factory()->create();
        UserAnimeList::factory()->for($owner)->for($shown)->create(['status' => 'watching', 'is_private' => false]);

        foreach ([null, User::factory()->create()] as $viewer) {
            $viewer && $this->actingAs($viewer);
            $this->get("/user/{$owner->username}/list")->assertInertia(fn ($page) => $page
                ->has('entries', 1)
                ->where('entries.0.anime.slug', $shown->slug)
                ->where('counts.watching', 1));
        }

        $this->actingAs($owner)->get("/user/{$owner->username}/list")
            ->assertInertia(fn ($page) => $page->has('entries', 2)->where('counts.watching', 2));
    }

    /** @param array<string, mixed> $attributes */
    #[DataProvider('offSite')]
    public function test_only_the_owner_still_sees_it_in_a_public_playlist(array $attributes): void
    {
        $owner = $this->member();
        $playlist = Playlist::factory()->for($owner)->create(['is_public' => true]);
        $offSite = Anime::factory()->create([...$attributes, 'cover_image_large' => 'https://s4.anilist.co/off-site.jpg']);
        PlaylistItem::factory()->for($playlist)->for($offSite)->create(['position' => 1]);
        PlaylistItem::factory()->for($playlist)->for(Anime::factory()->create())->create(['position' => 2]);

        $response = $this->get("/playlist/{$playlist->slug}");
        $response->assertInertia(fn ($page) => $page->has('playlist.items', 1))->assertDontSee('off-site.jpg');
        $this->actingAs(User::factory()->create())->get("/playlist/{$playlist->slug}")
            ->assertInertia(fn ($page) => $page->has('playlist.items', 1));
        $this->actingAs($owner)->get("/playlist/{$playlist->slug}")
            ->assertInertia(fn ($page) => $page->has('playlist.items', 2));
    }

    /** @param array<string, mixed> $attributes */
    #[DataProvider('offSite')]
    public function test_an_import_counts_it_as_not_found_and_doesnt_ask_anilist(array $attributes): void
    {
        Anime::factory()->create(['mal_id' => 101, ...$attributes]);
        Anime::factory()->create(['mal_id' => 102]);
        $user = User::factory()->create();
        $entry = ['title' => 'A title', 'status' => 'watching', 'score' => 0, 'progress' => 0, 'mal_id' => 101];

        $this->assertSame([], app(MalImportService::class)->missingMalIds([$entry, ['mal_id' => 102] + $entry]));

        $xml = '<?xml version="1.0" encoding="UTF-8"?><myanimelist>'.collect([101, 102])->map(fn (int $id) => "<anime><series_animedb_id>{$id}</series_animedb_id><series_title>T{$id}</series_title><my_status>Watching</my_status></anime>")->implode('').'</myanimelist>';
        $this->actingAs($user)->post('/import/upload', ['file' => UploadedFile::fake()->createWithContent('list.xml', $xml)], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('entries.*.state', ['not_found', 'new']);
    }

    public function test_the_api_answers_404_for_an_adult_title(): void
    {
        $user = User::factory()->create();
        app(FeatureFlagService::class)->activateForUser('public-api', $user);
        $token = $user->createToken('test')->plainTextToken;
        $adult = Anime::factory()->create(['is_adult' => true, 'anilist_id' => 987654]);

        $this->withToken($token)->getJson("/api/v1/anime/{$adult->slug}")->assertNotFound();
        $this->withToken($token)->getJson('/api/v1/anime/anilist/987654')->assertNotFound()->assertJsonPath('message', 'Anime not found.');
    }

    public function test_stored_picks_and_the_more_like_it_anchor_leave_it_out(): void
    {
        $user = User::factory()->create();
        $shown = Anime::factory()->create();
        $off = [['is_adult' => true], ['hidden_at' => now()], ['nsfw_at' => now()]];
        foreach ([...$off, []] as $rank => $attributes) {
            $anime = $attributes === [] ? $shown : Anime::factory()->create($attributes);
            UserAnimeRecommendation::insert(['user_id' => $user->id, 'anime_id' => $anime->id, 'rank' => $rank + 1, 'score' => 1, 'computed_at' => now()]);
            if ($attributes !== []) {
                UserAnimeList::factory()->for($user)->for($anime)->create(['status' => 'completed', 'score' => 10]);
            }
        }

        $picks = app(DiscoverService::class)->pickedForYou($user, 1);
        $this->assertSame('precomputed', $picks['source']);
        $this->assertSame([$shown->id], array_column($picks['items'], 'id'));
        $this->assertNull(app(DiscoverService::class)->moreLikeIt($user));
    }

    public function test_hiding_or_marking_a_title_drops_its_stored_picks(): void
    {
        $user = User::factory()->create();
        [$hidden, $nsfw, $other] = Anime::factory()->count(3)->create()->all();
        foreach ([$hidden, $nsfw, $other] as $rank => $anime) {
            UserAnimeRecommendation::insert(['user_id' => $user->id, 'anime_id' => $anime->id, 'rank' => $rank + 1, 'score' => 1, 'computed_at' => now()]);
        }

        $this->actingAsAdmin();
        $this->patch("/admin/anime/{$hidden->id}/visibility", ['shown' => false, 'hidden_reason' => 'Takedown'])->assertRedirect();
        $this->patch("/admin/anime/{$nsfw->id}/nsfw", ['nsfw' => true])->assertRedirect();
        $this->patch("/admin/anime/{$other->id}/nsfw", ['nsfw' => false])->assertRedirect();

        $this->assertSame([$other->id], UserAnimeRecommendation::pluck('anime_id')->all());
    }

    /** @param array<string, mixed> $attributes */
    private function member(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        app(FeatureFlagService::class)->activateForUser('playlists', $user);

        return $user;
    }
}
