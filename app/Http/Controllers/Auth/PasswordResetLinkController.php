<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Jobs\SendPasswordResetLink;
use App\Support\MailDelivery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Forgot password?" (card 6669).
 */
class PasswordResetLinkController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('ForgotPasswordPage', [
            'mailWorks' => MailDelivery::isSetUp(),
            'expiresInMinutes' => (int) config('auth.passwords.users.expire'),
        ]);
    }

    /**
     * The answer never says whether the address has an account.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        if (! MailDelivery::isSetUp()) {
            Log::error('A password reset was asked for, but MAIL_MAILER does not deliver email.');

            throw ValidationException::withMessages([
                'email' => "We can't send email at the moment. Please write to us on the contact page.",
            ]);
        }

        SendPasswordResetLink::dispatch(Str::lower($data['email']));

        return back();
    }
}
