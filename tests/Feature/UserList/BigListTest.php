<?php

namespace Tests\Feature\UserList;

use App\Models\Anime;
use App\Models\Genre;
use App\Models\User;
use App\Models\UserAnimeList;
use App\Services\UserListService;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;
use Tests\TestCase;

/**
 * Card 5718: the list pages send a slimmer entry, and /api/v1/list can page.
 */
class BigListTest extends TestCase
{
    private function listWith(int $count, array $userAttributes = []): User
    {
        $user = User::factory()->create(['list_is_public' => true, ...$userAttributes]);
        $genres = Genre::factory()->count(5)->create();
        foreach (range(1, $count) as $n) {
            $anime = Anime::factory()->create(['is_adult' => false, 'title_romaji' => "Listed {$n}"]);
            $anime->genres()->attach($genres->pluck('id'));
            UserAnimeList::factory()->create([
                'user_id' => $user->id,
                'anime_id' => $anime->id,
                'status' => $n % 2 ? UserAnimeList::STATUS_COMPLETED : UserAnimeList::STATUS_WATCHING,
                'updated_at' => now()->subMinutes($n),
            ]);
        }

        return $user;
    }

    public function test_list_pages_send_the_slim_entry_with_every_genre(): void
    {
        $user = $this->listWith(3);

        foreach (['/list' => $user, "/user/{$user->username}/list" => null] as $url => $viewer) {
            $response = $viewer ? $this->actingAs($viewer)->get($url) : $this->get($url);
            $response->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('entries', 3));

            $entry = $response->viewData('page')['props']['entries'][0];
            $this->assertSame(
                ['id', 'slug', 'title_romaji', 'title_english', 'format', 'season', 'season_year', 'episodes',
                    'cover_image_large', 'cover_image_medium', 'cover_image_color', 'average_score', 'genres'],
                array_keys($entry['anime']),
            );
            $this->assertCount(5, $entry['anime']['genres']);
            $this->assertSame(['id', 'name'], array_keys($entry['anime']['genres'][0]));
            $this->assertArrayHasKey('status', $entry);
            $this->assertArrayHasKey('progress', $entry);
        }
    }

    /** Card 6712: the public list looks like My List now, but a visitor gets nothing more than before. */
    public function test_a_visitor_gets_no_notes_and_no_private_entries(): void
    {
        $user = $this->listWith(2);
        $user->animeList()->update(['notes' => 'only for me']);
        $user->animeList()->first()->update(['is_private' => true]);

        $props = $this->get("/user/{$user->username}/list")->assertOk()->viewData('page')['props'];

        $this->assertCount(1, $props['entries']);
        $this->assertSame(
            ['id', 'anime_id', 'status', 'score', 'display_score', 'progress', 'rewatch_count', 'is_rewatching',
                'started_at', 'completed_at', 'notes', 'tags', 'is_private', 'updated_at', 'anime'],
            array_keys($props['entries'][0]),
        );
        $this->assertNull($props['entries'][0]['notes']);
        $this->assertNull($props['entries'][0]['is_private']);
        $this->assertSame(1, array_sum((array) $props['counts']));
    }

    public function test_the_api_without_paging_returns_the_whole_list_as_before(): void
    {
        $user = $this->listWith(5);
        Feature::for($user)->activate('public-api');
        $token = $user->createToken('t')->plainTextToken;

        $json = $this->getJson('/api/v1/list', ['Authorization' => "Bearer {$token}"])->assertOk()->json();

        $this->assertCount(5, $json['data']);
        $this->assertSame(5, $json['total']);
        $this->assertArrayNotHasKey('meta', $json);
        // The full card, as the extension expects.
        $this->assertArrayHasKey('anilist_id', $json['data'][0]['anime']);
    }

    public function test_the_api_pages_when_asked(): void
    {
        $user = $this->listWith(5);
        Feature::for($user)->activate('public-api');
        $headers = ['Authorization' => 'Bearer '.$user->createToken('t')->plainTextToken];

        $page2 = $this->getJson('/api/v1/list?per_page=2&page=2', $headers)->assertOk()->json();
        $this->assertSame(['Listed 3', 'Listed 4'], array_column(array_column($page2['data'], 'anime'), 'title_romaji'));
        $this->assertSame(5, $page2['total']);
        $this->assertSame(['current_page' => 2, 'last_page' => 3, 'per_page' => 2], $page2['meta']);

        $completed = $this->getJson('/api/v1/list?status=completed&page=1', $headers)->assertOk()->json();
        $this->assertSame(3, $completed['total']);
        $this->assertSame(100, $completed['meta']['per_page']);

        $this->getJson('/api/v1/list?per_page=501', $headers)->assertStatus(422);
        $this->getJson('/api/v1/list?page=0', $headers)->assertStatus(422);
    }

    /** Card 7112: a long public list goes out in parts, with the numbers of all of it. */
    public function test_a_long_public_list_comes_in_parts(): void
    {
        $user = User::factory()->create(['list_is_public' => true]);
        $total = UserListService::PUBLIC_LIST_PAGE + 2;
        Anime::insert(array_map(fn (int $n) => ['anilist_id' => $n, 'title_romaji' => "T {$n}", 'slug' => "t-{$n}", 'is_adult' => $n === 1], range(1, $total)));
        $ids = Anime::orderBy('anilist_id')->pluck('id');
        UserAnimeList::insert($ids->map(fn (int $id, int $i) => [
            'user_id' => $user->id, 'anime_id' => $id, 'status' => 'completed', 'is_private' => $i === 1,
            'created_at' => now(), 'updated_at' => now()->subHours($total - $i),
        ])->all());

        // One is private and one isn't on the site.
        $props = $this->get("/user/{$user->username}/list")->assertOk()->viewData('page')['props'];
        $this->assertCount(UserListService::PUBLIC_LIST_PAGE, $props['entries']);
        $this->assertSame("T {$total}", $props['entries'][0]['anime']['title_romaji']);
        $this->assertSame($total - 2, array_sum((array) $props['counts']));

        $url = "/user/{$user->username}/list/entries";
        $this->getJson("{$url}?page=2")->assertOk()->assertExactJson(['entries' => []]);

        $this->actingAs($user)->getJson("{$url}?page=2")->assertOk()
            ->assertJsonCount(1, 'entries')->assertJsonPath('entries.0.anime.title_romaji', 'T 1');
        $this->getJson($url)->assertUnprocessable();

        $user->update(['list_is_public' => false]);
        $this->getJson("{$url}?page=1")->assertNotFound();
    }
}
