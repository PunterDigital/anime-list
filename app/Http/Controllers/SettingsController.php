<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateApiTokenRequest;
use App\Http\Requests\UpdatePasswordRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Services\AuditTrail;
use App\Services\FeatureFlagService;
use App\Support\ConnectedApps;
use App\Support\EmailProof;
use App\Support\NewApiToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function __construct(
        private readonly FeatureFlagService $flags,
    ) {}

    public function show(Request $request): Response
    {
        $user = $request->user();

        $publicApiEnabled = $this->flags->active('public-api', $user);

        return Inertia::render('SettingsPage', [
            'timezones' => timezone_identifiers_list(),
            'publicApiEnabled' => $publicApiEnabled,
            'apiTokens' => $publicApiEnabled ? $this->tokensFor($user) : [],
            'passkeys' => $this->passkeysFor($user),
            'mcpUrl' => route('mcp'),
            'connectedApps' => ConnectedApps::for($user),
            'emailProof' => [
                'missing' => EmailProof::isMissing($user),
                'new_address' => EmailProof::on() ? $user->pending_email : null,
            ],
        ]);
    }

    public function updateProfile(UpdateProfileRequest $request): RedirectResponse
    {
        $user = $request->user();

        if ($request->changesEmail() && EmailProof::on()) {
            $user->update($request->safe()->except('current_password', 'email'));
            $sent = EmailProof::startChange($user, $request->validated('email'));

            return back()->with('message', $sent
                ? 'Profile updated. Open the link we sent to your new email address to change it.'
                : "Profile updated, but we couldn't send the link to your new email address. Please try again in an hour.");
        }

        if ($request->changesEmail()) {
            $user->forceFill(['pending_email' => null]);
        }
        $user->update($request->safe()->except('current_password'));

        return back()->with('message', 'Profile updated successfully.');
    }

    /**
     * Who can see the list, on its own (card 6662): My List used to send only
     * this value to updateProfile(), which refused it for the missing name.
     */
    public function updateListVisibility(Request $request): JsonResponse
    {
        $validated = $request->validate(['list_is_public' => ['required', 'boolean']]);

        $request->user()->update($validated);

        return response()->json(['list_is_public' => $request->user()->list_is_public]);
    }

    /**
     * The answer to "Show times in ...?" on /schedule (card 6664). UTC is an answer too: it is
     * remembered, so nobody is asked twice.
     */
    public function updateTimezone(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'timezone' => ['required', 'string', Rule::in(timezone_identifiers_list())],
        ]);

        $request->user()->forceFill([...$validated, 'timezone_chosen_at' => now()])->save();

        return response()->json($validated);
    }

    /**
     * A new password signs the account out everywhere else (card 5529): other
     * browsers through AuthenticateSession in the web group (their session's
     * password hash no longer matches), and every API token, the Chrome
     * extension's included, is revoked. This session stays signed in.
     */
    public function updatePassword(UpdatePasswordRequest $request): RedirectResponse
    {
        $user = $request->user();

        // All of it or nothing (card 7121): a new password with an old token still working would
        // look like everything else was signed out.
        $revoked = DB::transaction(function () use ($user, $request): int {
            $user->forceFill([
                'password' => $request->validated('password'),
                // Ends "Keep me signed in" in every browser (card 6689), and a reset link
                // that is still open.
                'remember_token' => Str::random(60),
                // Somebody else may have started a change of address (card 7150).
                'pending_email' => null,
            ])->save();
            Password::deleteToken($user);
            ConnectedApps::disconnectAll($user);

            return $user->tokens()->delete();
        });
        app(AuditTrail::class)->account('password.changed', $user->id);

        // This browser keeps the choice it made: its cookie holds the old password's hash.
        if ($request->hasCookie(Auth::guard('web')->getRecallerName())) {
            Auth::guard('web')->login($user, remember: true);
        }

        $message = 'Password updated. You were signed out on your other devices';

        return back()->with('message', $message.($revoked > 0 ? ', and your API tokens were revoked.' : '.'));
    }

    /**
     * Confirms the password for the next few hours (auth.password_timeout), for
     * actions that need it, such as adding a passkey (card 5529).
     */
    public function confirmPassword(Request $request): JsonResponse
    {
        $request->validate([
            'password' => ['bail', 'required', 'string', 'current_password'],
        ]);

        $request->session()->passwordConfirmed();

        return response()->json(['confirmed' => true]);
    }

    /**
     * Mint a new Sanctum personal access token for the authenticated user.
     * The plain-text token is only in this answer (card 7140): it isn't kept in
     * the session, and the page doesn't get it as a prop, which the browser would
     * keep in its history.
     */
    public function createApiToken(CreateApiTokenRequest $request): JsonResponse
    {
        abort_unless($this->flags->active('public-api', $request->user()), 403);

        $new = NewApiToken::make($request->user(), $request->validated('name'), $request->validated('abilities'));

        $new->accessToken->forceFill([
            'last_used_ip' => $request->ip(),
            'last_used_user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
        ])->saveQuietly();

        return response()->json([
            'name' => $new->accessToken->name,
            'plain_text' => $new->plainTextToken,
        ], 201, ['Cache-Control' => 'no-store, private']);
    }

    public function destroyApiToken(Request $request, int $token): RedirectResponse
    {
        abort_unless($this->flags->active('public-api', $request->user()), 403);

        $deleted = $request->user()->tokens()->whereKey($token)->delete();

        abort_if($deleted === 0, 404);
        app(AuditTrail::class)->account('token.revoked', $request->user()->id, ['token' => $token]);

        return back()->with('message', 'API token revoked.');
    }

    public function disconnectApp(Request $request, string $client): RedirectResponse
    {
        abort_unless(ConnectedApps::disconnect($request->user(), $client), 404);
        app(AuditTrail::class)->account('app.disconnected', $request->user()->id, ['app' => $client]);

        return back()->with('message', 'App disconnected.');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function passkeysFor($user): array
    {
        return $user->passkeys()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn ($passkey) => [
                'id' => (string) $passkey->id,
                'alias' => $passkey->name,
                'enabled' => true,
                'created_at' => $passkey->created_at?->toISOString(),
                'last_used_at' => $passkey->last_used_at?->toISOString(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function tokensFor($user): array
    {
        return $user->tokens()
            ->orderByDesc('last_used_at')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn ($token) => [
                'id' => $token->id,
                'name' => $token->name,
                'last_used_at' => $token->last_used_at?->toISOString(),
                'last_used_ip' => $token->last_used_ip,
                'last_used_user_agent' => $token->last_used_user_agent,
                'created_at' => $token->created_at->toISOString(),
                'can_read' => $token->can(NewApiToken::READ),
                'can_write' => $token->can(NewApiToken::WRITE),
                // null: made before card 7145, so it ends only when it isn't used.
                'expires_at' => $token->expires_at?->toISOString(),
            ])
            ->values()
            ->all();
    }
}
