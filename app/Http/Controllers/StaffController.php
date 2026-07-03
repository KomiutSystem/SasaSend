<?php

namespace App\Http\Controllers;

use App\Http\Requests\Staff\StoreStaffRequest;
use App\Http\Requests\Staff\UpdateStaffRequest;
use App\Http\Resources\UserResource;
use App\Models\Rider;
use App\Models\User;
use App\Support\CurrentProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Staff management (HR) — provider-admin only.
 *
 * SACCOs and courier companies hire and fire branch staff quickly, so this
 * is built for fast turnover:
 *   - POST creates a manager/agent/rider pinned to a branch.
 *   - PATCH { status: suspended } is the instant "fired" switch — it also
 *     revokes every API token so access dies immediately, not at next login.
 *   - DELETE removes the account entirely.
 *
 * Guard rails:
 *   - Only manager/agent/rider accounts are manageable here. provider-admin
 *     and super-admin accounts are off limits (422).
 *   - Admins cannot suspend/delete themselves.
 *   - Cross-tenant access 404s (staff are looked up within the provider).
 */
class StaffController extends Controller
{
    /**
     * GET /staff — roster, filterable by role / branch / status / search.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $staff = $this->providerUsers()
            ->with(['branch', 'roles'])
            ->when($request->filled('role'), fn ($q) => $q->role($request->role))
            ->when($request->filled('branch_id'), fn ($q) => $q->where('branch_id', $request->branch_id))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($s) => $s
                ->where('name', 'like', "%{$request->search}%")
                ->orWhere('email', 'like', "%{$request->search}%")
                ->orWhere('phone', 'like', "%{$request->search}%")))
            ->orderBy('name')
            ->paginate(50);

        return UserResource::collection($staff);
    }

    /**
     * POST /staff — hire: create the account and hand out the role.
     */
    public function store(StoreStaffRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::create([
            'provider_id' => app(CurrentProvider::class)->id(),
            'branch_id'   => $data['branch_id'] ?? null,
            'name'        => $data['name'],
            'email'       => $data['email'],
            'phone'       => $data['phone'] ?? null,
            'password'    => $data['password'], // hashed by the model cast
            'status'      => User::STATUS_ACTIVE,
        ]);

        $user->assignRole($data['role']);

        // A rider hire needs a matching operational Rider row so they appear on
        // the Riders page and can be assigned to parcels / GPS-tracked.
        $this->syncRiderRecord($user);

        return (new UserResource($user->load('branch')))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * PATCH /staff/{id} — reassign branch/role, rename, reset password, or
     * suspend/reactivate. Suspension revokes all tokens immediately.
     */
    public function update(UpdateStaffRequest $request, int $id): UserResource
    {
        $user = $this->findManageable($id);
        $data = $request->validated();

        if (array_key_exists('role', $data)) {
            $user->syncRoles([$data['role']]);
            unset($data['role']);
        }

        $user->fill($data)->save();

        // Fired means fired NOW — kill every live token, not just future logins.
        if (($data['status'] ?? null) === User::STATUS_SUSPENDED) {
            $user->tokens()->delete();
        }

        // Keep the operational Rider row in step: a rename/suspend mirrors over,
        // gaining or losing the 'rider' role creates or removes it.
        $this->syncRiderRecord($user);

        return new UserResource($user->fresh()->load(['branch', 'roles']));
    }

    /**
     * DELETE /staff/{id} — remove the account and revoke all tokens.
     */
    public function destroy(int $id): JsonResponse
    {
        $user = $this->findManageable($id);

        // Remove their operational Rider row too (FK would only null it out).
        Rider::where('user_id', $user->id)->delete();

        $user->tokens()->delete();
        $user->delete();

        return response()->json(['message' => 'Staff member removed.']);
    }

    /**
     * Keep this user's operational Rider row in lockstep with their staff
     * record. A 'rider' staff member has exactly one Rider (created on demand,
     * updated in place); losing the role removes it. Non-riders are untouched.
     */
    private function syncRiderRecord(User $user): void
    {
        $rider = Rider::where('user_id', $user->id)->first();

        if (! $user->hasRole('rider')) {
            $rider?->delete();

            return;
        }

        $attributes = [
            'provider_id' => $user->provider_id,
            'name'        => $user->name,
            'phone'       => $user->phone ?? '',
            'status'      => $user->isSuspended() ? 'inactive' : 'active',
        ];

        if ($rider) {
            $rider->update($attributes);
        } else {
            Rider::create($attributes + ['user_id' => $user->id]);
        }
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * All users of the current provider.
     * (User is not BelongsToProvider-scoped; filter explicitly.)
     */
    private function providerUsers()
    {
        return User::query()->where('provider_id', app(CurrentProvider::class)->id());
    }

    /**
     * Resolve a staff member that this admin is allowed to manage:
     * same provider (else 404), not an admin account, not themselves.
     */
    private function findManageable(int $id): User
    {
        /** @var User $user */
        $user = $this->providerUsers()->findOrFail($id);

        if ($user->id === request()->user()->id) {
            abort(422, 'You cannot manage your own account from the staff roster.');
        }

        if ($user->hasAnyRole(['provider-admin', 'super-admin'])) {
            abort(422, 'Admin accounts cannot be managed from the staff roster.');
        }

        return $user;
    }
}
