<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use App\Services\FeatureFlagService;
use Laravel\Pennant\Feature;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class ApiTokenManagementTest extends TestCase
{
    /**
     * Inertia XHR headers so the Laravel error handler returns JSON rather
     * than re-rendering the Inertia error page (which needs Vite).
     */
    private const INERTIA = [
        'X-Inertia' => 'true',
        'X-Requested-With' => 'XMLHttpRequest',
    ];

    private function enabledUser(): User
    {
        $user = User::factory()->create();
        Feature::for($user)->activate('public-api');

        return $user;
    }

    /** Someone who typed the password a moment ago, which a new token needs (card 7145). */
    private function confirmed(User $user): static
    {
        return $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_settings_page_hides_tokens_section_when_feature_flag_is_off(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/settings')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('publicApiEnabled', false)
                ->where('apiTokens', [])
            );
    }

    public function test_settings_page_shows_tokens_section_when_flag_is_global_everyone(): void
    {
        $user = User::factory()->create();
        // Simulate an admin flipping "public-api" to Everyone in /admin/features.
        app(FeatureFlagService::class)->setGlobalStatus('public-api', 'everyone');

        $this->actingAs($user)
            ->get('/settings')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('publicApiEnabled', true)
                ->has('apiTokens')
            );
    }

    public function test_settings_page_lists_tokens_when_flag_is_on(): void
    {
        $user = $this->enabledUser();
        $user->createToken('Chrome Extension');

        $this->actingAs($user)
            ->get('/settings')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('publicApiEnabled', true)
                ->has('apiTokens', 1)
                ->where('apiTokens.0.name', 'Chrome Extension')
            );
    }

    public function test_users_can_create_an_api_token(): void
    {
        $user = $this->enabledUser();

        $answer = $this->confirmed($user)
            ->postJson('/settings/api-tokens', ['name' => 'My integration', 'abilities' => ['list:read']])
            ->assertCreated()
            ->assertJsonPath('name', 'My integration');
        $this->assertStringContainsString('no-store', (string) $answer->headers->get('Cache-Control'));

        $this->assertSame(1, $user->tokens()->count());
        $this->assertSame('My integration', $user->tokens()->first()->name);

        // Only in that answer (card 7140): not in the session, and not on the page after it.
        $plain = $answer->json('plain_text');
        $this->assertTrue(PersonalAccessToken::findToken($plain)->is($user->tokens()->first()));
        $secret = explode('|', $plain)[1];
        $this->assertStringNotContainsString($secret, serialize(session()->all()));
        $this->assertStringNotContainsString($secret, $this->get('/settings')->getContent());
    }

    public function test_creating_a_token_requires_a_name(): void
    {
        $user = $this->enabledUser();

        $this->confirmed($user)
            ->withHeaders(self::INERTIA)
            ->from('/settings')
            ->post('/settings/api-tokens', ['name' => '', 'abilities' => ['list:read']])
            ->assertSessionHasErrors('name');

        $this->assertSame(0, $user->tokens()->count());
    }

    /** Card 7145. */
    public function test_a_new_token_needs_the_password_and_known_abilities(): void
    {
        $user = $this->enabledUser();

        $this->actingAs($user)->postJson('/settings/api-tokens', ['name' => 'X', 'abilities' => ['list:read']])->assertStatus(423);
        foreach ([null, [], ['*'], ['list:read', 'admin'], 'list:read'] as $abilities) {
            $this->confirmed($user)->postJson('/settings/api-tokens', ['name' => 'X', 'abilities' => $abilities])->assertUnprocessable();
        }

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_a_new_token_ends_after_twelve_months_and_an_old_one_doesnt(): void
    {
        $this->freezeSecond();
        $user = $this->enabledUser();
        $old = $user->createToken('From before');
        $new = $this->confirmed($user)->postJson('/settings/api-tokens', ['name' => 'New', 'abilities' => ['list:read']])->json('plain_text');

        $this->get('/settings')->assertInertia(fn ($page) => $page
            ->where('apiTokens', fn ($tokens) => collect($tokens)->keyBy('name')->map(fn ($token) => [$token['can_read'], $token['can_write'], $token['expires_at']])->all() == [
                'From before' => [true, true, null],
                'New' => [true, false, now()->addYear()->toISOString()],
            ]));

        $this->assertSame(['*'], $old->accessToken->fresh()->abilities);

        // Used all along, so only the fixed end counts.
        $status = function (string $plain): int {
            $this->app['auth']->forgetGuards();

            return $this->getJson('/api/v1/list', ['Authorization' => "Bearer {$plain}"])->status();
        };
        $this->travel(364)->days();
        $user->tokens()->update(['last_used_at' => now()]);
        $this->assertSame([200, 200], [$status($new), $status($old->plainTextToken)]);

        $this->travel(2)->days();
        $this->assertSame([401, 200], [$status($new), $status($old->plainTextToken)]);

        $this->artisan('api-tokens:prune-unused')->assertSuccessful();
        $this->assertSame(['From before'], $user->tokens()->pluck('name')->all());
    }

    public function test_creating_a_token_is_forbidden_without_the_feature_flag(): void
    {
        $user = User::factory()->create();

        $this->confirmed($user)
            ->withHeaders(self::INERTIA)
            ->from('/settings')
            ->post('/settings/api-tokens', ['name' => 'Anything', 'abilities' => ['list:read']])
            ->assertForbidden();

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_users_can_revoke_their_own_token(): void
    {
        $user = $this->enabledUser();
        $token = $user->createToken('Chrome Extension')->accessToken;

        $this->actingAs($user)
            ->withHeaders(self::INERTIA)
            ->from('/settings')
            ->delete("/settings/api-tokens/{$token->id}")
            ->assertRedirect('/settings');

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_users_cannot_revoke_tokens_they_do_not_own(): void
    {
        $owner = $this->enabledUser();
        $intruder = $this->enabledUser();
        $token = $owner->createToken('Chrome Extension')->accessToken;

        $this->actingAs($intruder)
            ->withHeaders(self::INERTIA)
            ->from('/settings')
            ->delete("/settings/api-tokens/{$token->id}")
            ->assertNotFound();

        $this->assertSame(1, $owner->tokens()->count());
    }

    public function test_api_requests_record_token_usage_metadata(): void
    {
        $user = $this->enabledUser();
        $plain = $user->createToken('Chrome Extension')->plainTextToken;

        $this->withHeader('Authorization', "Bearer $plain")
            ->withHeader('User-Agent', 'AniTrackChromeExt/1.0')
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->getJson('/api/v1/user')
            ->assertOk();

        $token = $user->tokens()->first();
        $this->assertNotNull($token->last_used_at);
        $this->assertSame('203.0.113.7', $token->last_used_ip);
        $this->assertSame('AniTrackChromeExt/1.0', $token->last_used_user_agent);
    }
}
