<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FeatureFlagService;
use App\Support\ExtensionSignIn;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Card 7098: the Chrome extension gets a token through the site, never a password.
 */
class ExtensionSignInTest extends TestCase
{
    private const STATE = 'state-of-this-sign-in';

    private User $user;

    private string $verifier;

    private string $ours;

    protected function setUp(): void
    {
        parent::setUp();

        app(FeatureFlagService::class)->setGlobalStatus('public-api', 'everyone');
        $this->user = User::factory()->create();
        $this->verifier = str_repeat('v', 43);
        $this->ours = 'https://'.config('extension.ids.stable').'.chromiumapp.org/';
    }

    public function test_a_guest_signs_in_or_up_first_and_comes_back(): void
    {
        $url = '/extension/connect?'.http_build_query($this->asked());

        $this->get($url)->assertRedirect(route('login', ['redirect' => $url]));
        $this->post('/login', ['email' => $this->user->email, 'password' => 'password', 'redirect' => $url])->assertRedirect($url);
    }

    public function test_the_page_says_which_account_it_is(): void
    {
        $this->actingAs($this->user)->get('/extension/connect?'.http_build_query($this->asked()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('ConnectExtensionPage')
                ->where('account', $this->user->email)
                ->where('asked', $this->asked())
                ->where('cancelUrl', $this->ours.'?error=access_denied&state='.self::STATE));
        $this->assertSame(0, $this->user->tokens()->count());
    }

    public function test_approving_gives_a_token_that_works_and_is_in_settings(): void
    {
        $token = $this->exchange($this->approve())->assertCreated()
            ->assertJsonPath('device_name', 'Chrome Extension')
            ->assertJsonPath('user.username', $this->user->username)
            ->json('token');

        $this->actingAs($this->user)->get('/settings')
            ->assertInertia(fn ($page) => $page->has('apiTokens', 1)->where('apiTokens.0.name', 'Chrome Extension'));

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/user', ['Authorization' => "Bearer {$token}"])->assertOk();
        $this->deleteJson('/api/v1/auth/token', [], ['Authorization' => "Bearer {$token}"])->assertNoContent();
        $this->assertSame(0, $this->user->tokens()->count());
    }

    public function test_a_code_works_once(): void
    {
        $code = $this->approve();

        $this->exchange($code)->assertCreated();
        $this->exchange($code)->assertStatus(400);
        $this->assertSame(1, $this->user->tokens()->count());
    }

    public function test_a_code_ends_after_a_minute(): void
    {
        $code = $this->approve();
        $this->travel(ExtensionSignIn::SECONDS + 1)->seconds();

        $this->exchange($code)->assertStatus(400);
    }

    public function test_a_wrong_verifier_or_extension_uses_the_code_up(): void
    {
        $dev = 'https://'.config('extension.ids.dev').'.chromiumapp.org/';

        foreach ([['code_verifier' => str_repeat('x', 43)], ['redirect_uri' => $dev]] as $wrong) {
            $code = $this->approve();
            $this->exchange($code, $wrong)->assertStatus(400);
            $this->exchange($code)->assertStatus(400);
        }

        $this->postJson('/extension/token', [])->assertStatus(422);
        $this->assertSame(0, $this->user->tokens()->count());
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function notOurs(): array
    {
        return [
            'another extension' => [['redirect_uri' => 'https://'.str_repeat('a', 32).'.chromiumapp.org/']],
            'a site' => [['redirect_uri' => 'https://evil.example/']],
            'a longer address' => [['redirect_uri' => 'https://lpgoikcbfpecpdodojallnakbikcnjpe.chromiumapp.org/x']],
            'no address' => [['redirect_uri' => null]],
            'a list' => [['redirect_uri' => ['https://lpgoikcbfpecpdodojallnakbikcnjpe.chromiumapp.org/']]],
            'no challenge' => [['code_challenge' => '']],
            'a plain challenge' => [['code_challenge' => 'short']],
            'no state' => [['state' => '']],
        ];
    }

    /** @param  array<string, mixed>  $wrong */
    #[DataProvider('notOurs')]
    public function test_anything_else_is_refused_without_a_redirect(array $wrong): void
    {
        $asked = [...$this->asked(), ...$wrong];

        $this->get('/extension/connect?'.http_build_query($asked))->assertNotFound();
        $this->actingAs($this->user)->get('/extension/connect?'.http_build_query($asked))->assertNotFound();
        $this->post('/extension/connect', $asked)->assertNotFound();
    }

    public function test_approving_needs_an_account_that_may_use_the_api(): void
    {
        $this->post('/extension/connect', $this->asked())->assertRedirect(route('login'));

        $code = $this->approve();
        app(FeatureFlagService::class)->setGlobalStatus('public-api', 'nobody');
        $this->exchange($code)->assertStatus(400);
        $this->actingAs($this->user)->post('/extension/connect', $this->asked())->assertForbidden();
    }

    public function test_trying_codes_is_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->exchange('guess')->assertStatus(400);
        }

        $this->exchange('guess')->assertTooManyRequests();
    }

    public function test_the_ids_are_those_of_the_extension(): void
    {
        $keys = json_decode((string) file_get_contents(base_path('chrome-extension/keys.json')), true);

        $this->assertSame(config('extension.ids'), array_map(fn (array $key) => $key['id'], $keys));
    }

    /** @return array{redirect_uri: string, code_challenge: string, state: string} */
    private function asked(): array
    {
        return [
            'redirect_uri' => $this->ours,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $this->verifier, true)), '+/', '-_'), '='),
            'state' => self::STATE,
        ];
    }

    private function approve(): string
    {
        $location = (string) $this->actingAs($this->user)->post('/extension/connect', $this->asked())->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith($this->ours.'?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $answer);
        $this->assertSame(self::STATE, $answer['state']);
        $this->app['auth']->forgetGuards();

        return $answer['code'];
    }

    /** @param  array<string, string>  $change */
    private function exchange(string $code, array $change = []): TestResponse
    {
        return $this->postJson('/extension/token', ['code' => $code, 'code_verifier' => $this->verifier, 'redirect_uri' => $this->ours, ...$change]);
    }
}
