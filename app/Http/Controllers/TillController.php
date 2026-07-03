<?php

namespace App\Http\Controllers;

use App\Http\Requests\Till\StoreTillRequest;
use App\Http\Requests\Till\UpdateTillRequest;
use App\Http\Resources\TillResource;
use App\Models\Branch;
use App\Models\Till;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

/**
 * Till management, role-scoped:
 *
 *   provider-admin — sees and manages every till of the tenant.
 *   manager        — sees and manages ONLY their own branch's tills; any
 *                    till they create is pinned to their branch regardless
 *                    of what branch_id they send.
 *
 * Tenant-scoped via BelongsToProvider on Till.
 */
class TillController extends Controller
{
    /**
     * GET /tills
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $tills = $this->visibleTills($request->user())
            ->with('branch')
            ->orderBy('name')
            ->paginate(50);

        return TillResource::collection($tills);
    }

    /**
     * POST /tills — admins choose the branch; managers get their own.
     */
    public function store(StoreTillRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        $branchId = $user->hasRole('provider-admin')
            ? ($data['branch_id'] ?? null)
            : $this->requireOwnBranch($user); // managers: always their branch

        if ($branchId === null) {
            throw ValidationException::withMessages([
                'branch_id' => 'A till must belong to a branch.',
            ]);
        }

        // The branch must exist within this tenant (global scope filters it).
        $branch = Branch::findOrFail($branchId);

        $till = Till::create([
            'branch_id'   => $branch->id,
            'name'        => $data['name'],
            'till_number' => $data['till_number'],
        ]);

        return (new TillResource($till->load('branch')))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * PATCH /tills/{till}
     */
    public function update(UpdateTillRequest $request, Till $till): TillResource
    {
        $this->guardTillAccess($request->user(), $till);

        $till->update($request->validated());

        return new TillResource($till->fresh()->load('branch'));
    }

    /**
     * DELETE /tills/{till}
     */
    public function destroy(Request $request, Till $till): JsonResponse
    {
        $this->guardTillAccess($request->user(), $till);

        $till->delete();

        return response()->json(['message' => 'Till deleted.']);
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * The tills this user may see: all for admins, own branch for managers.
     */
    private function visibleTills(User $user)
    {
        $query = Till::query();

        if (! $user->hasRole('provider-admin')) {
            $query->where('branch_id', $this->requireOwnBranch($user));
        }

        return $query;
    }

    /**
     * Managers may only touch tills of their own branch.
     */
    private function guardTillAccess(User $user, Till $till): void
    {
        if ($user->hasRole('provider-admin')) {
            return;
        }

        if ($till->branch_id !== $this->requireOwnBranch($user)) {
            abort(403, 'You may only manage tills of your own branch.');
        }
    }

    private function requireOwnBranch(User $user): int
    {
        if ($user->branch_id === null) {
            abort(422, 'You are not assigned to a branch. Ask your administrator.');
        }

        return $user->branch_id;
    }
}
