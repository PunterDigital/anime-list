<?php

namespace App\Support;

use App\Models\User;
use App\Services\AccountDeletionService;
use Illuminate\Http\Request;

/**
 * Someone gave the right password or passkey for a closed account (cards 6697 and 6933). They
 * are not signed in: the session only remembers, for a quarter of an hour, which account may be
 * brought back or downloaded from this browser.
 */
class ClosedAccountSession
{
    private const KEY = 'closed_account';

    private const SECONDS = 900;

    public static function put(Request $request, User $user, bool $remember): void
    {
        $request->session()->regenerate();
        $request->session()->put(self::KEY, ['id' => $user->id, 'remember' => $remember, 'at' => now()->timestamp]);
    }

    public static function user(Request $request, AccountDeletionService $accounts): ?User
    {
        $proof = $request->session()->get(self::KEY);

        return is_array($proof) && $proof['at'] > now()->timestamp - self::SECONDS
            ? $accounts->findClosedById($proof['id'])
            : null;
    }

    public static function remember(Request $request): bool
    {
        return (bool) $request->session()->get(self::KEY.'.remember', false);
    }

    public static function forget(Request $request): void
    {
        $request->session()->forget(self::KEY);
    }
}
