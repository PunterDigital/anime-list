<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use App\Models\UserAnimeList;
use Tests\TestCase;

/** Card 6662: the "public list" switch on My List and in Settings. */
class ListVisibilityTest extends TestCase
{
    public function test_the_switch_saves_in_both_directions_and_a_guest_sees_it(): void
    {
        $user = User::factory()->create(['list_is_public' => true]);
        UserAnimeList::factory()->for($user)->create();

        $this->patchJson(route('settings.list-visibility'), ['list_is_public' => false])->assertUnauthorized();
        $this->assertGuestSees($user, true);

        $this->actingAs($user)->patchJson(route('settings.list-visibility'), ['list_is_public' => false])
            ->assertOk()
            ->assertExactJson(['list_is_public' => false]);
        auth()->logout();
        $this->assertGuestSees($user, false);

        $this->actingAs($user)->patchJson(route('settings.list-visibility'), ['list_is_public' => true])
            ->assertExactJson(['list_is_public' => true]);
        auth()->logout();
        $this->assertGuestSees($user, true);
    }

    private function assertGuestSees(User $user, bool $public): void
    {
        $this->assertGuest();
        $this->get(route('profile.list', $user))
            ->assertInertia(fn ($page) => $page->where('is_public', $public)->has('entries', $public ? 1 : 0));
    }

    public function test_a_missing_or_odd_value_changes_nothing(): void
    {
        $user = User::factory()->create(['list_is_public' => false]);

        $this->actingAs($user)->patchJson(route('settings.list-visibility'), [])->assertJsonValidationErrors('list_is_public');
        $this->actingAs($user)->patchJson(route('settings.list-visibility'), ['list_is_public' => 'maybe'])->assertJsonValidationErrors('list_is_public');
        $this->assertFalse($user->fresh()->list_is_public);
    }

    public function test_saving_the_profile_leaves_the_switch_alone(): void
    {
        $user = User::factory()->create(['username' => 'plain-name', 'list_is_public' => false, 'timezone' => 'UTC']);

        $this->actingAs($user)->patch(route('settings.profile'), [
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'timezone' => 'Europe/London',
            'list_is_public' => true,
        ])->assertSessionHasNoErrors();

        $this->assertSame('Europe/London', $user->fresh()->timezone);
        $this->assertFalse($user->fresh()->list_is_public);
    }
}
