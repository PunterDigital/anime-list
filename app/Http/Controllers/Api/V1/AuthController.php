<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Requests\Api\V1\IssueTokenRequest;
use App\Models\User;
use App\Services\AuditTrail;
use App\Services\FeatureFlagService;
use App\Support\EmailProof;
use App\Support\IssuedToken;
use App\Support\NewApiToken;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(
        private readonly FeatureFlagService $flags,
    ) {}

    /**
     * Exchange credentials for a Sanctum personal access token.
     *
     * For third-party developers issuing a token for their own account, and for
     * versions of the Chrome extension before 0.2.0 (card 7098).
     */
    public function issueToken(IssueTokenRequest $request): JsonResponse
    {
        $user = User::where('email', $request->string('email')->lower()->toString())->first();

        if ($user === null) {
            // Takes as long as checking a password, so the time doesn't say who has an account (card 7150).
            Hash::make($request->string('password'));
        }

        if (! $user || ! Hash::check($request->string('password'), $user->password)) {
            event(new Failed('api', $user, []));

            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        if (! $this->flags->active('public-api', $user)) {
            return response()->json([
                'message' => 'The public API is not enabled for this account.',
            ], 403);
        }

        if (EmailProof::isMissing($user)) {
            return response()->json(['message' => EnsureEmailIsVerified::MESSAGE], 403);
        }

        return IssuedToken::response(
            $user,
            $request->string('device_name')->toString(),
            $request->validated('abilities', NewApiToken::ABILITIES),
        );
    }

    /**
     * List the authenticated user's active API tokens.
     */
    public function listTokens(Request $request): JsonResponse
    {
        $tokens = $request->user()->tokens()
            ->orderByDesc('last_used_at')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn ($token) => [
                'id' => $token->id,
                'device_name' => $token->name,
                'last_used_at' => $token->last_used_at?->toISOString(),
                'created_at' => $token->created_at->toISOString(),
                'abilities' => $token->abilities,
                'expires_at' => $token->expires_at?->toISOString(),
            ]);

        return response()->json(['data' => $tokens]);
    }

    /**
     * Revoke the token used to authenticate the current request.
     */
    public function revokeCurrentToken(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(null, 204);
    }

    /**
     * Revoke a specific token owned by the authenticated user.
     */
    public function revokeToken(Request $request, int $tokenId): JsonResponse
    {
        $deleted = $request->user()->tokens()->whereKey($tokenId)->delete();

        if ($deleted === 0) {
            return response()->json(['message' => 'Token not found.'], 404);
        }
        app(AuditTrail::class)->account('token.revoked', $request->user()->id, ['token' => $tokenId]);

        return response()->json(null, 204);
    }
}
