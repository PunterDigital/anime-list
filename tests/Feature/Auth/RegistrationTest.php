<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertOk();
    }

    public function test_new_users_can_register_and_are_logged_in(): void
    {
        Event::fake([Registered::class]);

        $response = $this->post('/register', [
            'name' => 'Test User',
            'username' => 'test_user',
            'email' => 'test@example.com',
            'password' => 'password-123',
            'password_confirmation' => 'password-123',
        ]);

        $response->assertRedirect(route('home'));
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'test@example.com', 'username' => 'test_user']);
        Event::assertDispatched(Registered::class);
    }

    /** Card 6664. */
    #[DataProvider('timezones')]
    public function test_the_account_starts_in_the_browsers_time_zone(mixed $sent, string $stored): void
    {
        $this->post('/register', [
            'name' => 'Test User',
            'username' => 'test_user',
            'email' => 'test@example.com',
            'password' => 'password-123',
            'password_confirmation' => 'password-123',
            'timezone' => $sent,
        ])->assertRedirect(route('home'));

        $user = User::firstWhere('username', 'test_user');
        $this->assertSame($stored, $user->timezone);
        $this->assertSame($sent === $stored, $user->timezone_chosen_at !== null);
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function timezones(): iterable
    {
        yield 'a place' => ['America/Los_Angeles', 'America/Los_Angeles'];
        yield 'UTC itself' => ['UTC', 'UTC'];
        yield 'a name PHP does not list' => ['Mars/Olympus', 'UTC'];
        yield 'nothing' => ['', 'UTC'];
        yield 'not a string' => [['UTC'], 'UTC'];
    }

    public function test_registration_requires_unique_email(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $response = $this->post('/register', [
            'name' => 'Someone',
            'username' => 'another_user',
            'email' => 'taken@example.com',
            'password' => 'password-123',
            'password_confirmation' => 'password-123',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_registration_rejects_invalid_username_characters(): void
    {
        $response = $this->post('/register', [
            'name' => 'Someone',
            'username' => 'bad username with spaces!',
            'email' => 'new@example.com',
            'password' => 'password-123',
            'password_confirmation' => 'password-123',
        ]);

        $response->assertSessionHasErrors('username');
    }

    public function test_registration_requires_password_confirmation(): void
    {
        $response = $this->post('/register', [
            'name' => 'Someone',
            'username' => 'user_one',
            'email' => 'confirm@example.com',
            'password' => 'password-123',
            'password_confirmation' => 'different',
        ]);

        $response->assertSessionHasErrors('password');
    }
}
