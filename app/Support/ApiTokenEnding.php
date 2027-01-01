<?php

namespace App\Support;

use App\Http\Controllers\ExtensionSignInController;
use App\Mail\ApiTokensEnding;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Throwable;

/**
 * Tells people that an API token of theirs is about to reach its end date (card 9041), once per
 * token: `ending_announced_at` is set before the email is queued, so a second run finds nothing.
 */
class ApiTokenEnding
{
    public const DAYS_BEFORE = 14;

    /** Tokens that end up to a week after one that is due go in the same email. */
    public const TOGETHER_DAYS = 7;

    /** Accounts that aren't closed, with a token that is due. */
    public static function people(): Builder
    {
        return User::query()->whereHas('tokens', fn (Builder $tokens) => self::unannounced($tokens, self::DAYS_BEFORE));
    }

    /** @throws Throwable when the email couldn't be queued; the tokens are due again then */
    public static function announce(User $user): int
    {
        $tokens = DB::transaction(function () use ($user): Collection {
            $tokens = self::unannounced($user->tokens()->getQuery(), self::DAYS_BEFORE + self::TOGETHER_DAYS)
                ->orderBy('expires_at')->orderBy('id')->lockForUpdate()->get();

            // Another run may have been first.
            if ($tokens->first()?->expires_at->lte(now()->addDays(self::DAYS_BEFORE)) !== true) {
                return new Collection;
            }
            PersonalAccessToken::query()->whereKey($tokens->modelKeys())->update(['ending_announced_at' => now()]);

            return $tokens;
        });

        if ($tokens->isEmpty()) {
            return 0;
        }

        try {
            Mail::to($user->email)->send(new ApiTokensEnding(
                $tokens->map(fn (PersonalAccessToken $token) => [
                    'id' => $token->id,
                    // On one line: an empty one would end the HTML block in the email.
                    'name' => Str::squish($token->name),
                    'ends_on' => $token->expires_at->copy()->setTimezone($user->timezone ?: 'UTC')->format('F j, Y'),
                    'extension' => $token->name === ExtensionSignInController::TOKEN_NAME,
                ])->values()->all(),
                SiteUrl::route('settings'),
            ));
        } catch (Throwable $e) {
            self::forget($tokens->modelKeys());

            throw $e;
        }

        return $tokens->count();
    }

    /** @param  list<int>  $ids */
    public static function forget(array $ids): void
    {
        PersonalAccessToken::query()->whereKey($ids)->update(['ending_announced_at' => null]);
    }

    private static function unannounced(Builder $tokens, int $days): Builder
    {
        return $tokens->whereNull('ending_announced_at')
            ->where('expires_at', '>', now())
            ->where('expires_at', '<=', now()->addDays($days));
    }
}
