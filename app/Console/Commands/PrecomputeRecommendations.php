<?php

namespace App\Console\Commands;

use App\Jobs\ComputeUserRecommendations;
use App\Models\User;
use App\Models\UserAnimeRecommendation;
use App\Services\FeatureFlagService;
use Illuminate\Console\Command;

class PrecomputeRecommendations extends Command
{
    protected $signature = 'recommendations:precompute
        {--days=30 : Dispatch for users active within this many days, and drop results older than that}
        {--user= : Precompute for a single user id, ignoring activity filter}
        {--limit=100 : Top-N to persist per user}';

    protected $description = 'Precompute "Picked for you" recommendations for active users';

    public function handle(FeatureFlagService $flags): int
    {
        $limit = (int) $this->option('limit');

        if ($userId = $this->option('user')) {
            ComputeUserRecommendations::dispatch((int) $userId, $limit)
                ->onQueue('recommendations');
            $this->info("Dispatched recommendations job for user {$userId}.");

            return self::SUCCESS;
        }

        $days = (int) $this->option('days');
        $cutoff = now()->subDays($days);

        $count = 0;
        User::query()
            ->whereHas('animeList', fn ($q) => $q->where('user_anime_lists.updated_at', '>=', $cutoff))
            ->chunkById(200, function ($users) use (&$count, $limit, $flags) {
                foreach ($users as $user) {
                    // Nobody else gets to see them (card 7141).
                    if (! $flags->active('picked-for-you', $user)) {
                        continue;
                    }

                    ComputeUserRecommendations::dispatch($user->id, $limit)
                        ->onQueue('recommendations');
                    $count++;
                }
            });

        // Accounts that went quiet, or no longer have the feature.
        $dropped = UserAnimeRecommendation::where('computed_at', '<', $cutoff)->delete();
        $this->info("Dropped {$dropped} results older than {$days} days.");

        $this->info("Dispatched {$count} recommendation jobs (active in last {$days} days).");

        return self::SUCCESS;
    }
}
