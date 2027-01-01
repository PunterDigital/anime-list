<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\FeatureFlagService;
use App\Support\ApiTokenEnding;
use App\Support\MailDelivery;
use Illuminate\Console\Command;
use Throwable;

class AnnounceEndingApiTokens extends Command
{
    protected $signature = 'api-tokens:announce-ending';

    protected $description = 'Email people '.ApiTokenEnding::DAYS_BEFORE.' days before an API token of theirs ends (card 9041)';

    public function handle(FeatureFlagService $flags): int
    {
        // Nothing is noted as announced, so they are told once email works.
        if (! MailDelivery::isSetUp()) {
            $this->warn('This site has no email set up.');

            return self::SUCCESS;
        }

        $announced = 0;
        $failed = 0;

        ApiTokenEnding::people()->eachById(function (User $user) use ($flags, &$announced, &$failed) {
            try {
                // Without the API, tokens don't work anyway and Settings doesn't show them.
                $announced += $flags->active('public-api', $user) ? ApiTokenEnding::announce($user) : 0;
            } catch (Throwable $e) {
                // One that fails must not keep the others; it is tried again tomorrow.
                $failed++;
                report($e);
            }
        });

        $this->info("Announced the end of {$announced} API token(s), {$failed} email(s) failed.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
