<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ConnectedApps;
use App\Support\EmailProof;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The page behind the link in the password reset email (card 6669).
 */
class NewPasswordController extends Controller
{
    public function create(Request $request, string $token): Response
    {
        $email = $request->query('email');

        return Inertia::render('ResetPasswordPage', [
            'token' => $token,
            'email' => is_string($email) ? $email : '',
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'confirmed', Rules\Password::defaults()],
        ]);

        $hadPasskeys = false;
        $status = Password::reset(
            [...$data, 'email' => Str::lower($data['email'])],
            function (User $user, string $password) use (&$hadPasskeys): void {
                $wasUnconfirmed = $user->email_unverified_since !== null;

                // All of it or nothing (card 7121): after an error the link can be used again.
                $hadPasskeys = DB::transaction(function () use ($user, $password): bool {
                    $user->forceFill([
                        'password' => $password,
                        'remember_token' => Str::random(60),
                        ...EmailProof::afterReset($user),
                    ])->save();

                    // Signed-in browsers end through AuthenticateSession (the
                    // password hash changed); API tokens are revoked here (card 5529).
                    $user->tokens()->delete();
                    ConnectedApps::disconnectAll($user);

                    // A passkey signs in without the password, so one that someone else added
                    // would survive the reset (card 7109).
                    return $user->passkeys()->delete() > 0;
                });

                event(new PasswordReset($user));
                if ($wasUnconfirmed) {
                    EmailProof::countScores($user);
                }
            }
        );

        // One answer for every failure: "no such user" would say which addresses have an account.
        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'token' => 'This link has expired or was already used. Ask for a new one.',
            ]);
        }

        // The link also works in a browser that is still signed in: start clean there.
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        Inertia::clearHistory();
        $request->session()->regenerateToken();

        return redirect()->route('login')
            ->with('status', 'success')
            ->with('message', $hadPasskeys
                ? 'Your password is changed and your passkeys are removed. Sign in with the new password, then add your passkey again in Settings.'
                : 'Your password is changed. Sign in with the new one.');
    }
}
