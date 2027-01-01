<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\EmailProof;
use App\Support\EmailProofResult;
use App\Support\RedirectPath;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Confirming an email address (card 7150); the rules are in EmailProof. */
class EmailVerificationController extends Controller
{
    /** In the session of someone who just signed up: the address they typed, and where they were going. */
    public const SENT_TO = 'email-proof.sent-to';

    public const REDIRECT = 'email-proof.redirect';

    /** "Check your email", after signing up, and for someone who tries something that needs it. */
    public function notice(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        $sentTo = $user === null ? $request->session()->get(self::SENT_TO) : $user->email;

        if ($sentTo === null) {
            return redirect()->route('login');
        }
        if ($user !== null && ! EmailProof::isMissing($user)) {
            return redirect()->route('home');
        }

        return Inertia::render('ConfirmEmailPage', [
            'sentTo' => $sentTo,
            'signedIn' => $user !== null,
            'hours' => EmailProof::LINK_HOURS,
            'redirect' => RedirectPath::sanitize($request->session()->get(self::REDIRECT)),
        ]);
    }

    /** The link in the email. It only works for someone signed in to the account it is for. */
    public function verify(Request $request, int $id, string $hash): RedirectResponse
    {
        $user = $request->user();

        if ($user === null) {
            return redirect()->route('login', ['redirect' => $request->getRequestUri()]);
        }

        if ($user->id !== $id) {
            return $this->back($request, 'This link is for another account. Sign out, sign in to that one, and open the link again.');
        }

        $result = $request->hasValidRelativeSignature() ? EmailProof::confirm($user, $hash) : EmailProofResult::Invalid;

        return match ($result) {
            EmailProofResult::Confirmed => redirect()->intended(route('home'))->with('message', 'Your email address is confirmed.'),
            EmailProofResult::Changed => redirect()->route('settings')->with('message', 'Your email address is changed.'),
            EmailProofResult::Taken => $this->back($request, 'That address belongs to another account, so yours keeps the one it has.'),
            EmailProofResult::Invalid => $this->back($request, 'This link has expired or was replaced. You can ask for a new one here.'),
        };
    }

    public function send(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->pending_email === null && $user->email_unverified_since === null) {
            return back();
        }
        // Somebody else's address: they have been told, and there is no link to send.
        if ($user->pending_email !== null && EmailProof::isTaken($user->pending_email, $user)) {
            EmailProof::tellOwner($user->pending_email);
        } elseif (! EmailProof::sendLink($user)) {
            throw ValidationException::withMessages(['throttle' => "We couldn't send another email right now. Please look in your spam folder, or try again in an hour."]);
        }

        return back()->with('message', 'We sent a new link.');
    }

    /** "Keep my address", in Settings. */
    public function cancelChange(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['pending_email' => null])->save();

        return back()->with('message', 'Your email address stays as it is.');
    }

    private function back(Request $request, string $message): RedirectResponse
    {
        return redirect()
            ->route(EmailProof::isMissing($request->user()) ? 'verification.notice' : 'settings')
            ->with('message', $message);
    }
}
