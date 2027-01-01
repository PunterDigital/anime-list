<?php

namespace App\Support;

use App\Mail\AddressHasAccount;
use App\Mail\ConfirmEmailAddress;
use App\Mail\EmailChangeStarted;
use App\Models\User;
use App\Services\AnimeRatingService;
use App\Services\FeatureFlagService;
use App\Services\SiteStatsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Throwable;

/**
 * Whether an email address is its owner's (card 7150), behind the flag `email-verification`.
 *
 * Only a sign-up made while the flag is on has something to prove (`email_unverified_since`). Every
 * account from before has an empty column and keeps everything, whatever `email_verified_at` says:
 * that one was never filled in, so never look at it to refuse something.
 */
class EmailProof
{
    public const FLAG = 'email-verification';

    public const LINK_HOURS = 24;

    /** Emails per account, and per address, in an hour. */
    private const PER_ACCOUNT = 5;

    private const PER_ADDRESS = 3;

    /** For everybody at once: signing up happens before there is an account to have a flag. */
    public static function on(): bool
    {
        return app(FeatureFlagService::class)->active(self::FLAG, null) && MailDelivery::isSetUp();
    }

    /** True while this account still has to open the link from its sign-up. */
    public static function isMissing(?User $user): bool
    {
        return $user?->email_unverified_since !== null && self::on();
    }

    /** @return bool false when there were too many emails already */
    public static function sendLink(User $user): bool
    {
        $address = $user->pending_email ?? $user->email;

        if (! self::mayMail('account:'.$user->id, self::PER_ACCOUNT) || ! self::mayMail($address, self::PER_ADDRESS)) {
            return false;
        }

        return self::mail($address, new ConfirmEmailAddress($user->username, self::link($user, $address)));
    }

    /** The page says "check your email" either way, so the owner of the address is the one who hears it. */
    public static function tellOwner(string $address): void
    {
        $owner = User::withTrashed()->where('email', $address)->first();

        // MySQL finds look-alikes (é = e) too: only the very address gets an email.
        if ($owner?->email === $address && self::mayMail($address, self::PER_ADDRESS)) {
            self::mail($address, new AddressHasAccount(SiteUrl::route('login'), SiteUrl::route('contact')));
        }
    }

    public static function isTaken(string $address, ?User $except = null): bool
    {
        return User::withTrashed()->where('email', $address)->when($except, fn ($users) => $users->whereKeyNot($except->id))->exists();
    }

    /** The address changes once the link in the email to the new one is opened. */
    public static function startChange(User $user, string $address): bool
    {
        $user->forceFill(['pending_email' => $address])->save();

        if (self::isTaken($address, $user)) {
            self::tellOwner($address);
            $sent = true;
        } else {
            $sent = self::sendLink($user);
        }

        // An address nobody confirmed may be a stranger's.
        if ($user->email_unverified_since === null && self::mayMail('change:'.$user->id, self::PER_ADDRESS)) {
            self::mail($user->email, new EmailChangeStarted($user->username, $address, SiteUrl::route('settings')));
        }

        return $sent;
    }

    public static function link(User $user, string $address): string
    {
        return SiteUrl::base().URL::temporarySignedRoute('verification.verify', now()->addHours(self::LINK_HOURS), [
            'id' => $user->id,
            'hash' => self::hash($address),
        ], absolute: false);
    }

    /** The link for this address was opened by someone signed in to this account. */
    public static function confirm(User $user, string $hash): EmailProofResult
    {
        $wasMissing = false;
        $result = DB::transaction(function () use ($user, $hash, &$wasMissing): EmailProofResult {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            $wasMissing = $user->email_unverified_since !== null;

            if ($user->pending_email !== null && hash_equals(self::hash($user->pending_email), $hash)) {
                if (self::isTaken($user->pending_email, $user)) {
                    $user->forceFill(['pending_email' => null])->save();

                    return EmailProofResult::Taken;
                }

                // A reset link that went to the old address is over.
                Password::deleteToken($user);
                $user->forceFill([
                    'email' => $user->pending_email,
                    'pending_email' => null,
                    ...self::proven(),
                ])->save();

                return EmailProofResult::Changed;
            }

            if (! hash_equals(self::hash($user->email), $hash)) {
                return EmailProofResult::Invalid;
            }

            if ($wasMissing) {
                $user->forceFill(self::proven())->save();
            }

            return EmailProofResult::Confirmed;
        });

        if ($wasMissing && in_array($result, [EmailProofResult::Confirmed, EmailProofResult::Changed], true)) {
            self::countScores($user);
        }

        return $result;
    }

    /**
     * For a password reset: its link went to the address of the account, so that is proof as well.
     * Somebody else may have started a change of address, so that ends.
     *
     * @return array<string, mixed> columns for the account
     */
    public static function afterReset(User $user): array
    {
        return ['pending_email' => null, ...($user->email_unverified_since === null ? [] : self::proven())];
    }

    /** Their scores count from now on (AnimeRatingService, SiteStatsService). */
    public static function countScores(User $user): void
    {
        $user->animeList()->where('score', '>', 0)->pluck('anime_id')->each(fn (int $id) => AnimeRatingService::forget($id));
        SiteStatsService::forget();
    }

    /** @return array<string, mixed> */
    private static function proven(): array
    {
        return ['email_unverified_since' => null, 'email_verified_at' => now()];
    }

    private static function hash(string $address): string
    {
        return hash('sha256', Str::lower($address));
    }

    private static function mayMail(string $key, int $perHour): bool
    {
        return RateLimiter::attempt('email-proof:'.hash('sha256', $key), $perHour, fn () => true, 3600) !== false;
    }

    /** The account or the change is saved by now: without the email, people can ask for another. */
    private static function mail(string $address, ConfirmEmailAddress|AddressHasAccount|EmailChangeStarted $mail): bool
    {
        try {
            Mail::to($address)->send($mail);
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        return true;
    }
}
