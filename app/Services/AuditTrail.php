<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Laravel\Passkeys\Passkeys;
use Laravel\Passport\AuthCode;
use Laravel\Passport\Passport;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Throwable;

/**
 * Who did what, for AuditEvent::KEEP_DAYS days (card 7113). Only ids: no name, address, IP or
 * anything that was typed. Read it with `php artisan audit:list`.
 *
 * What admins do is always kept. What happens to people's own accounts (sign-ins, changed
 * passwords, tokens) is kept once the `security-events` flag is on, because the privacy policy
 * has to name it first.
 */
class AuditTrail
{
    public const FLAG = 'security-events';

    public function __construct(private readonly FeatureFlagService $flags) {}

    /**
     * Something an admin did, or the command line (no actor).
     *
     * @param  array<string, mixed>  $details
     */
    public function admin(string $event, ?string $subject = null, array $details = [], ?int $aboutUser = null): void
    {
        $this->write([
            'user_id' => $aboutUser,
            'actor_id' => Auth::guard('web')->id(),
            'event' => Str::limit($event, 77),
            'subject' => $subject === null ? null : Str::limit($subject, 250),
            'details' => $details ?: null,
        ]);
    }

    /**
     * Something that happened to somebody's own account.
     *
     * @param  array<string, mixed>  $details
     */
    public function account(string $event, ?int $userId, array $details = []): void
    {
        try {
            if (! $this->flags->active(self::FLAG, null)) {
                return;
            }
        } catch (Throwable $e) {
            report($e);

            return;
        }

        $this->write(['user_id' => $userId, 'event' => $event, 'details' => $details ?: null]);
    }

    /** Sign-ins, tokens, passkeys and the address, wherever in the app they change. */
    public static function listen(): void
    {
        $account = fn (string $event, mixed $userId, array $details = []) => app(self::class)->account($event, $userId === null ? null : (int) $userId, $details);

        Event::listen(function (Login $event) use ($account) {
            $guard = Auth::guard('web');
            // "Keep me signed in" makes a new session by itself, and a new password signs the same
            // browser in again: nobody signed in then.
            if (! $guard->viaRemember() && ! ($guard->hasUser() && $guard->id() === $event->user->getAuthIdentifier())) {
                $account('sign-in', $event->user->getAuthIdentifier());
            }
        });
        Event::listen(fn (Failed $event) => $account('sign-in.failed', $event->user?->getAuthIdentifier()));
        Event::listen(fn (Lockout $event) => $account('sign-in.locked', null));
        Event::listen(fn (Logout $event) => $event->user === null ? null : $account('sign-out', $event->user->getAuthIdentifier()));
        Event::listen(fn (PasswordReset $event) => $account('password.reset', $event->user->getAuthIdentifier()));

        User::updated(function (User $user) use ($account) {
            if ($user->wasChanged('email')) {
                $account('email.changed', $user->id);
            }
        });

        /** @var class-string<PersonalAccessToken> $token */
        $token = Sanctum::$personalAccessTokenModel;
        $token::created(fn (PersonalAccessToken $token) => $account('token.created', $token->tokenable_id, ['token' => $token->id]));
        $token::deleted(fn (PersonalAccessToken $token) => $account('token.revoked', $token->tokenable_id, ['token' => $token->id]));

        $passkey = Passkeys::passkeyModel();
        $passkey::created(fn ($passkey) => $account('passkey.added', $passkey->user_id, ['passkey' => $passkey->id]));
        $passkey::deleted(fn ($passkey) => $account('passkey.removed', $passkey->user_id, ['passkey' => $passkey->id]));

        // One for each time somebody allows an app; its access is renewed without a new code.
        $code = Passport::authCodeModel();
        $code::created(fn (AuthCode $code) => $account('app.connected', $code->user_id, ['app' => $code->client_id]));
    }

    /**
     * The request goes on when this fails: a full table must not keep people from signing in.
     *
     * @param  array<string, mixed>  $row
     */
    private function write(array $row): void
    {
        try {
            AuditEvent::create($row);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
