<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Card 6664: accounts on UTC that never picked it are asked once, on /schedule.
 */
class TimezoneTest extends TestCase
{
    public function test_an_account_that_never_picked_a_zone_is_asked(): void
    {
        $this->assertTrue($this->asks(User::factory()->create(['timezone' => 'UTC'])));
        $this->assertFalse($this->asks(User::factory()->create(['timezone' => 'Asia/Tokyo'])));
    }

    public function test_a_yes_sets_the_zone(): void
    {
        $user = User::factory()->create(['timezone' => 'UTC']);

        $this->actingAs($user)
            ->patchJson('/settings/timezone', ['timezone' => 'America/Los_Angeles'])
            ->assertOk()
            ->assertExactJson(['timezone' => 'America/Los_Angeles']);

        $this->assertSame('America/Los_Angeles', $user->fresh()->timezone);
        $this->assertFalse($this->asks($user));
    }

    public function test_keeping_utc_is_remembered(): void
    {
        $user = User::factory()->create(['timezone' => 'UTC']);

        $this->actingAs($user)->patchJson('/settings/timezone', ['timezone' => 'UTC'])->assertOk();

        $this->assertSame('UTC', $user->fresh()->timezone);
        $this->assertFalse($this->asks($user));
    }

    public function test_picking_utc_in_settings_counts_as_an_answer(): void
    {
        $user = User::factory()->create(['timezone' => 'Asia/Tokyo']);

        $user->update(['timezone' => 'UTC']);

        $this->assertFalse($this->asks($user));
    }

    public function test_an_unknown_zone_and_a_guest_are_refused(): void
    {
        $this->patchJson('/settings/timezone', ['timezone' => 'Asia/Tokyo'])->assertUnauthorized();

        $user = User::factory()->create(['timezone' => 'UTC']);
        foreach (['Mars/Olympus', '', ['UTC']] as $zone) {
            $this->actingAs($user)
                ->patchJson('/settings/timezone', ['timezone' => $zone])
                ->assertJsonValidationErrorFor('timezone');
        }
        $this->assertTrue($this->asks($user));
    }

    public function test_only_you_see_the_zone_on_your_profile(): void
    {
        $user = User::factory()->create(['timezone' => 'Asia/Tokyo', 'list_is_public' => true]);
        $profile = fn (?string $zone) => fn (AssertableInertia $page) => $page->where('profile.timezone', $zone);

        $this->get(route('profile.show', $user))->assertOk()->assertInertia($profile(null));
        $this->actingAs(User::factory()->create())->get(route('profile.show', $user))->assertInertia($profile(null));
        $this->actingAs($user)->get(route('profile.show', $user))->assertInertia($profile('Asia/Tokyo'));
    }

    private function asks(User $user): bool
    {
        return $this->actingAs($user->fresh())->get('/schedule')->assertOk()
            ->inertiaProps('auth.user.timezone_is_default');
    }
}
