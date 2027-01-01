<?php

namespace Tests\Feature\Auth;

use App\Jobs\SendPasswordResetLink;
use App\Models\User;
use App\Support\MailDelivery;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\Support\RegistersPasskeys;
use Tests\TestCase;

/**
 * "Forgot password?" (card 6669).
 */
class PasswordResetTest extends TestCase
{
    use RegistersPasskeys;

    public function test_the_link_in_the_email_sets_a_new_password(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'sam@example.com']);

        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'Sam@Example.com'])
            ->assertRedirect('/forgot-password')
            ->assertSessionHasNoErrors();

        $link = $this->linkSentTo($user);
        $this->assertStringStartsWith(config('app.url').'/reset-password/', $link);

        $token = null;
        $this->get($link)->assertOk()->assertInertia(function (Assert $page) use (&$token) {
            $page->component('ResetPasswordPage')->where('email', 'sam@example.com');
            $token = $page->toArray()['props']['token'];
        });

        $this->post('/reset-password', $this->newPassword($token))
            ->assertRedirect(route('login'))
            ->assertSessionHas('message', 'Your password is changed. Sign in with the new one.');

        $this->assertTrue(Hash::check('a-new-password', $user->fresh()->password));

        // Once only.
        $this->post('/reset-password', $this->newPassword($token))->assertSessionHasErrors('token');

        $this->post('/login', ['email' => 'sam@example.com', 'password' => 'a-new-password']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_known_and_unknown_addresses_get_the_same_answer(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'known@example.com']);

        foreach (['known@example.com', 'unknown@example.com'] as $email) {
            $response = $this->from('/forgot-password')->post('/forgot-password', ['email' => $email]);
            $answers[] = [$response->status(), $response->headers->get('Location'), $response->getContent(), session('errors'), session('message')];
        }

        $this->assertSame($answers[0], $answers[1]);
        Notification::assertSentToTimes($user, ResetPassword::class, 1);
        Notification::assertCount(1);
    }

    public function test_the_address_is_looked_up_outside_the_request(): void
    {
        Queue::fake();
        User::factory()->create(['email' => 'known@example.com']);

        $this->post('/forgot-password', ['email' => 'known@example.com']);
        $this->post('/forgot-password', ['email' => 'unknown@example.com']);

        Queue::assertPushed(SendPasswordResetLink::class, 2);
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_a_wrong_link_gets_one_answer_whatever_the_address(): void
    {
        User::factory()->create(['email' => 'known@example.com']);

        foreach (['known@example.com', 'unknown@example.com'] as $email) {
            $this->post('/reset-password', ['email' => $email] + $this->newPassword('wrong'))
                ->assertSessionHasErrors(['token' => 'This link has expired or was already used. Ask for a new one.'])
                ->assertSessionDoesntHaveErrors('email');
        }
    }

    public function test_the_link_stops_working_after_an_hour(): void
    {
        $user = User::factory()->create(['email' => 'sam@example.com']);
        $token = Password::createToken($user);

        $this->travel(61)->minutes();
        $this->post('/reset-password', $this->newPassword($token))->assertSessionHasErrors('token');
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_a_common_password_is_refused_and_the_link_still_works(): void
    {
        $token = Password::createToken(User::factory()->create(['email' => 'sam@example.com']));

        $this->post('/reset-password', ['password' => 'password1', 'password_confirmation' => 'password1'] + $this->newPassword($token))
            ->assertSessionHasErrors('password');
        $this->post('/reset-password', $this->newPassword($token))->assertRedirect(route('login'));
    }

    public function test_a_reset_signs_other_browsers_out_and_revokes_api_tokens(): void
    {
        $user = User::factory()->create(['email' => 'sam@example.com']);
        $user->createToken('Chrome Extension');
        $oldHash = $user->getAuthPassword();
        $remembered = Auth::guard('web')->getRecallerName();
        $cookie = $this->post('/login', ['email' => 'sam@example.com', 'password' => 'password', 'remember' => true])
            ->getCookie($remembered)->getValue();

        // The link also works in the browser that is still signed in, which is then signed out.
        $this->post('/reset-password', $this->newPassword(Password::createToken($user)))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame(0, $user->tokens()->count());

        // Another browser, with a session from before the reset.
        $this->actingAs($user->fresh())
            ->withSession(['password_hash_web' => $oldHash])
            ->get('/settings')
            ->assertRedirect(route('login'));

        // And one with "Keep me signed in".
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->withCookie($remembered, $cookie)->get('/settings')->assertRedirect(route('login'));
    }

    public function test_a_reset_removes_the_accounts_passkeys_and_says_so(): void
    {
        $user = User::factory()->create(['email' => 'sam@example.com']);
        $someoneElse = User::factory()->create();
        $passkey = $this->registerPasskey($user);
        $this->registerPasskey($someoneElse);
        Auth::guard('web')->logout();

        $this->post('/reset-password', $this->newPassword(Password::createToken($user)))
            ->assertRedirect(route('login'))
            ->assertSessionHas('message', 'Your password is changed and your passkeys are removed. Sign in with the new password, then add your passkey again in Settings.');

        $this->assertSame(0, $user->passkeys()->count());
        $this->assertSame(1, $someoneElse->passkeys()->count());

        $this->signInWith($passkey)->assertUnprocessable();
        $this->assertGuest();
    }

    public function test_a_failed_reset_keeps_the_passkeys(): void
    {
        $user = User::factory()->create(['email' => 'sam@example.com']);
        $this->registerPasskey($user);
        Auth::guard('web')->logout();

        $this->post('/reset-password', $this->newPassword('wrong'))->assertSessionHasErrors('token');

        $this->assertSame(1, $user->passkeys()->count());
    }

    public function test_asking_is_limited_per_ip_and_apart_from_signing_in(): void
    {
        Queue::fake();

        for ($i = 1; $i <= 5; $i++) {
            $this->post('/login', ['email' => 'sam@example.com', 'password' => 'wrong']);
        }
        // Five a minute, whatever the address.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.7']);
        for ($i = 1; $i <= 5; $i++) {
            $this->post('/forgot-password', ['email' => "user{$i}@example.com"])->assertSessionHasNoErrors();
        }
        $this->post('/forgot-password', ['email' => 'user6@example.com'])->assertSessionHasErrors('throttle');
    }

    public function test_an_address_gets_one_link_at_a_time_and_is_never_refused(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'sam@example.com']);
        $ask = fn (int $i) => $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
            ->post('/forgot-password', ['email' => 'sam@example.com'])->assertSessionHasNoErrors();

        for ($i = 1; $i <= 10; $i++) {
            $ask($i);
            $this->travel(5)->minutes();
        }
        Notification::assertSentToTimes($user, ResetPassword::class, 1);

        $this->travel(11)->minutes();
        $ask(11);
        Notification::assertSentToTimes($user, ResetPassword::class, 2);
    }

    public function test_a_live_site_without_mail_says_so_to_everyone(): void
    {
        Queue::fake();
        Log::spy();
        $this->app['env'] = 'production';
        config(['mail.default' => 'log']);
        User::factory()->create(['email' => 'known@example.com']);

        $this->get('/forgot-password')->assertInertia(fn (Assert $page) => $page->where('mailWorks', false));
        foreach (['known@example.com', 'unknown@example.com'] as $email) {
            $this->withoutMiddleware(PreventRequestForgery::class)
                ->post('/forgot-password', ['email' => $email])
                ->assertSessionHasErrors(['email' => "We can't send email at the moment. Please write to us on the contact page."]);
        }
        Queue::assertNothingPushed();
        Log::shouldHaveReceived('error')->twice();

        config(['mail.default' => 'smtp']);
        $this->get('/forgot-password')->assertInertia(fn (Assert $page) => $page->where('mailWorks', true));
    }

    /** Card 9109: the aws/aws-sdk-php package isn't installed. */
    public function test_a_mailer_without_its_package_doesnt_count_as_mail(): void
    {
        $this->app['env'] = 'production';
        config(['mail.mailers.both' => ['transport' => 'failover', 'mailers' => ['smtp', 'ses']]]);

        foreach (['ses' => false, 'both' => false, 'no-such-mailer' => false, 'smtp' => true] as $mailer => $works) {
            config(['mail.default' => $mailer]);
            $this->assertSame($works, MailDelivery::isSetUp(), $mailer);
        }
    }

    public function test_the_live_sites_link_is_https_and_ignores_the_host_header(): void
    {
        $this->app['env'] = 'production';
        config(['app.url' => 'http://anitrack.app']);
        $user = User::factory()->create(['email' => 'sam+list@example.com']);

        $this->get('http://evil.example/forgot-password');
        $url = (new ResetPassword('abc'))->toMail($user)->actionUrl;

        $this->assertSame('https://anitrack.app/reset-password/abc?email=sam%2Blist%40example.com', $url);
    }

    public function test_a_failed_send_can_be_tried_again_at_once(): void
    {
        $user = User::factory()->create(['email' => 'sam@example.com']);
        Mail::shouldReceive('mailer')->andThrow(new RuntimeException('smtp is down'));
        $this->app->instance('mail.manager', Mail::getFacadeRoot());

        try {
            (new SendPasswordResetLink('sam@example.com'))->handle();
            $this->fail('The failure must reach the queue.');
        } catch (RuntimeException $e) {
            $this->assertSame('smtp is down', $e->getMessage());
            $this->assertDatabaseCount('password_reset_tokens', 0);
        }
    }

    public function test_the_page_with_the_link_loads_no_google_script(): void
    {
        config(['analytics.ga_id' => 'G-TEST']);

        $this->get('/top')->assertSee('googletagmanager.com', false);
        $this->get('/reset-password/secret?email=sam@example.com')->assertOk()->assertDontSee('googletagmanager.com', false);
    }

    public function test_password_managers_find_the_change_page(): void
    {
        $this->get('/.well-known/change-password')->assertRedirect('/settings');
    }

    private function linkSentTo(User $user): string
    {
        $url = '';
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user, &$url) {
            $url = $notification->toMail($user)->actionUrl;

            return true;
        });

        return $url;
    }

    /**
     * @return array<string, string>
     */
    private function newPassword(string $token): array
    {
        return [
            'token' => $token,
            'email' => 'sam@example.com',
            'password' => 'a-new-password',
            'password_confirmation' => 'a-new-password',
        ];
    }
}
