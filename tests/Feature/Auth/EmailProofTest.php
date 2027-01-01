<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\EnsureEmailIsVerified;
use App\Mail\AddressHasAccount;
use App\Mail\ConfirmEmailAddress;
use App\Mail\EmailChangeStarted;
use App\Models\Anime;
use App\Models\User;
use App\Models\UserAnimeList;
use App\Services\AnimeRatingService;
use App\Services\FeatureFlagService;
use App\Services\SiteStatsService;
use App\Support\EmailProof;
use App\Support\OutsideScripts;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Card 7150. */
class EmailProofTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->flag('everyone');
    }

    public function test_a_sign_up_gets_a_link_and_can_sign_in_right_away(): void
    {
        $this->signUp()->assertRedirect(route('verification.notice'));
        $this->assertGuest();

        $user = User::firstWhere('username', 'test_user');
        $this->assertNotNull($user->email_unverified_since);
        $this->assertNull($user->email_verified_at);
        Mail::assertQueued(ConfirmEmailAddress::class, fn (ConfirmEmailAddress $mail) => $mail->hasTo('test@example.com'));
        $this->get('/verify-email')->assertInertia(fn ($page) => $page->component('ConfirmEmailPage')
            ->where('sentTo', 'test@example.com')->where('signedIn', false)->where('redirect', '/schedule'));

        $this->post('/login', ['email' => 'test@example.com', 'password' => 'password-123'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
        $this->get('/settings')->assertInertia(fn ($page) => $page->where('emailProof.missing', true));
    }

    public function test_an_address_with_an_account_gets_the_same_answer(): void
    {
        $owner = User::factory()->create(['email' => 'test@example.com']);

        $this->signUp()->assertRedirect(route('verification.notice'))->assertSessionHasNoErrors();
        $this->assertGuest();
        $this->assertSame(1, User::count());
        $this->get('/verify-email')->assertInertia(fn ($page) => $page->where('sentTo', 'test@example.com')->where('signedIn', false));
        Mail::assertQueued(AddressHasAccount::class, fn (AddressHasAccount $mail) => $mail->hasTo($owner->email));
        Mail::assertNotQueued(ConfirmEmailAddress::class);

        // Not a way to fill somebody's inbox.
        for ($i = 0; $i < 4; $i++) {
            $this->signUp();
        }
        Mail::assertQueued(AddressHasAccount::class, 3);
    }

    public function test_the_link_confirms_the_address_of_the_account_that_is_signed_in(): void
    {
        $user = $this->unconfirmed();
        $link = $this->path(EmailProof::link($user, $user->email));

        // A guest signs in first and comes back.
        $this->get($link)->assertRedirect(route('login', ['redirect' => $link]));
        $this->assertNotNull($user->fresh()->email_unverified_since);

        // The owner of the address doesn't confirm a stranger's account by opening it.
        $this->actingAs(User::factory()->create())->get($link)->assertRedirect(route('settings'));
        $this->assertNotNull($user->fresh()->email_unverified_since);

        $this->actingAs($user)->get($link)->assertRedirect(route('home'));
        $this->assertNull($user->fresh()->email_unverified_since);
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->actingAs($user->fresh())->get($link)->assertRedirect(route('home'));
    }

    public function test_the_page_has_no_outside_scripts(): void
    {
        $this->assertFalse(OutsideScripts::allowedOn('ConfirmEmailPage'));
    }

    public function test_an_expired_or_changed_link_does_nothing(): void
    {
        $user = $this->unconfirmed();
        $link = $this->path(EmailProof::link($user, $user->email));
        $forOther = $this->path(EmailProof::link($user, 'other@example.com'));

        $this->actingAs($user);
        $this->get($link.'x')->assertRedirect(route('verification.notice'));
        $this->get($forOther)->assertRedirect(route('verification.notice'));
        $this->travel(EmailProof::LINK_HOURS + 1)->hours();
        $this->get($link)->assertRedirect(route('verification.notice'));
        $this->assertNotNull($user->fresh()->email_unverified_since);

        $this->post('/verify-email')->assertSessionHasNoErrors();
        Mail::assertQueued(ConfirmEmailAddress::class, 1);
        $this->post('/verify-email');
        $this->post('/verify-email');
        $this->post('/verify-email')->assertSessionHasErrors('throttle');
        Mail::assertQueued(ConfirmEmailAddress::class, 3);
    }

    /** Nobody from before the flag loses anything, and most of them never confirmed an address. */
    #[DataProvider('accounts')]
    public function test_only_an_unconfirmed_sign_up_waits_for_new_ways_in(?string $since, string $flag, bool $waits): void
    {
        $this->flag($flag);
        $user = User::factory()->create(['email_verified_at' => null, 'password' => 'password-123']);
        $user->forceFill(['email_unverified_since' => $since])->save();
        app(FeatureFlagService::class)->setGlobalStatus('public-api', 'everyone');
        app(FeatureFlagService::class)->setGlobalStatus('company-pages', 'everyone');

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

        $token = $this->post('/settings/api-tokens', ['name' => 'Mine', 'abilities' => ['list:read']]);
        $waits ? $token->assertRedirect(route('verification.notice')) : $token->assertSessionHasNoErrors();
        $this->assertSame($waits ? 0 : 1, $user->tokens()->count());

        $passkey = $this->getJson(route('settings.passkeys.options'));
        $waits ? $passkey->assertForbidden()->assertJson(['message' => EnsureEmailIsVerified::MESSAGE]) : $passkey->assertOk();

        $api = $this->postJson('/api/v1/auth/token', ['email' => $user->email, 'password' => 'password-123', 'device_name' => 'Test']);
        $waits ? $api->assertForbidden() : $api->assertSuccessful();

        // McpTest connects an app with an account like the others.
        if ($waits) {
            $this->get('/oauth/authorize?client_id=none')->assertRedirect(route('verification.notice'));
        }
        $extension = $this->get('/extension/connect');
        $waits ? $extension->assertRedirect(route('verification.notice')) : $this->assertFalse($extension->isRedirect(route('verification.notice')));

        $this->get('/contact')->assertInertia(fn ($page) => $page->where('requiresCaptcha', $waits));
        // Keeping a list always works.
        $this->get('/settings')->assertOk();
    }

    /** @return iterable<string, array{?string, string, bool}> */
    public static function accounts(): iterable
    {
        yield 'from before, never confirmed' => [null, 'everyone', false];
        yield 'new and not confirmed' => ['2027-01-01 12:00:00', 'everyone', true];
        yield 'flag off again' => ['2027-01-01 12:00:00', 'nobody', false];
    }

    public function test_scores_count_once_the_address_is_confirmed(): void
    {
        $anime = Anime::factory()->create();
        $users = User::factory()->count(AnimeRatingService::MIN_RATINGS - 1)->create(['email_verified_at' => null]);
        $new = $this->unconfirmed();
        foreach ([...$users, $new] as $user) {
            UserAnimeList::factory()->create(['user_id' => $user->id, 'anime_id' => $anime->id, 'score' => 8]);
        }
        $rating = fn (): ?array => app(AnimeRatingService::class)->forAnime($anime->id);
        $entries = fn (): int => app(SiteStatsService::class)->get()['totals']['entries'];

        $this->assertNull($rating());
        $this->assertSame($users->count(), $entries());

        $this->actingAs($new)->get($this->path(EmailProof::link($new, $new->email)));

        $this->assertSame($users->count() + 1, $rating()['count']);
        $this->assertSame($users->count() + 1, $entries());
    }

    public function test_a_new_address_waits_for_its_link_and_the_old_one_hears_about_it(): void
    {
        $user = User::factory()->create(['email' => 'old@example.com', 'email_verified_at' => null]);

        $this->changeEmail($user, 'new@example.com')->assertSessionHasNoErrors();
        $this->assertSame(['old@example.com', 'new@example.com', 'New Name'], [$user->fresh()->email, $user->fresh()->pending_email, $user->fresh()->name]);
        Mail::assertQueued(ConfirmEmailAddress::class, fn (ConfirmEmailAddress $mail) => $mail->hasTo('new@example.com'));
        Mail::assertQueued(EmailChangeStarted::class, fn (EmailChangeStarted $mail) => $mail->hasTo('old@example.com'));
        $this->get('/settings')->assertInertia(fn ($page) => $page->where('emailProof.new_address', 'new@example.com')->where('emailProof.missing', false));

        $this->get($this->path(EmailProof::link($user, 'new@example.com')))->assertRedirect(route('settings'));
        $this->assertSame(['new@example.com', null], [$user->fresh()->email, $user->fresh()->pending_email]);
    }

    public function test_a_change_can_be_stopped(): void
    {
        $user = User::factory()->create(['email' => 'old@example.com']);
        $link = $this->path(EmailProof::link($user, 'new@example.com'));

        $this->changeEmail($user, 'new@example.com');
        $this->delete('/settings/pending-email')->assertSessionHasNoErrors();
        $this->get($link);
        $this->assertSame('old@example.com', $user->fresh()->email);

        // A new password stops it too.
        $this->changeEmail($user->fresh(), 'new@example.com');
        $this->assertNotNull($user->fresh()->pending_email);
        $this->patch('/settings/password', ['current_password' => 'password', 'password' => 'another-secret-9', 'password_confirmation' => 'another-secret-9'])
            ->assertSessionHasNoErrors();
        $this->assertNull($user->fresh()->pending_email);
    }

    public function test_a_change_to_an_address_with_an_account_says_nothing_here(): void
    {
        $owner = User::factory()->create(['email' => 'taken@example.com']);
        $user = User::factory()->create(['email' => 'old@example.com']);

        $free = $this->changeEmail($user, 'free@example.com')->getSession()->get('message');
        $taken = $this->changeEmail($user->fresh(), 'taken@example.com')->assertSessionHasNoErrors()->getSession()->get('message');

        $this->assertSame($free, $taken);
        Mail::assertQueued(AddressHasAccount::class, fn (AddressHasAccount $mail) => $mail->hasTo($owner->email));
        $this->get($this->path(EmailProof::link($user, 'taken@example.com')));
        $this->assertSame(['old@example.com', null], [$user->fresh()->email, $user->fresh()->pending_email]);
    }

    public function test_a_password_reset_is_proof_and_ends_a_change(): void
    {
        $user = $this->unconfirmed();
        $user->forceFill(['pending_email' => 'new@example.com'])->save();

        $this->post('/reset-password', [
            'token' => Password::createToken($user), 'email' => $user->email,
            'password' => 'another-secret-9', 'password_confirmation' => 'another-secret-9',
        ])->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame([null, null], [$user->email_unverified_since, $user->pending_email]);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_with_the_flag_off_everything_is_as_before(): void
    {
        $this->flag('nobody');

        $this->signUp()->assertRedirect('/schedule');
        $user = User::firstWhere('username', 'test_user');
        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->email_unverified_since);

        $this->changeEmail($user, 'new@example.com', 'password-123')->assertSessionHasNoErrors();
        $this->assertSame('new@example.com', $user->fresh()->email);
        User::factory()->create(['email' => 'taken@example.com']);
        $this->changeEmail($user->fresh(), 'taken@example.com', 'password-123')->assertSessionHasErrors('email');
        Mail::assertNothingQueued();
    }

    public function test_the_emails_read_well(): void
    {
        (new ConfirmEmailAddress('sam', 'https://example.com/verify-email/1/x?a=1&b=2'))->assertSeeInHtml('sam')->assertSeeInText('https://example.com/verify-email/1/x?a=1&b=2');
        (new AddressHasAccount('https://example.com/login', 'https://example.com/contact'))->assertSeeInHtml('https://example.com/contact');
        (new EmailChangeStarted('sam', '[x](https://evil.example)@example.com', 'https://example.com/settings'))
            ->assertDontSeeInHtml('href="https://evil.example"', false);
    }

    private function flag(string $status): void
    {
        app(FeatureFlagService::class)->setGlobalStatus(EmailProof::FLAG, $status);
    }

    private function unconfirmed(): User
    {
        $user = User::factory()->create(['email_verified_at' => null]);
        $user->forceFill(['email_unverified_since' => now()])->save();

        return $user;
    }

    private function signUp(): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.random_int(1, 250)])->post('/register', [
            'name' => 'Test User', 'username' => 'test_user', 'email' => 'Test@Example.com',
            'password' => 'password-123', 'password_confirmation' => 'password-123', 'redirect' => '/schedule',
        ]);
    }

    private function changeEmail(User $user, string $email, string $password = 'password'): TestResponse
    {
        return $this->actingAs($user)->from('/settings')->patch('/settings/profile', [
            'name' => 'New Name', 'username' => 'user_'.$user->id, 'email' => $email,
            'timezone' => 'UTC', 'list_is_public' => true, 'current_password' => $password,
        ]);
    }

    private function path(string $url): string
    {
        return substr($url, strlen(rtrim((string) config('app.url'), '/')));
    }
}
