<?php

namespace Tests\Feature\Api\V1;

use App\Models\Anime;
use App\Models\User;
use App\Models\UserAnimeList;
use App\Support\NewApiToken;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Tests\TestCase;

/** Card 7145: what a token may do. */
class TokenAbilitiesTest extends TestCase
{
    private User $user;

    private UserAnimeList $entry;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('scout.driver', 'null');

        $this->user = User::factory()->create(['password' => Hash::make('secret1234')]);
        Feature::for($this->user)->activate('public-api');
        Feature::for($this->user)->activate('playlists');
        $this->entry = UserAnimeList::factory()->create(['user_id' => $this->user->id, 'anime_id' => Anime::factory()->create()->id, 'status' => 'watching', 'score' => 5]);
    }

    public function test_a_reading_token_changes_nothing(): void
    {
        $token = NewApiToken::make($this->user, 'Reader', [NewApiToken::READ])->plainTextToken;

        $this->as($token, 'GET', 'list')->assertOk();
        $this->as($token, 'GET', "list/anime/{$this->entry->anime_id}")->assertOk();
        $this->as($token, 'GET', 'playlists')->assertOk();
        $this->as($token, 'GET', 'user')->assertOk();

        $this->as($token, 'POST', 'list', ['anime_id' => $this->entry->anime_id, 'status' => 'completed'])
            ->assertForbidden()->assertJsonPath('message', "This token can't do that: it needs the ability list:write.");
        $this->as($token, 'PATCH', "list/{$this->entry->id}", ['score' => 9])->assertForbidden();
        $this->as($token, 'DELETE', "list/{$this->entry->id}")->assertForbidden();
        $this->as($token, 'POST', 'playlists', ['name' => 'X'])->assertForbidden();
        $this->assertEquals(5, $this->entry->fresh()->score);
        $this->assertSame(0, $this->user->playlists()->count());

        // Nor does it end other tokens, but it can end itself.
        $other = NewApiToken::make($this->user, 'Other')->accessToken;
        $this->as($token, 'GET', 'auth/tokens')->assertForbidden();
        $this->as($token, 'DELETE', "auth/tokens/{$other->id}")->assertForbidden();
        $this->as($token, 'DELETE', 'auth/token')->assertNoContent();
        $this->assertSame(['Other'], $this->user->tokens()->pluck('name')->all());
    }

    public function test_a_writing_token_doesnt_read(): void
    {
        $token = NewApiToken::make($this->user, 'Writer', [NewApiToken::WRITE])->plainTextToken;

        $this->as($token, 'PATCH', "list/{$this->entry->id}", ['score' => 9])->assertOk();
        $this->as($token, 'GET', 'list')->assertForbidden();
        $this->as($token, 'GET', 'playlists')->assertForbidden();
    }

    /** Made the way they all were before this card. */
    public function test_an_old_token_still_does_everything(): void
    {
        $token = $this->user->createToken('Old')->plainTextToken;

        $this->as($token, 'GET', 'list')->assertOk();
        $this->as($token, 'GET', 'auth/tokens')->assertOk();
        $this->as($token, 'PATCH', "list/{$this->entry->id}", ['score' => 9])->assertOk();
        $this->as($token, 'DELETE', "list/{$this->entry->id}")->assertSuccessful();
    }

    public function test_signing_in_over_the_api_gives_both_abilities_unless_asked_for_less(): void
    {
        $this->freezeSecond();
        $login = ['email' => $this->user->email, 'password' => 'secret1234', 'device_name' => 'Script'];

        $this->postJson('/api/v1/auth/token', $login)->assertCreated()
            ->assertJsonPath('abilities', ['list:read', 'list:write'])
            ->assertJsonPath('expires_at', now()->addYear()->toISOString());
        $this->postJson('/api/v1/auth/token', [...$login, 'abilities' => ['list:read']])->assertCreated()->assertJsonPath('abilities', ['list:read']);
        $this->postJson('/api/v1/auth/token', [...$login, 'abilities' => ['*']])->assertUnprocessable();
    }

    private function as(string $token, string $method, string $path, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->json($method, "/api/v1/{$path}", $data, ['Authorization' => "Bearer {$token}"]);
    }
}
