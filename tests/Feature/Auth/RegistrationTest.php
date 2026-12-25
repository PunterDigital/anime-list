<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Rules\NotCommonPassword;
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

    public function test_a_capital_in_the_email_is_fine_and_is_stored_in_lowercase(): void
    {
        $this->post('/register', $this->signUp(['email' => 'Sam.Test@Example.com']))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['email' => 'sam.test@example.com']);

        // The same address in capitals is the same account.
        auth()->logout();
        $this->post('/register', $this->signUp(['username' => 'somebody_else', 'email' => 'SAM.TEST@example.com']))
            ->assertSessionHasErrors('email');
    }

    public function test_the_most_common_passwords_are_refused(): void
    {
        foreach (['password', 'Password1', 'password123', '12345678', '1234567890', 'qwerty123', 'aaaaaaaa', '1q2w3e4r', 'Summer2026!', 'iloveyou'] as $password) {
            $this->assertTrue(NotCommonPassword::isCommon($password), $password);
        }
        foreach (['password-123', 'a-long-test-password-1', 'sunflower-in-march', 'testify-otter', 'xK9#mQ2v'] as $password) {
            $this->assertFalse(NotCommonPassword::isCommon($password), $password);
        }

        $this->post('/register', $this->signUp(['password' => 'Password123', 'password_confirmation' => 'Password123']))
            ->assertSessionHasErrors(['password' => 'This password is one of the first that people guess. Please choose another one.']);
        $this->assertGuest();

        $this->actingAs(User::factory()->create())
            ->patch('/settings/password', ['current_password' => 'password', 'password' => 'letmein123', 'password_confirmation' => 'letmein123'])
            ->assertSessionHasErrors('password');
    }

    /**
     * @param  array<string, string>  $extra
     * @return array<string, string>
     */
    private function signUp(array $extra = []): array
    {
        return [
            'name' => 'Sam Test',
            'username' => 'sam_test',
            'email' => 'sam@example.com',
            'password' => 'password-123',
            'password_confirmation' => 'password-123',
            ...$extra,
        ];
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
