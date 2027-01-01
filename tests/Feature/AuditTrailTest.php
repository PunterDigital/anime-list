<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\AuditEvent;
use App\Models\Role;
use App\Models\User;
use App\Services\AccountDataExportService;
use App\Services\AdminAccess;
use App\Services\AuditTrail;
use App\Services\FeatureFlagService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Sentry\SentrySdk;
use Sentry\State\HubInterface;
use Tests\TestCase;

/** Card 7113: what admins do, and what happens to accounts, can be read back for 90 days. */
class AuditTrailTest extends TestCase
{
    use RefreshDatabase;

    private function recordAccounts(): void
    {
        app(FeatureFlagService::class)->setGlobalStatus(AuditTrail::FLAG, 'everyone');
    }

    /** @return list<array{string, int|null}> */
    private function accountEvents(): array
    {
        return AuditEvent::orderBy('id')->get()->map(fn (AuditEvent $row) => [$row->event, $row->user_id])->all();
    }

    public function test_nothing_about_accounts_is_kept_while_the_flag_is_off(): void
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $user->createToken('Extension');

        $this->assertSame(0, AuditEvent::count());
    }

    public function test_signing_in_and_out(): void
    {
        $this->recordAccounts();
        $user = User::factory()->create();

        $this->post('/login', ['email' => 'nobody@example.com', 'password' => 'hunter22']);
        $this->post('/login', ['email' => $user->email, 'password' => 'hunter22']);
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/logout');

        $this->assertSame([
            ['sign-in.failed', null],
            ['sign-in.failed', $user->id],
            ['sign-in', $user->id],
            ['sign-out', $user->id],
        ], $this->accountEvents());

        // Only ids: nothing that was typed, and not where from.
        $stored = json_encode(DB::table('audit_events')->get());
        foreach (['nobody@example.com', $user->email, $user->name, $user->username, 'hunter22', '127.0.0.1', 'Symfony'] as $private) {
            $this->assertStringNotContainsString($private, $stored);
        }
    }

    public function test_too_many_tries_are_one_line_each(): void
    {
        $this->recordAccounts();
        config(['auth.throttle_per_minute' => 100]);
        for ($try = 0; $try < 6; $try++) {
            $this->post('/login', ['email' => 'nobody@example.com', 'password' => 'wrong']);
        }

        $this->assertSame(5, AuditEvent::where('event', 'sign-in.failed')->count());
        $this->assertSame(1, AuditEvent::where('event', 'sign-in.locked')->count());
        RateLimiter::clear('nobody@example.com|127.0.0.1');
    }

    public function test_changes_to_an_account(): void
    {
        $this->recordAccounts();
        $user = User::factory()->create(['username' => 'plain_name']);
        $this->actingAs($user);

        $this->patch(route('settings.profile'), [
            'name' => $user->name, 'username' => $user->username, 'email' => 'new@example.com',
            'timezone' => 'UTC', 'current_password' => 'password',
        ])->assertSessionHasNoErrors();
        $this->patch(route('settings.password'), [
            'current_password' => 'password', 'password' => 'a-new-pass-123', 'password_confirmation' => 'a-new-pass-123',
        ])->assertSessionHasNoErrors();
        $this->get('/list/export')->assertOk();

        $this->assertSame([['email.changed', $user->id], ['password.changed', $user->id], ['list.exported', $user->id]], $this->accountEvents());
    }

    public function test_a_password_reset(): void
    {
        $this->recordAccounts();
        $user = User::factory()->create();

        $this->post('/reset-password', [
            'token' => Password::createToken($user), 'email' => $user->email,
            'password' => 'a-new-pass-123', 'password_confirmation' => 'a-new-pass-123',
        ])->assertSessionHasNoErrors();

        $this->assertSame([['password.reset', $user->id]], $this->accountEvents());
    }

    public function test_tokens_and_connected_apps(): void
    {
        $this->recordAccounts();
        app(FeatureFlagService::class)->setGlobalStatus('public-api', 'everyone');
        $user = User::factory()->create();

        $this->postJson('/api/v1/auth/token', ['email' => $user->email, 'password' => 'wrong', 'device_name' => 'Kitchen'])->assertUnprocessable();
        $this->postJson('/api/v1/auth/token', ['email' => $user->email, 'password' => 'password', 'device_name' => 'Kitchen'])->assertSuccessful();
        $token = $user->tokens()->sole()->id;
        $this->actingAs($user)->delete(route('settings.api-tokens.destroy', $token))->assertSessionHasNoErrors();
        Passport::authCode()->forceFill([
            'id' => 'code', 'user_id' => $user->id, 'client_id' => $client = (string) Str::uuid(), 'scopes' => '[]', 'revoked' => false, 'expires_at' => now()->addMinute(),
        ])->save();

        $this->assertSame([
            ['sign-in.failed', $user->id], ['token.created', $user->id], ['token.revoked', $user->id], ['app.connected', $user->id],
        ], $this->accountEvents());
        $this->assertSame([null, ['token' => $token], ['token' => $token], ['app' => $client]], AuditEvent::orderBy('id')->get()->pluck('details')->all());
        $this->assertStringNotContainsString('Kitchen', json_encode(DB::table('audit_events')->get()));
    }

    public function test_what_admins_change_is_always_kept(): void
    {
        $admin = $this->actingAsAdmin();
        $anime = Anime::factory()->create();
        $person = User::factory()->create();
        $role = Role::query()->firstOrFail();

        $this->get('/admin/users')->assertOk();
        $this->patch("/admin/anime/{$anime->id}/visibility", ['shown' => false, 'hidden_reason' => 'Asked by Jane Doe']);
        $this->patch("/admin/anime/{$anime->id}/nsfw", []);
        $this->postJson("/admin/roles/{$role->slug}/users", ['username' => $person->username])->assertOk();
        $this->patch('/admin/features/blog', ['status' => 'everyone']);
        $this->patch("/admin/users/{$person->id}/toggle-admin")->assertStatus(423);

        $rows = AuditEvent::orderBy('id')->get();
        $this->assertSame([$admin->id], $rows->pluck('actor_id')->unique()->all());
        $this->assertSame([
            ['admin.anime.visibility', "anime:{$anime->id}", ['result' => 302, 'shown' => false]],
            ['admin.anime.nsfw', "anime:{$anime->id}", ['result' => 302, 'refused' => true]],
            ['admin.roles.assign', "role:{$role->id} user:{$person->id}", ['result' => 200]],
            ['admin.features.update', 'feature:blog', ['result' => 200, 'status' => 'everyone']],
            ['admin.users.toggle-admin', "user:{$person->id}", ['result' => 423]],
        ], $rows->map(fn (AuditEvent $row) => [$row->event, $row->subject, $row->details])->all());
        $this->assertStringNotContainsString('Jane', json_encode(DB::table('audit_events')->get()));
    }

    public function test_nobody_else_gets_into_the_trail_of_admins(): void
    {
        $this->actingAs(User::factory()->create())->patch('/admin/features/blog', ['status' => 'everyone'])->assertForbidden();

        $this->assertSame(0, AuditEvent::count());
    }

    public function test_giving_and_taking_admin_access_is_told_to_sentry(): void
    {
        $admin = $this->actingAsAdmin();
        $person = User::factory()->create();
        $told = [];
        $hub = $this->createStub(HubInterface::class);
        $hub->method('captureMessage')->willReturnCallback(function (string $message) use (&$told) {
            $told[] = $message;

            return null;
        });
        $before = SentrySdk::getCurrentHub();
        SentrySdk::setCurrentHub($hub);

        try {
            app(AdminAccess::class)->grant($person);
            app(AdminAccess::class)->grant($person);
            app(AdminAccess::class)->revoke($person);
            app(AdminAccess::class)->revoke($person);
            $this->assertFalse(app(AdminAccess::class)->revoke($admin));
        } finally {
            SentrySdk::setCurrentHub($before);
        }

        $this->assertSame(["Admin access granted for account {$person->id}", "Admin access revoked for account {$person->id}"], $told);
        $this->assertSame(
            [['admin-access.granted', "user:{$person->id}", $admin->id], ['admin-access.revoked', "user:{$person->id}", $admin->id]],
            AuditEvent::orderBy('id')->get()->map(fn (AuditEvent $row) => [$row->event, $row->subject, $row->actor_id])->all(),
        );
    }

    public function test_a_trail_that_cannot_be_written_stops_nobody(): void
    {
        $this->recordAccounts();
        $user = User::factory()->create();
        Schema::drop('audit_events');

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_it_is_kept_for_90_days_and_can_be_listed(): void
    {
        $this->travelTo('2027-01-01 12:00:00');
        $audit = app(AuditTrail::class);
        $audit->admin('admin.old', 'user:1');
        $this->travel(90)->days();
        $audit->admin('admin.new', 'user:2');
        $this->artisan('audit:prune')->expectsOutput('Deleted 0 line(s).')->assertSuccessful();

        $this->artisan('audit:list', ['--days' => 100, '--event' => 'admin.n'])
            ->expectsOutputToContain('admin.new')->doesntExpectOutputToContain('admin.old')->assertSuccessful();

        $this->travel(1)->seconds();
        $this->artisan('audit:prune')->expectsOutput('Deleted 1 line(s).')->assertSuccessful();
        $this->assertSame(['admin.new'], AuditEvent::pluck('event')->all());
    }

    public function test_someone_who_downloads_their_data_gets_their_own_lines(): void
    {
        $this->recordAccounts();
        $user = User::factory()->create();
        User::factory()->create()->createToken('Somebody else');
        $user->createToken('Mine');

        $this->actingAs($user);
        $events = app(AccountDataExportService::class)->forUser($user)['security_events'];

        $this->assertSame(['token.created'], array_column($events, 'event'));
    }
}
