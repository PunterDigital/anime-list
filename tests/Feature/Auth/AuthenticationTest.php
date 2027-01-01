<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\FeatureFlagService;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
    }

    public function test_users_can_authenticate_with_correct_credentials(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('home'));
    }

    public function test_users_cannot_authenticate_with_wrong_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_authenticated_users_can_log_out(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect(route('home'));
    }

    public function test_guests_cannot_access_the_list_page(): void
    {
        $response = $this->get('/list');

        $response->assertRedirect('/login');
    }

    // Production allows 5 auth requests a minute per IP and per email; only the
    // E2E servers raise it (AUTH_THROTTLE_PER_MINUTE, card 4479).
    public function test_the_sixth_login_attempt_in_a_minute_is_throttled(): void
    {
        $this->assertSame(5, config('auth.throttle_per_minute'));

        for ($i = 1; $i <= 5; $i++) {
            $this->post('/login', ['email' => "user{$i}@example.com", 'password' => 'wrong'])
                ->assertStatus(302);
        }

        // Card 6687: the form says so, instead of a bare 429 page over it.
        $response = $this->from('/login?redirect=/anime')
            ->post('/login', ['email' => 'user6@example.com', 'password' => 'wrong'])
            ->assertRedirect('/login?redirect=/anime')
            ->assertSessionHasErrors('throttle');
        $this->assertMatchesRegularExpression(
            '/^Too many tries\. Please wait \d+ seconds and try again\.$/',
            $response->baseResponse->getSession()->get('errors')->first('throttle'),
        );
        $this->assertGreaterThan(0, (int) $response->headers->get('Retry-After'));
    }

    public function test_the_right_password_doesnt_get_past_the_limit(): void
    {
        $user = User::factory()->create();

        for ($i = 1; $i <= 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('throttle');
        $this->assertGuest();
    }

    public function test_somebody_elses_tries_dont_keep_you_out(): void
    {
        $user = User::factory()->create();
        for ($i = 1; $i <= 6; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.6'])
            ->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }

    public function test_guesses_from_many_addresses_at_one_account_are_slowed_down(): void
    {
        $user = User::factory()->create();
        $try = fn (int $i, string $password) => $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$i}"])
            ->postJson('/api/v1/auth/token', ['email' => $user->email, 'password' => $password, 'device_name' => 'x']);

        // Good ones don't count (403: the API is off for this account).
        for ($i = 1; $i <= 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$i}"])->post('/login', ['email' => $user->email, 'password' => 'password']);
            $this->post('/logout');
        }
        for ($i = 11; $i <= 40; $i++) {
            $try($i, 'wrong')->assertUnprocessable();
        }
        $try(41, 'wrong')->assertTooManyRequests();

        $this->travel(61)->seconds();
        $try(42, 'wrong')->assertUnprocessable();
    }

    public function test_requests_with_a_wrong_token_are_counted_and_good_ones_are_not(): void
    {
        app(FeatureFlagService::class)->setGlobalStatus('public-api', 'everyone');
        $token = User::factory()->create()->createToken('x')->plainTextToken;
        $get = fn (string $bearer) => tap($this->getJson('/api/v1/user', ['Authorization' => "Bearer {$bearer}"]), fn () => $this->app['auth']->forgetGuards());

        $get($token)->assertOk();
        for ($i = 1; $i <= 120; $i++) {
            $get('wrong')->assertUnauthorized();
        }
        $get('wrong')->assertTooManyRequests()->assertHeader('Retry-After');

        // Only that address, and only for a minute.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9']);
        $get($token)->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
        $this->travel(61)->seconds();
        $get($token)->assertOk();
    }

    public function test_the_sixth_sign_up_in_a_minute_says_so_on_the_form(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->post('/register', ['email' => "user{$i}@example.com"])->assertSessionHasErrors('name');
        }

        $this->from('/register')->post('/register', ['email' => 'user6@example.com'])
            ->assertRedirect('/register')
            ->assertSessionHasErrors('throttle')
            ->assertSessionDoesntHaveErrors('name');
    }

    public function test_the_api_keeps_answering_429(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->post('/api/v1/auth/token', ['email' => "user{$i}@example.com", 'password' => 'wrong', 'device_name' => 'x']);
        }

        $this->postJson('/api/v1/auth/token', ['email' => 'user6@example.com', 'password' => 'wrong', 'device_name' => 'x'])
            ->assertStatus(429)
            ->assertHeader('Retry-After');
    }

    public function test_the_email_can_be_typed_in_any_case(): void
    {
        $user = User::factory()->create(['email' => 'Sam.Test@Example.com']);
        $this->assertSame('sam.test@example.com', $user->fresh()->email);

        $this->post('/login', ['email' => 'SAM.test@example.com', 'password' => 'password'])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_broken_email_field_is_an_error_and_not_a_crash(): void
    {
        $this->post('/login', ['email' => ['x'], 'password' => 'password'])->assertSessionHasErrors('email');
        $this->post('/register', ['email' => ['x']])->assertSessionHasErrors('email');
    }

    public function test_keep_me_signed_in_is_only_for_those_who_ask(): void
    {
        $user = User::factory()->create();
        $cookie = Auth::guard('web')->getRecallerName();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertCookieMissing($cookie);
        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => true])->assertCookie($cookie);
    }

    // Card 6689: "Keep me signed in" must not outlive the password.
    public function test_a_password_change_ends_keep_me_signed_in_in_other_browsers_only(): void
    {
        $user = User::factory()->create();
        $cookie = Auth::guard('web')->getRecallerName();
        $login = fn () => $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => true])
            ->getCookie($cookie)->getValue();

        $other = $login();
        $this->freshBrowser();
        $this->withCookie($cookie, $other)->get('/settings')->assertOk();

        $this->freshBrowser();
        $mine = $login();
        $changed = $this->withCookie($cookie, $mine)->patch('/settings/password', [
            'current_password' => 'password',
            'password' => 'a-new-password',
            'password_confirmation' => 'a-new-password',
        ])->assertSessionHasNoErrors()->getCookie($cookie);
        $this->assertNotNull($changed, 'This browser gets a new cookie.');
        $this->get('/settings')->assertOk();

        $this->freshBrowser();
        $this->withCookie($cookie, $changed->getValue())->get('/settings')->assertOk();

        $this->freshBrowser();
        $this->withCookie($cookie, $other)->get('/settings')->assertRedirect('/login');
    }

    /** The same visitor's next browser: no session, nobody signed in. */
    private function freshBrowser(): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->defaultCookies = [];
    }

    /** Card 7140: what the browser keeps in its history. */
    public function test_pages_of_a_signed_in_person_are_encrypted_in_the_history_until_they_sign_out(): void
    {
        $this->assertArrayNotHasKey('encryptHistory', $this->get('/terms')->viewData('page'));

        $this->actingAs(User::factory()->create());
        $this->assertTrue($this->get('/terms')->viewData('page')['encryptHistory']);

        $this->post('/logout')->assertRedirect('/');
        $page = $this->get('/terms')->viewData('page');
        $this->assertTrue($page['clearHistory']);
        $this->assertArrayNotHasKey('encryptHistory', $page);
        $this->assertArrayNotHasKey('clearHistory', $this->get('/terms')->viewData('page'));
    }
}
