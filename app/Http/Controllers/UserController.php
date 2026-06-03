<?php

namespace App\Http\Controllers;

use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\CurrentProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    /**
     * GET /users
     *
     * List all users belonging to the current provider.
     * Only provider-admins may access this; enforced by UserPolicy via route.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', User::class);

        $providerId = app(CurrentProvider::class)->id();

        $users = User::where('provider_id', $providerId)
            ->with('roles')
            ->paginate(25);

        return UserResource::collection($users);
    }

    /**
     * POST /users
     *
     * Create a new user within the current provider's tenant.
     * Assigns the requested role (provider-admin, agent, or rider).
     */
    public function store(StoreUserRequest $request): JsonResponse
    {
        $this->authorize('create', User::class);

        $providerId = app(CurrentProvider::class)->id();

        $user = User::create([
            'name'        => $request->input('name'),
            'email'       => $request->input('email'),
            'password'    => Hash::make($request->input('password')),
            'provider_id' => $providerId,
        ]);

        $user->assignRole($request->input('role'));

        return (new UserResource($user->load('roles')))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * GET /users/{user}
     *
     * Show a single user belonging to the current provider.
     */
    public function show(User $user): UserResource
    {
        $this->authorize('view', $user);

        return new UserResource($user->load('roles'));
    }

    /**
     * PUT/PATCH /users/{user}
     *
     * Update a user's profile and/or role within the current provider.
     */
    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        $this->authorize('update', $user);

        $data = $request->only(['name', 'email']);

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->input('password'));
        }

        $user->update($data);

        if ($request->filled('role')) {
            $user->syncRoles([$request->input('role')]);
        }

        return new UserResource($user->fresh()->load('roles'));
    }

    /**
     * DELETE /users/{user}
     *
     * Deactivate a user: revoke all their API tokens so they can no longer
     * authenticate. The user record is retained (no hard-delete) so that
     * historical data integrity (parcels, events, etc.) is preserved.
     *
     * Without a dedicated `active` column in V1 (no migration assigned to
     * this module), token-revocation is the deactivation mechanism.
     */
    public function destroy(User $user): JsonResponse
    {
        $this->authorize('delete', $user);

        // Revoke all Sanctum tokens — effectively deactivating the user.
        $user->tokens()->delete();

        return response()->json(['message' => 'User deactivated successfully.'], 200);
    }
}
