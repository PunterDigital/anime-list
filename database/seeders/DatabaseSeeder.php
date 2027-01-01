<?php

namespace Database\Seeders;

use App\Models\User;
use Database\Seeders\Concerns\RefusesLiveSites;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use RefusesLiveSites, WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->refuseLiveSites();

        $password = Str::password(16, symbols: false);

        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => $password,
        ]);

        $this->command?->info("Test account: test@example.com, password {$password} (shown only now).");
    }
}
