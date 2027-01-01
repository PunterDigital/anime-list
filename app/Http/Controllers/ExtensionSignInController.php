<?php

namespace App\Http\Controllers;

use App\Services\FeatureFlagService;
use App\Support\ExtensionSignIn;
use App\Support\IssuedToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Signing in to the Chrome extension without giving it the password (card 7098). The extension
 * opens show(), the person approves, and Chrome hands the code in the return address to the
 * extension, which swaps it for an API token.
 */
class ExtensionSignInController extends Controller
{
    private const TOKEN_NAME = 'Chrome Extension';

    public function __construct(
        private readonly FeatureFlagService $flags,
    ) {}

    public function show(Request $request): Response|RedirectResponse
    {
        $asked = $this->asked($request);

        // With the address in `redirect`, signing up instead leads back here as well.
        if ($request->user() === null) {
            return redirect()->route('login', ['redirect' => $request->getRequestUri()]);
        }

        abort_unless($this->flags->active('public-api', $request->user()), 403);

        return Inertia::render('ConnectExtensionPage', [
            'account' => $request->user()->email,
            'asked' => $asked,
            'csrfToken' => csrf_token(),
            'action' => route('extension.approve', absolute: false),
            'cancelUrl' => $this->back($asked, ['error' => 'access_denied']),
        ]);
    }

    public function approve(Request $request): RedirectResponse
    {
        $asked = $this->asked($request);
        abort_unless($this->flags->active('public-api', $request->user()), 403);

        $code = ExtensionSignIn::issue($request->user(), $asked['redirect_uri'], $asked['code_challenge']);

        return redirect()->away($this->back($asked, ['code' => $code]));
    }

    public function token(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:128'],
            'code_verifier' => ['required', 'string', 'min:43', 'max:128'],
            'redirect_uri' => ['required', 'string', 'max:255'],
        ]);

        $user = ExtensionSignIn::redeem($data['code'], $data['redirect_uri'], $data['code_verifier']);

        if ($user === null || ! $this->flags->active('public-api', $user)) {
            return response()->json(['message' => 'This sign-in has expired. Please try again.'], 400);
        }

        return IssuedToken::response($user, self::TOKEN_NAME);
    }

    /**
     * What the extension asked for. Anything that isn't ours gets a 404, never a redirect.
     *
     * @return array{redirect_uri: string, code_challenge: string, state: string}
     */
    private function asked(Request $request): array
    {
        $asked = [];
        foreach (['redirect_uri', 'code_challenge', 'state'] as $name) {
            $value = $request->input($name);
            abort_unless(is_string($value), 404);
            $asked[$name] = $value;
        }

        abort_unless(
            ExtensionSignIn::isOurs($asked['redirect_uri'])
                && preg_match(ExtensionSignIn::CHALLENGE, $asked['code_challenge']) === 1
                && preg_match('/^[A-Za-z0-9_-]{16,128}$/D', $asked['state']) === 1,
            404,
        );

        return $asked;
    }

    /**
     * @param  array{redirect_uri: string, state: string}  $asked
     * @param  array<string, string>  $answer
     */
    private function back(array $asked, array $answer): string
    {
        return $asked['redirect_uri'].'?'.http_build_query([...$answer, 'state' => $asked['state']]);
    }
}
