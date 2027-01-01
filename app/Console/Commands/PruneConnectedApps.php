<?php

namespace App\Console\Commands;

use App\Support\ConnectedApps;
use Illuminate\Console\Command;
use Laravel\Passport\Passport;

/**
 * Not Passport's own passport:purge: that deletes expired access tokens while their refresh token
 * still works, and Settings finds (and disconnects) an app through its access token.
 */
class PruneConnectedApps extends Command
{
    protected $signature = 'mcp:prune';

    protected $description = 'Delete ended connections of AI apps, and apps that never connected (card 7046)';

    public function handle(): int
    {
        $ended = now()->subDays(ConnectedApps::UNUSED_DAYS + 1);

        Passport::authCode()->newQuery()->where('expires_at', '<', now()->subDay())->delete();
        Passport::refreshToken()->newQuery()->where('expires_at', '<', now()->subDay())->delete();
        $tokens = Passport::token()->newQuery()->where('created_at', '<', $ended)->delete();
        $apps = Passport::client()->newQuery()
            // Connecting takes minutes, so an app that has nothing after a day never will (card 7157).
            ->where('created_at', '<', now()->subDay())
            ->whereNotIn('id', Passport::token()->newQuery()->select('client_id'))
            ->whereNotIn('id', Passport::authCode()->newQuery()->select('client_id'))
            ->delete();

        $this->info("Deleted {$tokens} ended connection(s) and {$apps} app(s).");

        return self::SUCCESS;
    }
}
