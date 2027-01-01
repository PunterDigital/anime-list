<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\EmailProof;
use App\Support\RedirectPath;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('RegisterPage', [
            'redirect' => RedirectPath::sanitize($request->query('redirect')),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // Any way of typing the address will do: it is stored in lowercase (card 6687).
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower($request->input('email'))]);
        }

        $mustConfirm = EmailProof::on();

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'min:3', 'max:30', 'regex:/^[a-zA-Z0-9_-]+$/', 'unique:users'],
            'email' => ['required', 'string', 'email', 'max:255', ...($mustConfirm ? [] : ['unique:'.User::class])],
            'password' => ['required', 'string', 'confirmed', Rules\Password::defaults()],
        ], [
            'username.regex' => 'Username may only contain letters, numbers, hyphens, and underscores.',
        ]);

        // The page answers the same, so it doesn't say who has an account. The owner hears it by email.
        if ($mustConfirm && EmailProof::isTaken($request->email)) {
            // Takes as long as making the account.
            Hash::make($request->string('password'));
            EmailProof::tellOwner($request->email);

            return $this->checkYourEmail($request);
        }

        $user = User::create([
            'name' => $request->name,
            'username' => $request->username,
            'email' => $request->email,
            'password' => Hash::make($request->string('password')),
        ]);

        // Card 6664: the browser sends its time zone. One we don't know isn't worth refusing a
        // sign-up over: the account stays on UTC, and /schedule asks later.
        if (in_array($request->input('timezone'), timezone_identifiers_list(), true)) {
            $user->forceFill(['timezone' => $request->input('timezone'), 'timezone_chosen_at' => now()])->save();
        }

        if ($mustConfirm) {
            $user->forceFill(['email_unverified_since' => now()])->save();
        }

        event(new Registered($user));

        if ($mustConfirm) {
            EmailProof::sendLink($user);

            return $this->checkYourEmail($request);
        }

        Auth::login($user);

        $target = RedirectPath::sanitize($request->input('redirect'));

        return $target !== null ? redirect()->to($target) : redirect()->route('home');
    }

    /** Nobody is signed in here (card 7150): that would say whether there is a new account. */
    private function checkYourEmail(Request $request): RedirectResponse
    {
        $request->session()->put(EmailVerificationController::SENT_TO, $request->email);
        $request->session()->put(EmailVerificationController::REDIRECT, RedirectPath::sanitize($request->input('redirect')));

        return redirect()->route('verification.notice');
    }
}
