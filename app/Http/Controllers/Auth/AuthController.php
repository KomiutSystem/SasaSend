<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /**
     * POST /auth/login
     *
     * Validates credentials and issues a Sanctum token.
     * Returns the token and the authenticated user resource.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->only('email', 'password');

        // Validate credentials WITHOUT establishing a session (web guard) login.
        // A stateful session login would make subsequent token requests resolve
        // as a TransientToken, which can't be revoked on logout.
        $user = User::where('email', $credentials['email'])->first();

        if ($user === null || ! Hash::check($credentials['password'], $user->password)) {
            return response()->json([
                'message' => 'Invalid credentials.',
            ], 401);
        }

        // Suspended staff (fired/off-boarded) are locked out immediately,
        // even with valid credentials.
        if ($user->isSuspended()) {
            return response()->json([
                'message' => 'This account has been suspended. Contact your administrator.',
            ], 403);
        }

        $token = $user->createToken('api')->plainTextToken;

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => new UserResource($user),
        ], 200);
    }

    /**
     * POST /auth/logout
     *
     * Revokes the current Sanctum token.
     */
    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();

        if ($token instanceof \Laravel\Sanctum\PersonalAccessToken) {
            $token->delete();
        }

        return response()->json(['message' => 'Logged out successfully.'], 200);
    }

    /**
     * GET /me
     *
     * Returns the authenticated user's profile.
     */
    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->load('provider'));
    }
}
