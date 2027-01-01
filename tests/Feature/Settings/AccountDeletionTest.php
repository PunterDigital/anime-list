<?php

namespace Tests\Feature\Settings;

use App\Mail\AccountDeletionScheduled;
use App\Models\Anime;
use App\Models\AuditEvent;
use App\Models\BlogPost;
use App\Models\ContactMessage;
use App\Models\Playlist;
use App\Models\Recommendation;
use App\Models\RecommendationVote;
use App\Models\Role;
use App\Models\User;
use App\Models\UserAnimeList;
use App\Models\UserAnimeRecommendation;
use App\Services\AccountDeletionService;
use App\Services\AnimeRatingService;
use App\Services\FeatureFlagService;
use App\Support\SiteUrl;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\PersonalAccessToken;
use Mockery;
use RuntimeException;
use Tests\Support\RegistersPasskeys;
use Tests\TestCase;

/**
 * Card 6697: deleting your own account, bringing it back within 14 days, and the job that
 * erases it after that.
 */
class AccountDeletionTest extends TestCase
{
    use RegistersPasskeys;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['account-deletion', 'playlists', 'public-api'] as $flag) {
            app(FeatureFlagService::class)->setGlobalStatus($flag, 'everyone');
        }
    }

    public function test_closing_needs_the_password_and_the_flag(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->post('/settings/account/close', [])->assertSessionHasErrors('password');
        $this->post('/settings/account/close', ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->assertNotSoftDeleted($user);

        app(FeatureFlagService::class)->setGlobalStatus('account-deletion', 'nobody');
        $this->post('/settings/account/close', ['password' => 'password'])->assertNotFound();
        $this->getJson('/settings/account/passkey-options')->assertNotFound();
        $this->assertNotSoftDeleted($user);
    }

    public function test_guessing_the_password_is_limited(): void
    {
        $this->actingAs(User::factory()->create());

        for ($i = 0; $i < 6; $i++) {
            $this->post('/settings/account/close', ['password' => 'wrong'])->assertSessionHasErrors('password');
        }
        $this->post('/settings/account/close', ['password' => 'password'])->assertSessionHasErrors('throttle');
        $this->assertAuthenticated();
    }

    public function test_an_admin_account_cant_be_closed(): void
    {
        $admin = $this->actingAsAdmin();

        $this->post('/settings/account/close', ['password' => 'password'])->assertForbidden();
        $this->assertNotSoftDeleted($admin);
    }

    public function test_a_closed_account_is_gone_from_the_site_at_once(): void
    {
        $user = $this->fullAccount('leaver');
        $playlist = $user->playlists()->first();
        $token = $user->createToken('Extension')->plainTextToken;
        $guest = fn () => $this->app['auth']->forgetGuards();

        $this->get('/user/leaver')->assertOk();
        $this->get("/playlist/{$playlist->slug}")->assertOk();
        $this->withToken($token)->getJson('/api/v1/user')->assertOk();
        $this->assertStringContainsString('/user/leaver', $this->get('/sitemap.xml')->getContent());
        $guest();
        $this->flushHeaders();

        $this->travelTo('2026-12-25 12:00:00');
        $this->actingAs($user)->post('/settings/account/close', ['password' => 'password'])
            ->assertRedirect('/login')
            ->assertSessionHas('message', fn (string $message) => str_contains($message, 'Sign in before January 8, 2027'));
        $this->assertGuest('web');
        $this->assertSoftDeleted($user);
        $guest();

        $this->get('/user/leaver')->assertNotFound();
        $this->get('/user/leaver/list')->assertNotFound();
        $this->get("/playlist/{$playlist->slug}")->assertNotFound();
        $this->assertStringNotContainsString('/user/leaver', $this->get('/sitemap.xml')->getContent());
        $this->withToken($token)->getJson('/api/v1/user')->assertUnauthorized();
        $guest();
        $this->flushHeaders();
        $this->postJson('/api/v1/auth/token', ['email' => 'leaver@example.com', 'password' => 'password', 'device_name' => 'x'])->assertUnprocessable();
    }

    public function test_the_scores_stop_counting_and_count_again_after_coming_back(): void
    {
        $anime = Anime::factory()->create();
        UserAnimeList::factory()->count(9)->for($anime)->create(['score' => 5]);
        $user = User::factory()->create();
        UserAnimeList::factory()->for($user)->for($anime)->create(['score' => 10]);
        $rating = fn () => app(AnimeRatingService::class)->forAnime($anime->id);
        $this->assertSame(10, $rating()['count']);

        app(AccountDeletionService::class)->close($user);
        $this->assertNull($rating());

        app(AccountDeletionService::class)->restore($user->id);
        $this->assertSame(10, $rating()['count']);
    }

    public function test_every_other_browser_is_signed_out_and_stays_out_after_coming_back(): void
    {
        $user = User::factory()->create();
        $oldHash = $user->getAuthPassword();
        $cookie = Auth::guard('web')->getRecallerName();
        $remembered = $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => true])->getCookie($cookie)->getValue();
        DB::table('sessions')->insert(['id' => 'other', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->post('/settings/account/close', ['password' => 'password'])->assertRedirect('/login');
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);

        app(AccountDeletionService::class)->restore($user->id);
        $user->refresh();
        $this->assertTrue(Hash::check('password', $user->password));

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->withCookie($cookie, $remembered)->get('/settings')->assertRedirect('/login');

        $this->defaultCookies = [];
        $this->actingAs($user)->withSession(['password_hash_web' => $oldHash])->get('/settings')->assertRedirect('/login');
    }

    public function test_signing_in_within_the_14_days_offers_to_bring_everything_back(): void
    {
        $user = $this->fullAccount('regretful');
        // Everything but the API tokens (card 7121).
        $before = [...$this->rowsOf($user), 'personal_access_tokens' => 0];
        $this->travelTo('2026-12-25 12:00:00');
        app(AccountDeletionService::class)->close($user, 'password');

        $this->travelTo('2027-01-08 11:59:00');
        $this->post('/login', ['email' => 'regretful@example.com', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->get('/restore-account')->assertRedirect('/login');

        $this->post('/login', ['email' => 'Regretful@example.com', 'password' => 'password'])->assertRedirect('/restore-account');
        $this->assertGuest();
        $this->assertSoftDeleted($user);
        $this->get('/restore-account')->assertInertia(fn (Assert $page) => $page
            ->component('RestoreAccountPage')
            ->where('can_restore', true)
            ->where('erased_on', 'January 8, 2027'));

        $this->post('/restore-account')->assertRedirect('/list');
        $this->assertAuthenticatedAs($user->fresh());
        $this->assertNull($user->fresh()->closed_at);
        $this->assertSame($before, $this->rowsOf($user));
        $this->app['auth']->forgetGuards();
        $this->get('/user/regretful')->assertOk();

        // Restored means restored: the job leaves it alone from now on.
        $this->travel(30)->days();
        $this->artisan('accounts:erase-closed')->assertSuccessful();
        $this->assertNotSoftDeleted($user);
    }

    public function test_the_offer_needs_the_sign_in_and_lasts_a_quarter_of_an_hour(): void
    {
        $user = User::factory()->create();
        app(AccountDeletionService::class)->close($user, 'password');

        $this->post('/restore-account')->assertRedirect('/login');
        $this->assertSoftDeleted($user);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/restore-account');
        $this->travel(16)->minutes();
        $this->post('/restore-account')->assertRedirect('/login');
        $this->assertSoftDeleted($user);
        $this->assertGuest();
    }

    public function test_closing_and_coming_back_with_a_passkey(): void
    {
        $user = User::factory()->create();
        $mine = $this->registerPasskey($user);
        $theirs = $this->registerPasskey(User::factory()->create());

        // Somebody else's passkey doesn't close this account.
        $this->actingAs($user);
        $options = $this->getJson('/settings/account/passkey-options')->assertOk()->json('options');
        $this->assertCount(1, $options['allowCredentials']);
        $this->assertSame('required', $options['userVerification']);
        $this->postJson('/settings/account/close-with-passkey', ['credential' => $theirs->assert($options)])->assertUnprocessable();
        $this->assertNotSoftDeleted($user);

        $options = $this->getJson('/settings/account/passkey-options')->json('options');
        $this->postJson('/settings/account/close-with-passkey', ['credential' => $mine->assert($options)])
            ->assertOk()->assertJsonPath('redirect', route('login'));
        $this->assertSoftDeleted($user);
        $this->assertGuest();

        $this->signInWith($mine)->assertOk()->assertJsonPath('redirect', route('account.restore'));
        $this->assertGuest();
        $this->post('/restore-account')->assertRedirect('/list');
        $this->assertAuthenticatedAs($user->fresh());
    }

    public function test_after_14_days_everything_of_the_account_is_erased_and_nothing_of_anyone_else(): void
    {
        $leaver = $this->fullAccount('leaver');
        $stayer = $this->fullAccount('stayer');
        $stayersRows = $this->rowsOf($stayer);
        $anime = Anime::count();
        $this->assertNotContains(0, $this->rowsOf($leaver), 'The account needs a row in every table, or this proves nothing.');

        $this->travelTo('2026-12-25 12:00:00');
        app(AccountDeletionService::class)->close($leaver, 'password');

        $this->travelTo('2027-01-08 11:59:00');
        $this->artisan('accounts:erase-closed')->assertSuccessful();
        $this->assertSoftDeleted($leaver);

        $this->travelTo('2027-01-08 12:00:00');
        // Too late to come back, also before the job has run.
        $this->post('/login', ['email' => 'leaver@example.com', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->artisan('accounts:erase-closed')->assertSuccessful();

        $this->assertDatabaseMissing('users', ['id' => $leaver->id]);
        $this->assertSame([0], array_values(array_unique($this->rowsOf($leaver))));
        $this->assertSame($stayersRows, $this->rowsOf($stayer));
        $this->assertSame($anime, Anime::count());

        // What stays has no link to the account.
        $this->assertDatabaseHas('contact_messages', ['email' => 'leaver@example.com', 'user_id' => null]);
        $this->assertDatabaseHas('blog_posts', ['title' => 'By leaver', 'author_id' => null]);

        // The username and the address are free again.
        $this->post('/register', [
            'name' => 'Somebody New', 'username' => 'leaver', 'email' => 'leaver@example.com',
            'password' => 'password-123', 'password_confirmation' => 'password-123',
        ])->assertSessionHasNoErrors();
        $this->assertSame(0, User::where('username', 'leaver')->sole()->animeList()->withTrashed()->count());
    }

    public function test_an_account_that_an_admin_deleted_before_card_6933_stays_and_cant_be_brought_back(): void
    {
        $user = $this->fullAccount('removed');
        $rows = $this->rowsOf($user);
        // What Delete in Admin did until then.
        $user->delete();
        $this->assertNull($user->fresh()->closed_at);

        $this->post('/login', ['email' => 'removed@example.com', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->get('/restore-account')->assertRedirect('/login');

        $this->travel(400)->days();
        $this->artisan('accounts:erase-closed')->assertSuccessful();
        $this->assertFalse(app(AccountDeletionService::class)->erase($user->id));
        $this->assertNull(app(AccountDeletionService::class)->restore($user->id));

        $this->assertSoftDeleted($user);
        $this->assertSame($rows, $this->rowsOf($user));
    }

    /** Card 7108. */
    public function test_the_old_deleted_accounts_are_listed_and_erased_only_when_asked_with_the_right_number(): void
    {
        $this->travelTo('2026-12-24 23:59:59');
        $old = $this->fullAccount('old-one');
        $old->delete();
        $closedByOwner = User::factory()->create();
        app(AccountDeletionService::class)->close($closedByOwner);
        $closedByAdmin = User::factory()->create();
        app(AccountDeletionService::class)->close($closedByAdmin, byAdmin: true);
        $broughtBack = User::factory()->create();
        $broughtBack->delete();
        $broughtBack->restore();
        $closedAndBack = User::factory()->create();
        app(AccountDeletionService::class)->close($closedAndBack);
        app(AccountDeletionService::class)->restore($closedAndBack->id);
        $stayer = $this->fullAccount('stayer');
        $this->travelTo('2026-12-25 00:00:00');
        $later = User::factory()->create();
        $later->delete();
        $this->travelTo('2027-01-02 12:00:00');

        $before = [$this->rowsOf($old), $this->rowsOf($stayer)];
        $this->assertNotContains(0, $before[0], 'The account needs a row in every table, or this proves nothing.');
        $users = User::withTrashed()->count();

        // Without the number it only lists, and a number that isn't the list's erases nothing.
        $this->artisan('accounts:erase-old-deleted')
            ->expectsTable(['Account', 'Username', 'Deleted (UTC)', 'Titles on the list'], [[$old->id, 'old-one', '2026-12-24 23:59', 1]])
            ->expectsOutputToContain('Nothing was erased.')
            ->assertSuccessful();
        foreach (['', '0', '2', 'yes', '01'] as $wrong) {
            $this->artisan('accounts:erase-old-deleted', ['--erase' => $wrong])->expectsOutputToContain('Nothing was erased')->assertFailed();
        }
        $this->assertSame($before, [$this->rowsOf($old), $this->rowsOf($stayer)]);
        $this->assertSame($users, User::withTrashed()->count());

        // Asked for one by one, the others are refused too.
        foreach ([$closedByOwner, $closedByAdmin, $broughtBack, $closedAndBack, $stayer, $later] as $other) {
            $this->assertFalse(app(AccountDeletionService::class)->eraseOldDeleted($other->id));
        }

        $this->artisan('accounts:erase-old-deleted', ['--erase' => '1'])->expectsOutputToContain('Erased 1 account(s), 0 failed.')->assertSuccessful();
        $this->assertSame([0], array_values(array_unique($this->rowsOf($old))));
        $this->assertSame($before[1], $this->rowsOf($stayer));
        $this->assertSame($users - 1, User::withTrashed()->count());
        $this->assertDatabaseHas('contact_messages', ['email' => 'old-one@example.com', 'user_id' => null]);
        $this->assertDatabaseHas('blog_posts', ['title' => 'By old-one', 'author_id' => null]);

        $this->artisan('accounts:erase-old-deleted')->expectsOutputToContain('0 account(s)')->assertSuccessful();
    }

    public function test_an_old_deleted_account_that_comes_back_after_the_list_was_read_is_kept(): void
    {
        $this->travelTo('2026-12-01');
        $user = User::factory()->create();
        $user->delete();
        $accounts = app(AccountDeletionService::class);
        $this->assertSame([$user->id], $accounts->oldDeleted()->modelKeys());

        $user->restore();
        $this->assertFalse($accounts->eraseOldDeleted($user->id));
        $this->assertNotSoftDeleted($user);
    }

    public function test_the_old_deleted_accounts_are_never_erased_by_the_schedule(): void
    {
        $this->artisan('schedule:list')->doesntExpectOutputToContain('erase-old-deleted')->assertSuccessful();
    }

    public function test_an_account_that_an_admin_deletes_can_only_be_downloaded_and_is_erased_after_14_days(): void
    {
        Mail::fake();
        $user = $this->fullAccount('removed');
        $this->travelTo('2026-12-25 12:00:00');
        $this->actingAsAdmin();
        $this->delete(route('admin.users.destroy', $user))
            ->assertSessionHas('message', "{$user->name}'s account is closed, and everything in it is erased on January 8, 2027. We've emailed them about it.")
            ->assertSessionMissing('status');
        $this->assertSoftDeleted($user);
        Mail::assertQueued(AccountDeletionScheduled::class, fn (AccountDeletionScheduled $mail) => $mail->hasTo('removed@example.com'));
        $this->post('/logout');
        $this->get('/user/removed')->assertNotFound();

        // Without signing in there is nothing to download.
        $this->get('/restore-account/download')->assertRedirect('/login');

        $this->post('/login', ['email' => 'removed@example.com', 'password' => 'password'])->assertRedirect('/restore-account');
        $this->assertGuest();
        $this->get('/restore-account')->assertInertia(fn (Assert $page) => $page
            ->component('RestoreAccountPage')
            ->where('can_restore', false)
            ->where('erased_on', 'January 8, 2027'));

        $data = $this->get('/restore-account/download')->assertOk()->assertDownload('anitrack-data.json')->json();
        $this->assertSame('removed@example.com', $data['account']['email']);
        $this->assertCount(1, $data['list']);
        $this->assertSame(['score' => 8, 'notes' => 'Mine'], ['score' => $data['list'][0]['score'], 'notes' => $data['list'][0]['notes']]);
        $this->assertSame('Picks of removed', $data['playlists'][0]['title']);
        $this->assertSame(['Start here'], array_column($data['playlists'][0]['items'], 'note'));
        $this->assertStringNotContainsString($user->password, json_encode($data));

        // A crafted request doesn't open it either.
        $this->post('/restore-account')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertSoftDeleted($user);
        $this->assertNull(app(AccountDeletionService::class)->restore($user->id));

        $this->travelTo('2027-01-08 12:00:00');
        $this->post('/login', ['email' => 'removed@example.com', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->artisan('accounts:erase-closed')->assertSuccessful();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertSame([0], array_values(array_unique($this->rowsOf($user))));
    }

    public function test_a_passkey_also_leads_to_the_download_and_not_into_the_account(): void
    {
        $user = User::factory()->create();
        $passkey = $this->registerPasskey($user);
        app(AccountDeletionService::class)->close($user, byAdmin: true);

        $this->signInWith($passkey)->assertOk()->assertJsonPath('redirect', route('account.restore'));
        $this->assertGuest();
        $this->get('/restore-account/download')->assertOk();
        $this->post('/restore-account')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_someone_who_closed_and_reopened_their_account_can_still_be_deleted_by_an_admin(): void
    {
        $user = User::factory()->create();
        $accounts = app(AccountDeletionService::class);
        $accounts->close($user);
        $user = $accounts->restore($user->id);
        $this->assertFalse($user->fresh()->closed_by_admin);

        $accounts->close($user, byAdmin: true);
        $this->assertNull($accounts->restore($user->id));
    }

    public function test_the_admin_is_told_when_the_email_cant_be_sent(): void
    {
        $user = User::factory()->create();
        $this->actingAsAdmin();
        Mail::shouldReceive('to')->andThrow(new RuntimeException('down'));

        $this->delete(route('admin.users.destroy', $user))
            ->assertSessionHas('status', 'error')
            ->assertSessionHas('message', fn (string $message) => str_contains($message, "The email to {$user->email} could not be sent"));
        $this->assertSoftDeleted($user);
        $this->assertTrue($user->fresh()->closed_by_admin);
    }

    public function test_the_email_names_the_date_and_links_to_the_sign_in_page_over_https(): void
    {
        config(['app.url' => 'http://anitrack.app']);
        $this->app['env'] = 'production';
        $url = SiteUrl::route('login');
        $this->app['env'] = 'testing';
        $this->assertSame('https://anitrack.app/login', $url);

        $mail = new AccountDeletionScheduled('removed', 'January 8, 2027', $url);
        $mail->assertHasSubject('Your AniTrack account will be deleted on January 8, 2027');
        $mail->assertSeeInHtml('https://anitrack.app/login');
        $mail->assertSeeInText('January 8, 2027');
        $mail->assertSeeInText('removed');
    }

    public function test_an_open_account_is_never_erased(): void
    {
        $user = User::factory()->create();
        // Even with a stray date on it.
        $user->forceFill(['closed_at' => now()->subYear()])->save();

        $this->artisan('accounts:erase-closed')->assertSuccessful();
        $this->assertFalse(app(AccountDeletionService::class)->erase($user->id));
        $this->assertNotSoftDeleted($user);
    }

    public function test_one_failure_doesnt_keep_the_others(): void
    {
        $service = Mockery::mock(AccountDeletionService::class);
        $service->shouldReceive('due')->andReturn([1, 2]);
        $service->shouldReceive('erase')->with(1)->andThrow(new RuntimeException('locked'));
        $service->shouldReceive('erase')->once()->with(2)->andReturnTrue();
        $this->instance(AccountDeletionService::class, $service);

        $this->artisan('accounts:erase-closed')->expectsOutputToContain('Erased 1 closed account(s), 1 failed.')->assertFailed();
    }

    /** An account with something in every table that knows about users. */
    private function fullAccount(string $name): User
    {
        $user = User::factory()->create(['username' => $name, 'email' => "{$name}@example.com", 'list_is_public' => true]);
        $anime = Anime::factory()->create();

        UserAnimeList::factory()->for($user)->for($anime)->create(['score' => 8, 'notes' => 'Mine']);
        UserAnimeList::factory()->for($user)->for(Anime::factory())->create()->delete();
        $playlist = Playlist::create(['user_id' => $user->id, 'title' => "Picks of {$name}", 'is_public' => true]);
        $playlist->items()->create(['anime_id' => $anime->id, 'position' => 1, 'note' => 'Start here']);
        $gone = Playlist::create(['user_id' => $user->id, 'title' => "Old picks of {$name}", 'is_public' => false]);
        $gone->delete();
        UserAnimeRecommendation::create(['user_id' => $user->id, 'anime_id' => $anime->id, 'score' => 1, 'strategy' => 'x', 'rank' => 1, 'computed_at' => now()]);
        $recommendation = Recommendation::create(['anime_id' => $anime->id, 'recommended_anime_id' => Anime::factory()->create()->id, 'source' => 'anilist', 'rating' => 1]);
        (new RecommendationVote)->forceFill(['recommendation_id' => $recommendation->id, 'user_id' => $user->id, 'vote' => 1])->save();
        $user->roles()->attach(Role::query()->firstOrFail());
        $this->registerPasskey($user);
        $user->createToken('Extension');
        AuditEvent::create(['user_id' => $user->id, 'event' => 'sign-in']);
        // A connected AI app (card 7046).
        foreach (['oauth_access_tokens', 'oauth_auth_codes'] as $table) {
            DB::table($table)->insert(['id' => "{$table}-{$name}", 'user_id' => $user->id, 'client_id' => Str::uuid(), 'revoked' => false, 'expires_at' => now()->addYear()]);
        }
        DB::table('oauth_refresh_tokens')->insert(['id' => "refresh-{$name}", 'access_token_id' => "oauth_access_tokens-{$name}", 'revoked' => false, 'expires_at' => now()->addYear()]);
        app(FeatureFlagService::class)->activateForUser('blog', $user);
        Password::createToken($user);
        DB::table('sessions')->insert(['id' => "session-{$name}", 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        ContactMessage::create(['user_id' => $user->id, 'name' => $name, 'email' => "{$name}@example.com", 'subject' => 'Hi', 'message' => 'Hello there']);
        BlogPost::factory()->create(['title' => "By {$name}"])->forceFill(['author_id' => $user->id])->save();

        return $user->fresh();
    }

    /**
     * How many rows each table has for this user. Every table with a user_id column is in it by
     * itself, so a new one that the erasing misses fails the test above.
     *
     * @return array<string, int>
     */
    private function rowsOf(User $user): array
    {
        $rows = [
            'users' => DB::table('users')->where('id', $user->id)->count(),
            'personal_access_tokens' => PersonalAccessToken::where('tokenable_type', User::class)->where('tokenable_id', $user->id)->count(),
            'oauth_refresh_tokens' => DB::table('oauth_refresh_tokens')->where('access_token_id', "oauth_access_tokens-{$user->username}")->count(),
            'features' => DB::table('features')->where('scope', User::class.'|'.$user->id)->count(),
            'password_reset_tokens' => DB::table('password_reset_tokens')->where('email', $user->email)->count(),
            'playlist_items' => DB::table('playlist_items')->whereIn('playlist_id', $this->playlistIds[$user->id] ??= DB::table('playlists')->where('user_id', $user->id)->pluck('id')->all())->count(),
            'blog_posts' => DB::table('blog_posts')->where('author_id', $user->id)->count(),
        ];

        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            // Sessions end when the account closes, so they aren't part of what comes back.
            if ($table !== 'sessions' && Schema::hasColumn($table, 'user_id')) {
                $rows[$table] = DB::table($table)->where('user_id', $user->id)->count();
            }
        }

        return $rows;
    }

    /** @var array<int, list<int>> */
    private array $playlistIds = [];

    /** Card 7121: what had access doesn't have it again after coming back. */
    public function test_closing_ends_the_api_tokens_and_connected_apps_for_good(): void
    {
        $user = $this->fullAccount('connected');
        $accounts = app(AccountDeletionService::class);

        $accounts->close($user);
        $this->assertSame(0, $user->tokens()->count());
        $this->assertSame(0, DB::table('oauth_access_tokens')->where('user_id', $user->id)->where('revoked', false)->count());

        $this->assertNotNull($accounts->restore($user->id));
        $this->assertSame(0, $user->tokens()->count());
    }
}
