<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * A new API token as the sign-in endpoints answer it. The Chrome extension reads this shape
 * (chrome-extension/src/types/api.ts).
 */
class IssuedToken
{
    public static function response(User $user, string $name): JsonResponse
    {
        $token = $user->createToken($name);

        return response()->json([
            'token' => $token->plainTextToken,
            'token_id' => $token->accessToken->id,
            'device_name' => $token->accessToken->name,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
            ],
        ], 201);
    }
}
