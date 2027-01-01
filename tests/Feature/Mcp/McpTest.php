<?php

namespace Tests\Feature\Mcp;

use App\Models\Anime;
use App\Models\User;
use App\Models\UserAnimeList;
use App\Services\AccountDeletionService;
use App\Services\FeatureFlagService;
use App\Support\ConnectedApps;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * AniTrack for AI apps (card 7046): signing in as an app does, over HTTP, and the three tools.
 */
class McpTest extends TestCase
{
    private const CALLBACK = 'https://claude.ai/api/mcp/auth_callback';

    /** @var array{private: string, public: string}|null */
    private static ?array $keys = null;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        if (self::$keys === null) {
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            openssl_pkey_export($key, $private);
            self::$keys = ['private' => $private, 'public' => openssl_pkey_get_details($key)['key']];
        }

        config(['passport.private_key' => self::$keys['private'], 'passport.public_key' => self::$keys['public']]);
        $this->user = User::factory()->create();
    }

    // ---- signing in ----

    public function test_an_app_finds_the_server_and_where_to_sign_in(): void
    {
        $answer = $this->rpc('tools/list')->assertUnauthorized();
        $this->assertStringContainsString('/.well-known/oauth-protected-resource/mcp', (string) $answer->headers->get('WWW-Authenticate'));

        $this->getJson('/.well-known/oauth-protected-resource/mcp')->assertOk()->assertJsonPath('resource', url('/mcp'));
        $this->getJson('/.well-known/oauth-authorization-server')->assertOk()
            ->assertJsonPath('authorization_endpoint', url('/oauth/authorize'))
            ->assertJsonPath('registration_endpoint', url('/oauth/register'))
            ->assertJsonPath('code_challenge_methods_supported', ['S256']);
    }

    public function test_only_claude_chatgpt_and_this_computer_can_be_sent_back_to(): void
    {
        foreach (['https://claude.ai/cb', 'https://claude.com/cb', 'https://chatgpt.com/connector/oauth/x', 'http://localhost:4321/cb', 'http://127.0.0.1:9/cb'] as $uri) {
            $this->postJson('/oauth/register', ['client_name' => 'App', 'redirect_uris' => [$uri]])->assertCreated();
        }

        foreach (['https://evil.example/cb', 'https://claude.ai.evil.example/cb', 'https://claude.ai@evil.example/cb', 'http://claude.ai/cb', 'claude://cb/x', 'javascript:alert(1)'] as $uri) {
            $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [$uri]])
                ->assertStatus(400)->assertJsonPath('error', 'invalid_redirect_uri');
        }
    }

    public function test_connecting_shows_who_asks_and_gives_a_token_that_works(): void
    {
        $client = $this->register();
        [$verifier, $url] = $this->authorizeUrl($client);

        $this->get($url)->assertRedirect(route('login'));
        $page = $this->actingAs($this->user)->get($url)->assertOk()->assertInertia(fn ($page) => $page
            ->component('ConnectAppPage')
            ->where('app', ['name' => 'Claude', 'host' => 'claude.ai', 'local' => false])
            ->where('account', $this->user->email));

        $location = $this->post('/oauth/authorize', ['auth_token' => $page->inertiaProps('authToken')])->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith(self::CALLBACK.'?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('state-1', $query['state']);

        // Without the app's secret verifier the code is worth nothing.
        $this->exchange($client, $query['code'], str_repeat('x', 64))->assertStatus(400);
        $tokens = $this->exchange($client, $query['code'], $verifier)->assertOk()->assertJsonPath('expires_in', 3600);

        $names = collect($this->rpc('tools/list', token: $tokens['access_token'])->assertOk()->json('result.tools'))->pluck('name');
        $this->assertSame(['search_anime', 'read_list', 'save_to_list'], $names->all());
    }

    /** Card 7145: the app asks for everything, and the person gives it less. It stays that way when it renews. */
    public function test_an_app_can_be_connected_read_only(): void
    {
        $client = $this->register();
        $tokens = $this->connect($client, ['access' => 'read']);
        $entry = $this->entry(['title_english' => 'Mine'], ['status' => 'watching', 'score' => 5]);

        $renewed = $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $client, 'refresh_token' => $tokens['refresh_token']])->assertOk()->json();
        $token = $renewed['access_token'];
        $this->assertSame(['search_anime', 'read_list'], array_column($this->rpc('tools/list', token: $token)->json('result.tools'), 'name'));
        $this->assertStringContainsString('Mine', $this->rpc('tools/call', ['name' => 'read_list', 'arguments' => (object) []], $token)->getContent());
        $refused = $this->rpc('tools/call', ['name' => 'save_to_list', 'arguments' => ['anime_id' => $entry->anime_id, 'score' => 9]], $token);
        $this->assertNull($refused->json('result.structuredContent'));
        $this->assertTrue($refused->json('error') !== null || $refused->json('result.isError') === true);
        $this->assertEquals(5, $entry->fresh()->score);

        // It can't ask for more when it renews.
        $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $client, 'refresh_token' => $renewed['refresh_token'], 'scope' => 'mcp:use'])->assertStatus(400);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user, 'web')->get('/settings')->assertInertia(fn ($page) => $page->where('connectedApps.0.read_only', true));
    }

    public function test_an_app_that_only_asks_to_read_cant_be_given_more(): void
    {
        $client = $this->register();
        [$verifier, $url] = $this->authorizeUrl($client);
        $page = $this->actingAs($this->user, 'web')->get(str_replace('mcp%3Ause', 'mcp%3Aread', $url))->assertOk();
        $this->assertFalse($page->inertiaProps('canChange'));

        $location = $this->post('/oauth/authorize', ['auth_token' => $page->inertiaProps('authToken'), 'access' => 'write'])->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $token = $this->exchange($client, $query['code'], $verifier)->assertOk()->json('access_token');

        $this->assertNotContains('save_to_list', array_column($this->rpc('tools/list', token: $token)->json('result.tools'), 'name'));
    }

    public function test_cancel_goes_back_without_a_code(): void
    {
        [, $url] = $this->authorizeUrl($this->register());
        $page = $this->actingAs($this->user)->get($url);

        $location = $this->delete('/oauth/authorize', ['auth_token' => $page->inertiaProps('authToken')])->headers->get('Location');

        $this->assertStringContainsString('error=access_denied', $location);
        $this->assertStringNotContainsString('code=', $location);
    }

    public function test_every_connection_is_asked_about_also_one_approved_before(): void
    {
        $client = $this->register();
        $this->connect($client);

        [, $url] = $this->authorizeUrl($client);

        foreach (['', '&prompt=none', '&prompt=login'] as $extra) {
            $this->actingAs($this->user)->get($url.$extra)->assertOk()->assertInertia(fn ($page) => $page->component('ConnectAppPage'));
        }
    }

    public function test_the_question_cant_be_switched_off_in_the_body(): void
    {
        $client = $this->register();
        $this->connect($client);
        [, $url] = $this->authorizeUrl($client);

        $this->actingAs($this->user)
            ->json('GET', $url, ['prompt' => 'none'])
            ->assertOk()
            ->assertSee('ConnectAppPage');
    }

    public function test_only_s256_is_taken_for_pkce(): void
    {
        [, $url] = $this->authorizeUrl($this->register());
        $this->actingAs($this->user);

        $this->get(str_replace('code_challenge_method=S256', 'code_challenge_method=plain', $url))->assertBadRequest();
        // Left out, it means "plain".
        $this->get(str_replace('&code_challenge_method=S256', '', $url))->assertBadRequest();
        $this->get($url)->assertOk();
    }

    public function test_an_app_without_pkce_or_with_another_address_is_refused(): void
    {
        $client = $this->register();
        $this->actingAs($this->user);
        $query = ['client_id' => $client, 'redirect_uri' => self::CALLBACK, 'response_type' => 'code', 'scope' => 'mcp:use'];

        $answer = $this->get('/oauth/authorize?'.http_build_query($query));
        $this->assertFalse($answer->isOk());

        [, $url] = $this->authorizeUrl($client, 'https://claude.ai/somewhere-else');
        $this->get($url)->assertUnauthorized();
    }

    public function test_renewing_works_once_per_refresh_token(): void
    {
        $client = $this->register();
        $tokens = $this->connect($client);
        $renew = fn (string $token) => $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $client, 'refresh_token' => $token]);

        $new = $renew($tokens['refresh_token'])->assertOk()->json();
        $this->rpc('ping', token: $tokens['access_token'])->assertUnauthorized();
        $this->rpc('ping', token: $new['access_token'])->assertOk();
        $renew($tokens['refresh_token'])->assertStatus(400);
        $this->assertCount(1, ConnectedApps::for($this->user));
    }

    // ---- the other ways in stay as they were ----

    public function test_api_tokens_and_sessions_dont_open_mcp_and_mcp_tokens_dont_open_the_api(): void
    {
        app(FeatureFlagService::class)->setGlobalStatus('public-api', 'everyone');
        $api = $this->user->createToken('Extension')->plainTextToken;
        $mcp = $this->connect($this->register())['access_token'];

        $this->app['auth']->forgetGuards();
        $this->rpc('ping', token: $api)->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/user', ['Authorization' => "Bearer {$mcp}"])->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/user', ['Authorization' => "Bearer {$api}"])->assertOk();
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user, 'web')->rpc('ping')->assertUnauthorized();
    }

    public function test_registering_apps_has_its_own_limit_and_so_do_wrong_tokens(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            $client = $this->register();
        }
        $this->postJson('/oauth/register', ['redirect_uris' => [self::CALLBACK]])->assertTooManyRequests();
        // Signing in goes on.
        $token = $this->connect($client)['access_token'];

        for ($i = 1; $i <= 600; $i++) {
            $this->assertSame(401, $this->rpc('ping', token: 'wrong')->status());
        }
        $this->rpc('ping', token: 'wrong')->assertTooManyRequests();
        $this->travel(61)->seconds();
        $this->rpc('ping', token: $token)->assertOk();
    }

    // ---- ending it ----

    public function test_settings_lists_the_app_and_disconnecting_ends_it_at_once(): void
    {
        $client = $this->register();
        $tokens = $this->connect($client);
        $someone = User::factory()->create();

        $this->actingAs($someone, 'web')->delete("/settings/connected-apps/{$client}", [], ['X-Inertia' => 'true'])->assertNotFound();
        $this->actingAs($this->user, 'web')->get('/settings')->assertInertia(fn ($page) => $page
            ->has('connectedApps', 1)
            ->where('connectedApps.0.name', 'Claude')
            ->where('connectedApps.0.host', 'claude.ai')
            ->where('mcpUrl', url('/mcp')));

        $this->delete("/settings/connected-apps/{$client}")->assertRedirect();

        $this->assertSame([], ConnectedApps::for($this->user));
        $this->assertEnded($client, $tokens);
    }

    public function test_settings_names_every_place_an_app_can_send_you_back_to(): void
    {
        $client = $this->postJson('/oauth/register', [
            'client_name' => 'Claude',
            'redirect_uris' => [self::CALLBACK, 'http://localhost:4000/callback', 'http://127.0.0.1:4000/callback'],
        ])->assertCreated()->json('client_id');
        $this->connect($client);

        $this->assertSame('an app on this computer, claude.ai', ConnectedApps::for($this->user)[0]['host']);
    }

    public function test_an_unused_connection_is_still_listed_after_its_hour(): void
    {
        $this->connect($this->register());

        $this->travel(2)->hours();
        $this->assertCount(1, ConnectedApps::for($this->user));

        $this->travel(ConnectedApps::UNUSED_DAYS)->days();
        $this->assertCount(0, ConnectedApps::for($this->user));
    }

    public function test_a_new_password_disconnects_every_app(): void
    {
        $client = $this->register();
        $tokens = $this->connect($client);

        $this->actingAs($this->user, 'web')->patch('/settings/password', [
            'current_password' => 'password', 'password' => 'a-brand-new-one-7', 'password_confirmation' => 'a-brand-new-one-7',
        ])->assertSessionHasNoErrors();

        $this->assertEnded($client, $tokens);
    }

    public function test_a_closed_account_is_shut_out_and_erasing_takes_the_rows_along(): void
    {
        $client = $this->register();
        $tokens = $this->connect($client);
        app(AccountDeletionService::class)->close($this->user);

        $this->app['auth']->forgetGuards();
        $this->rpc('ping', token: $tokens['access_token'])->assertUnauthorized();

        $this->travel(AccountDeletionService::GRACE_DAYS + 1)->days();
        $this->assertTrue(app(AccountDeletionService::class)->erase($this->user->id));

        foreach (['oauth_access_tokens', 'oauth_refresh_tokens', 'oauth_auth_codes'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
    }

    public function test_pruning_keeps_what_can_still_be_renewed(): void
    {
        $client = $this->register();
        $this->connect($client);

        $this->travel(30)->days();
        $this->artisan('mcp:prune')->assertSuccessful();
        $this->assertCount(1, ConnectedApps::for($this->user));

        $this->travel(32)->days();
        $this->register();
        $this->artisan('mcp:prune')->assertSuccessful();
        $this->assertSame(0, Passport::token()->newQuery()->count());
        $this->assertSame(0, Passport::refreshToken()->newQuery()->count());
        // The old app is gone, the one that has just registered isn't.
        $this->assertNotContains($client, Passport::client()->newQuery()->pluck('id')->all());
        $this->assertSame(1, Passport::client()->newQuery()->count());
    }

    public function test_an_app_that_never_connected_is_gone_after_a_day(): void
    {
        $never = $this->register();
        $connected = $this->register();
        $this->connect($connected);

        $this->travel(23)->hours();
        $this->artisan('mcp:prune')->assertSuccessful();
        $this->assertSame(2, Passport::client()->newQuery()->count());

        $this->travel(2)->hours();
        $this->artisan('mcp:prune')->assertSuccessful();
        $this->assertSame([$connected], Passport::client()->newQuery()->pluck('id')->all());
        $this->assertNotSame($never, $connected);
    }

    // ---- the tools ----

    public function test_search_leaves_hidden_and_adult_titles_out(): void
    {
        $shown = Anime::factory()->create(['title_english' => 'Kumo Garden', 'episodes' => 12]);
        Anime::factory()->create(['title_english' => 'Kumo Hidden', 'hidden_at' => now()]);
        Anime::factory()->create(['title_english' => 'Kumo Adult', 'is_adult' => true]);
        Anime::factory()->create(['title_english' => 'Kumo Gated', 'nsfw_at' => now()]);

        $results = $this->tool('search_anime', ['query' => 'kumo'])['results'];

        $this->assertSame([$shown->id], array_column($results, 'anime_id'));
        $this->assertSame(12, $results[0]['episodes']);
        $this->assertStringEndsWith("/anime/{$shown->slug}", $results[0]['url']);
        $this->assertStringContainsString('query', $this->tool('search_anime', ['query' => 'k'], error: true));
    }

    public function test_the_list_can_be_filtered_and_is_only_your_own(): void
    {
        $short = $this->entry(['title_english' => 'Short One', 'episodes' => 12, 'status' => 'FINISHED'], ['status' => 'plan_to_watch', 'is_private' => true, 'notes' => 'From Sam']);
        $this->entry(['title_english' => 'Long One', 'episodes' => 200, 'status' => 'FINISHED'], ['status' => 'plan_to_watch']);
        $this->entry(['title_english' => 'Airing One', 'episodes' => 12, 'status' => 'RELEASING'], ['status' => 'watching']);
        $this->entry(['title_english' => 'Hidden One', 'episodes' => 12, 'status' => 'FINISHED', 'hidden_at' => now()], ['status' => 'plan_to_watch']);
        UserAnimeList::factory()->create(['anime_id' => $short->anime_id]);

        $this->assertSame(3, $this->tool('read_list')['total']);
        $found = $this->tool('read_list', ['list_status' => 'plan_to_watch', 'airing_status' => 'FINISHED', 'max_episodes' => 13]);

        $this->assertSame(1, $found['total']);
        $this->assertSame('Short One', $found['entries'][0]['title']);
        $this->assertSame('From Sam', $found['entries'][0]['notes']);
        $this->assertSame(['Long One'], array_column($this->tool('read_list', ['title' => 'long'])['entries'], 'title'));
        $this->assertStringContainsString('list status', $this->tool('read_list', ['list_status' => 'seen'], error: true));
    }

    public function test_a_title_is_added_and_then_changed_like_on_the_site(): void
    {
        $anime = Anime::factory()->finished()->create(['episodes' => 24]);

        $this->assertStringContainsString('Send list_status', $this->tool('save_to_list', ['anime_id' => $anime->id, 'score' => 9], error: true));

        $added = $this->tool('save_to_list', ['anime_id' => $anime->id, 'list_status' => 'watching', 'episodes_watched' => 3]);
        $this->assertSame('added', $added['saved']);

        $done = $this->tool('save_to_list', ['anime_id' => $anime->id, 'list_status' => 'completed', 'score' => 9]);
        $this->assertSame('updated', $done['saved']);
        $this->assertArrayNotHasKey('before', $added);
        $this->assertSame(['watching', 3], [$done['before']['list_status'], $done['before']['episodes_watched']]);
        $this->assertSame(24, $done['entry']['episodes_watched']);
        $this->assertSame(9, $done['entry']['score']);
        $this->assertNotNull($done['entry']['finished_on']);

        $this->tool('save_to_list', ['anime_id' => $anime->id, 'score' => 0]);
        $entry = $this->user->animeList()->sole();
        $this->assertSame(['completed', 0, 24], [$entry->status, (int) $entry->score, $entry->progress]);
    }

    public function test_apps_are_told_that_saving_can_overwrite(): void
    {
        $token = $this->connect($this->register())['access_token'];
        $tools = collect($this->rpc('tools/list', token: $token)->assertOk()->json('result.tools'))->keyBy('name');

        $this->assertTrue($tools['save_to_list']['annotations']['destructiveHint']);
    }

    public function test_wrong_values_change_nothing(): void
    {
        $anime = Anime::factory()->create(['episodes' => 12]);
        $adult = Anime::factory()->create(['is_adult' => true]);
        $this->tool('save_to_list', ['anime_id' => $anime->id, 'list_status' => 'watching', 'score' => 5]);

        foreach ([['score' => 11], ['episodes_watched' => 13], ['list_status' => 'seen'], ['notes' => str_repeat('x', 2001)], []] as $wrong) {
            $this->tool('save_to_list', ['anime_id' => $anime->id, ...$wrong], error: true);
        }
        $this->tool('save_to_list', ['anime_id' => $adult->id, 'list_status' => 'watching'], error: true);
        $this->tool('save_to_list', ['anime_id' => 999999, 'list_status' => 'watching'], error: true);

        $entry = $this->user->animeList()->sole();
        $this->assertSame(['watching', 5, 0], [$entry->status, (int) $entry->score, $entry->progress]);
    }

    // ---- helpers ----

    private function register(): string
    {
        return $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [self::CALLBACK]])->assertCreated()->json('client_id');
    }

    /** @return array{0: string, 1: string} the verifier and the address the app opens */
    private function authorizeUrl(string $client, string $redirect = self::CALLBACK): array
    {
        $verifier = bin2hex(random_bytes(32));

        return [$verifier, '/oauth/authorize?'.http_build_query([
            'client_id' => $client,
            'redirect_uri' => $redirect,
            'response_type' => 'code',
            'scope' => 'mcp:use',
            'state' => 'state-1',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ])];
    }

    private function exchange(string $client, string $code, string $verifier): TestResponse
    {
        return $this->post('/oauth/token', [
            'grant_type' => 'authorization_code', 'client_id' => $client, 'redirect_uri' => self::CALLBACK, 'code' => $code, 'code_verifier' => $verifier,
        ]);
    }

    /** @return array{access_token: string, refresh_token: string} */
    private function connect(string $client, array $answer = []): array
    {
        [$verifier, $url] = $this->authorizeUrl($client);
        $page = $this->actingAs($this->user, 'web')->get($url);
        $location = $this->post('/oauth/authorize', ['auth_token' => $page->inertiaProps('authToken'), ...$answer])->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $tokens = $this->exchange($client, $query['code'], $verifier)->assertOk()->json();
        $this->app['auth']->forgetGuards();

        return $tokens;
    }

    /** @param  array<string, mixed>  $params */
    private function rpc(string $method, array $params = [], ?string $token = null): TestResponse
    {
        Auth::forgetGuards();

        return $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params], array_filter([
            'Accept' => 'application/json, text/event-stream',
            'Authorization' => $token !== null ? "Bearer {$token}" : null,
        ]));
    }

    private ?string $toolToken = null;

    /** @param  array<string, mixed>  $arguments */
    private function tool(string $name, array $arguments = [], bool $error = false): array|string
    {
        $this->toolToken ??= $this->connect($this->register())['access_token'];
        $result = $this->rpc('tools/call', ['name' => $name, 'arguments' => (object) $arguments], $this->toolToken)->assertOk()->json('result');
        $text = $result['content'][0]['text'] ?? '';
        $this->assertSame($error, $result['isError'] ?? false, $text);

        return $error ? $text : json_decode($text, true, flags: JSON_THROW_ON_ERROR);
    }

    /** @param  array{access_token: string, refresh_token: string}  $tokens */
    private function assertEnded(string $client, array $tokens): void
    {
        $this->app['auth']->forgetGuards();
        $this->rpc('ping', token: $tokens['access_token'])->assertUnauthorized();
        $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $client, 'refresh_token' => $tokens['refresh_token']])->assertStatus(400);
    }

    /**
     * @param  array<string, mixed>  $anime
     * @param  array<string, mixed>  $entry
     */
    private function entry(array $anime, array $entry): UserAnimeList
    {
        return UserAnimeList::factory()->create(['user_id' => $this->user->id, 'anime_id' => Anime::factory()->create($anime)->id, ...$entry]);
    }
}
