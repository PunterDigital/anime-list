<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AdminAccess;
use Illuminate\Console\Command;

class MakeAdminCommand extends Command
{
    protected $signature = 'make:admin {email : The email of the user to promote} {--revoke : Revoke admin access instead}';

    protected $description = 'Grant or revoke admin access for a user';

    public function handle(AdminAccess $access): int
    {
        $email = $this->argument('email');
        $user = User::where('email', $email)->first();

        if (! $user) {
            $this->error("No user found with email: {$email}");

            return self::FAILURE;
        }

        $revoke = $this->option('revoke');

        if ($revoke) {
            if (! $access->revoke($user)) {
                $this->error("{$user->name} ({$email}) is the last admin. Make somebody else an admin first.");

                return self::FAILURE;
            }

            $this->info("Admin access revoked for {$user->name} ({$email})");
        } else {
            $access->grant($user);
            $this->info("Admin access granted to {$user->name} ({$email})");
        }

        return self::SUCCESS;
    }
}
