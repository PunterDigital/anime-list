<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    public function test_admin_can_toggle_admin_flag_on_another_user(): void
    {
        $this->actingAsAdmin();
        $target = User::factory()->create(['is_admin' => false]);
        $this->confirmPassword();

        $this->patch("/admin/users/{$target->id}/toggle-admin")->assertRedirect();

        $this->assertTrue($target->fresh()->is_admin);

        $this->patch("/admin/users/{$target->id}/toggle-admin")->assertRedirect();
        $this->assertFalse($target->fresh()->is_admin);
    }

    private function confirmPassword(): void
    {
        $this->postJson(route('settings.confirm-password'), ['password' => 'password'])->assertOk();
    }

    /** Card 7162. */
    public function test_changing_an_admin_needs_a_recently_confirmed_password(): void
    {
        $this->actingAsAdmin();
        $target = User::factory()->create();

        $this->patch("/admin/users/{$target->id}/toggle-admin")->assertStatus(423);
        $this->assertFalse($target->fresh()->is_admin);

        $this->confirmPassword();
        $this->withSession(['auth.password_confirmed_at' => time() - 4 * 3600]);
        $this->patch("/admin/users/{$target->id}/toggle-admin")->assertStatus(423);
        $this->assertFalse($target->fresh()->is_admin);
    }

    public function test_admins_cannot_change_their_own_access(): void
    {
        $admin = $this->actingAsAdmin();
        User::factory()->admin()->create();
        $this->confirmPassword();

        $this->patch("/admin/users/{$admin->id}/toggle-admin")->assertRedirect()->assertSessionHas('status', 'error');

        $this->assertTrue($admin->fresh()->is_admin);
    }

    public function test_the_last_admin_stays(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'last@example.com']);
        // A closed account can't help anybody back in.
        User::factory()->admin()->create(['deleted_at' => now()]);

        $this->artisan('make:admin', ['email' => 'last@example.com', '--revoke' => true])->assertFailed();
        $this->assertTrue($admin->fresh()->is_admin);

        $this->artisan('make:admin', ['email' => User::factory()->create(['email' => 'second@example.com'])->email])->assertSuccessful();
        $this->artisan('make:admin', ['email' => 'last@example.com', '--revoke' => true])->assertSuccessful();
        $this->assertFalse($admin->fresh()->is_admin);
        $this->assertTrue(User::where('email', 'second@example.com')->sole()->is_admin);
    }

    public function test_a_form_can_never_fill_the_admin_flag(): void
    {
        $user = User::factory()->create(['username' => 'plain_name']);

        $user->fill(['name' => 'New Name', 'is_admin' => true])->save();
        $this->assertFalse($user->fresh()->is_admin);

        $this->actingAs($user)->patch(route('settings.profile'), [
            'name' => 'Newer Name', 'username' => $user->username, 'email' => $user->email, 'timezone' => 'UTC', 'is_admin' => true,
        ])->assertSessionHasNoErrors();
        $this->assertSame('Newer Name', $user->fresh()->name);
        $this->assertFalse($user->fresh()->is_admin);
    }

    public function test_admin_cannot_delete_their_own_account(): void
    {
        $admin = $this->actingAsAdmin();

        $this->delete("/admin/users/{$admin->id}")->assertRedirect();

        $this->assertDatabaseHas('users', ['id' => $admin->id, 'deleted_at' => null]);
    }

    public function test_admin_can_delete_another_user(): void
    {
        $this->actingAsAdmin();
        $target = User::factory()->create();

        $this->delete("/admin/users/{$target->id}")->assertRedirect();

        $this->assertSoftDeleted('users', ['id' => $target->id]);
    }

    public function test_admin_user_listing_filters_by_search(): void
    {
        $this->actingAsAdmin();
        User::factory()->create(['username' => 'alice_target']);
        User::factory()->create(['username' => 'bob_other']);

        $response = $this->get('/admin/users', ['X-Search' => 'alice']);

        $response->assertOk();
        $response->assertSee('alice_target');
        $response->assertDontSee('bob_other');
    }

    public function test_admin_user_search_returns_matching_users(): void
    {
        // The search also matches email, and factory names/emails are random
        // ("Natalia", "kalista@..."), so every user that must not match gets fixed values.
        $this->actingAsAdmin(['username' => 'staff_admin', 'name' => 'Staff Admin', 'email' => 'staff@example.com']);
        User::factory()->create(['username' => 'alice_alpha', 'name' => 'Alice Alpha']);
        User::factory()->create(['username' => 'alicia_beta', 'name' => 'Alicia Beta']);
        User::factory()->create(['username' => 'bob_other', 'name' => 'Bob Other', 'email' => 'bob@example.com']);

        $response = $this->getJson('/admin/users/search', ['X-Search' => 'ali']);

        $response->assertOk();
        $response->assertJsonCount(2, 'data');
        $response->assertJsonFragment(['username' => 'alice_alpha']);
        $response->assertJsonFragment(['username' => 'alicia_beta']);
        $response->assertJsonMissing(['username' => 'bob_other']);
    }

    public function test_admin_user_search_matches_display_name(): void
    {
        $this->actingAsAdmin();
        User::factory()->create(['username' => 'target_user', 'name' => 'Zelda Hero']);

        $response = $this->getJson('/admin/users/search', ['X-Search' => 'zelda']);

        $response->assertOk();
        $response->assertJsonFragment(['username' => 'target_user']);
    }

    public function test_admin_user_search_returns_empty_for_blank_query(): void
    {
        $this->actingAsAdmin();
        User::factory()->count(3)->create();

        $this->getJson('/admin/users/search', ['X-Search' => ''])->assertOk()->assertExactJson(['data' => []]);
        $this->getJson('/admin/users/search')->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_admin_user_search_limits_results(): void
    {
        $this->actingAsAdmin();
        User::factory()->count(12)->create(['name' => 'Common Name']);

        $response = $this->getJson('/admin/users/search', ['X-Search' => 'Common']);

        $response->assertOk();
        $this->assertCount(10, $response->json('data'));
    }

    public function test_non_admin_cannot_use_user_search(): void
    {
        $user = User::factory()->create(['is_admin' => false]);

        $this->actingAs($user)
            ->getJson('/admin/users/search', ['X-Search' => 'a'])
            ->assertForbidden();
    }
}
