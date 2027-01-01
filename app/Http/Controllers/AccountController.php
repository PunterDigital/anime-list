<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountDataExportService;
use App\Services\AccountDeletionService;
use App\Services\AuditTrail;
use App\Services\FeatureFlagService;
use App\Support\ClosedAccountSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Http\Requests\PasskeyVerificationRequest;
use Laravel\Passkeys\Support\WebAuthn;

/**
 * Deleting your own account, and bringing it back (card 6697).
 */
class AccountController extends Controller
{
    public function __construct(
        private readonly AccountDeletionService $accounts,
        private readonly FeatureFlagService $flags,
    ) {}

    public function close(Request $request): RedirectResponse
    {
        $user = $this->closableUser($request);
        $request->validate(['password' => ['bail', 'required', 'string', 'current_password']]);

        $this->closeAndSignOut($request, $user, $request->string('password')->toString());

        return redirect()->route('login');
    }

    /** Only this account's own passkeys, and always with the device's PIN or fingerprint. */
    public function passkeyOptions(Request $request, GenerateVerificationOptions $generate): JsonResponse
    {
        $options = $generate($this->closableUser($request));

        $request->session()->put('passkey.verification_options', WebAuthn::toJson($options));

        return response()->json(['options' => WebAuthn::toBrowserArray($options)]);
    }

    public function closeWithPasskey(PasskeyVerificationRequest $request, VerifyPasskey $verify): JsonResponse
    {
        $user = $this->closableUser($request);
        $verify($request->credential(), $request->verificationOptions(), $user);

        $this->closeAndSignOut($request, $user);

        return response()->json(['redirect' => route('login')]);
    }

    /** After the right password or passkey of a closed account. */
    public function showRestore(Request $request): Response|RedirectResponse
    {
        $user = ClosedAccountSession::user($request, $this->accounts);

        if ($user === null) {
            return redirect()->route('login');
        }

        return Inertia::render('RestoreAccountPage', [
            'name' => $user->name,
            'erased_on' => $this->accounts->erasedOn($user)->format('F j, Y'),
            'can_restore' => ! $user->closed_by_admin,
        ]);
    }

    /** Card 6933: all that's left to do with an account that an admin deleted. */
    public function download(Request $request, AccountDataExportService $export): JsonResponse|RedirectResponse
    {
        $user = ClosedAccountSession::user($request, $this->accounts);

        if ($user === null) {
            return redirect()->route('login');
        }

        app(AuditTrail::class)->account('data.downloaded', $user->id);

        return response()->json(
            $export->forUser($user),
            headers: [
                'Content-Disposition' => 'attachment; filename="anitrack-data.json"',
                'Cache-Control' => 'no-store, private',
            ],
            options: JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }

    public function restore(Request $request): RedirectResponse
    {
        $closed = ClosedAccountSession::user($request, $this->accounts);
        $remember = ClosedAccountSession::remember($request);
        ClosedAccountSession::forget($request);
        $user = $closed === null ? null : $this->accounts->restore($closed->id);

        if ($user === null) {
            return redirect()->route('login');
        }

        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();

        return redirect()->route('list')
            ->with('status', 'success')
            ->with('message', 'Welcome back! Your account is open again, with everything in it.');
    }

    private function closableUser(Request $request): User
    {
        $user = $request->user();

        abort_unless($this->flags->active('account-deletion', $user), 404);
        // An admin closing the only admin account would lock everyone out of Admin.
        abort_if($user->is_admin, 403);

        return $user;
    }

    private function closeAndSignOut(Request $request, User $user, ?string $password = null): void
    {
        Auth::guard('web')->logout();
        $this->accounts->close($user, $password);

        $request->session()->invalidate();
        Inertia::clearHistory();
        $request->session()->regenerateToken();
        $request->session()->flash('status', 'success');
        $request->session()->flash(
            'message',
            'Your account is closed. Changed your mind? Sign in before '.$this->accounts->erasedOn($user)->format('F j, Y').' to bring it back. After that, everything in it is erased.',
        );
    }
}
