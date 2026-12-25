<?php

namespace App\Jobs;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Password;
use Throwable;

/**
 * Looks the address up and emails the reset link (card 6669). The lookup happens here and not
 * in the request, so the page answers the same, and as fast, for an address without an account.
 */
class SendPasswordResetLink implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public readonly string $email) {}

    public function handle(): void
    {
        try {
            Password::sendResetLink(['email' => $this->email]);
        } catch (Throwable $e) {
            // The link was stored but not sent. Without this the broker's one-a-minute limit
            // would turn the next try away.
            $user = User::query()->where('email', $this->email)->first();
            if ($user !== null) {
                Password::deleteToken($user);
            }

            throw $e;
        }
    }
}
