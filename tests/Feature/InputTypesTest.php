<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\Person;
use App\Models\Studio;
use App\Models\User;
use App\Models\UserAnimeList;
use App\Services\FeatureFlagService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Input of another kind than a page or the API expects gets a normal answer (card 7112).
 */
class InputTypesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['studio-pages', 'voice-actor-pages', 'public-api', 'playlists', 'company-pages'] as $flag) {
            app(FeatureFlagService::class)->setGlobalStatus($flag, 'everyone');
        }
    }

    /** @return array<string, array{string}> */
    public static function pages(): array
    {
        $urls = [
            '/seasonal?season[]=FALL', '/seasonal?year[]=2024', '/seasonal?season[a][b]=1&year[a][b]=1',
            '/api/search?q[]=one', '/search?q[]=one', '/search?q[a][b]=one',
            '/people?search[]=a', '/people?page[]=2', '/studios?search[]=a', '/producers?search[a][b]=a',
            '/people/someone?page[]=2', '/studios/somestudio?page[]=2',
            '/studios/somestudio?sort[]=popularity',
            '/anime?filter[search][]=one', '/anime?filter[season_year][]=2024', '/anime?filter[year_from][a][b]=2024',
            '/anime?filter[season_year]=99999999999999999999', '/anime?filter[studio]=99999999999999999999', '/anime?filter[year_to]=99999999999999999999',
            '/anime?filter=one', '/anime?page[]=2', '/anime?page=99999999999999999999', '/anime?page=9223372036854775807', '/anime?sort[]=popularity',
            '/anime?filter[status][a][b]=FINISHED&sort=-aired_from',
            '/top?page[]=2', '/top/popular?page=9223372036854775807',
            '/schedule?week[]=1', '/schedule?my_list[]=1',
            '/api/discover/mood/cozy?length[]=short',
            '/login?redirect[]=/', '/register?redirect[]=/', '/reset-password/abc?email[]=a', '/blog?page[]=2', '/list?status[]=watching',
        ];

        return array_combine($urls, array_map(fn (string $url) => [$url], $urls));
    }

    #[DataProvider('pages')]
    public function test_a_page_answers_normally(string $url): void
    {
        Person::factory()->create(['slug' => 'someone']);
        Studio::factory()->create(['slug' => 'somestudio', 'is_animation_studio' => true]);

        $this->assertLessThan(500, $this->get($url)->getStatusCode());
    }

    /** @return array<string, array{string}> */
    public static function apiUrls(): array
    {
        $urls = ['/anime/search?q[]=one', '/anime/search?q=one&limit[]=5', '/people?search[]=a', '/studios?search[a][b]=a', '/season?season[]=FALL', '/season?year[]=2024',
            '/schedule?week[]=1', '/anime?page[]=1', '/list?page=99999999999999999999', '/list?page=9223372036854775807&per_page=500', '/list?status[]=watching', '/playlists?page[]=1'];

        return array_combine($urls, array_map(fn (string $url) => [$url], $urls));
    }

    #[DataProvider('apiUrls')]
    public function test_the_api_says_what_is_wrong(string $url): void
    {
        $token = User::factory()->create()->createToken('t')->plainTextToken;

        $this->getJson("/api/v1{$url}", ['Authorization' => "Bearer {$token}"])->assertUnprocessable();
    }

    public function test_forms_say_what_is_wrong(): void
    {
        $user = User::factory()->create();

        foreach ([
            ['post', '/login', 'email'], ['post', '/register', 'email'], ['post', '/forgot-password', 'email'],
            ['post', '/contact', 'website'], ['post', '/contact', 'email'],
            ['post', '/api/v1/auth/token', 'email'], ['post', '/api/v1/auth/token', 'password'],
        ] as [$method, $url, $field]) {
            $this->json($method, $url, [$field => ['a' => ['b']]])->assertJsonValidationErrors($field);
        }

        // The password was typed a moment ago: an API token needs that (card 7145).
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
        foreach ([
            ['patch', '/settings/profile', 'email'], ['patch', '/settings/profile', 'current_password'], ['patch', '/settings/password', 'password'], ['patch', '/settings/password', 'current_password'],
            ['post', '/settings/confirm-password', 'password'],
            ['post', '/api/playlists', 'title'], ['post', '/api/list', 'anime_id'], ['post', '/contact', 'website'], ['post', '/settings/api-tokens', 'name'],
        ] as [$method, $url, $field]) {
            $this->json($method, $url, [$field => ['a' => ['b']]])->assertJsonValidationErrors($field);
        }
    }

    public function test_a_list_entry_has_limits(): void
    {
        $user = User::factory()->create();
        $entry = UserAnimeList::factory()->for($user)->for(Anime::factory())->create();
        $this->actingAs($user);

        $this->patchJson("/api/list/{$entry->id}", ['rewatch_count' => 65536])->assertJsonValidationErrors('rewatch_count');
        $this->patchJson("/api/list/{$entry->id}", ['tags' => array_fill(0, 21, 'x')])->assertJsonValidationErrors('tags');
        $this->patchJson("/api/list/{$entry->id}", ['rewatch_count' => 65535, 'tags' => array_fill(0, 20, 'x')])->assertOk();
    }
}
