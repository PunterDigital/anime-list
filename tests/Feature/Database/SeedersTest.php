<?php

namespace Tests\Feature\Database;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\E2ESeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/** Card 7167: the seeders make accounts to sign in with, so never on a live site. */
class SeedersTest extends TestCase
{
    /** @param  class-string  $seeder */
    #[DataProvider('liveSites')]
    public function test_a_live_site_gets_no_test_accounts(string $seeder, string $environment): void
    {
        $this->app['env'] = $environment;

        try {
            $this->app->make($seeder)->setContainer($this->app)->__invoke();
            $this->fail('The seeder must refuse.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('only runs while APP_ENV is', $e->getMessage());
        }

        $this->assertDatabaseCount('users', 0);
    }

    /** @return array<string, array{class-string, string}> */
    public static function liveSites(): array
    {
        return [
            'default seeder, production' => [DatabaseSeeder::class, 'production'],
            'browser test seeder, production' => [E2ESeeder::class, 'production'],
            'default seeder, staging' => [DatabaseSeeder::class, 'staging'],
            'browser test seeder, staging' => [E2ESeeder::class, 'staging'],
        ];
    }

    public function test_the_local_test_account_gets_a_password_of_its_own(): void
    {
        $this->assertSame(0, Artisan::call('db:seed', ['--class' => DatabaseSeeder::class]));

        $user = User::sole();
        $this->assertFalse(Hash::check('password', $user->password));
        $this->assertSame(1, preg_match('/password (\S+) \(shown only now\)/', Artisan::output(), $shown));
        $this->assertTrue(Hash::check($shown[1], $user->password));
    }
}
