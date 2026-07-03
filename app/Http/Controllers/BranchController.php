<?php

namespace App\Http\Controllers;

use App\Http\Requests\Branch\StoreBranchRequest;
use App\Http\Requests\Branch\UpdateBranchRequest;
use App\Http\Resources\BranchResource;
use App\Models\Branch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Branch CRUD — provider-admin only (route middleware enforces the role).
 *
 * Tenant-scoped: BelongsToProvider auto-filters queries and route-model
 * binding 404s on branches of other tenants.
 */
class BranchController extends Controller
{
    /**
     * GET /branches — every branch with till + staff counts.
     */
    public function index(): AnonymousResourceCollection
    {
        $branches = Branch::query()
            ->with('tills')
            ->withCount(['tills', 'staff'])
            ->orderBy('name')
            ->paginate(50);

        return BranchResource::collection($branches);
    }

    /**
     * POST /branches
     */
    public function store(StoreBranchRequest $request): JsonResponse
    {
        $branch = Branch::create($request->validated());

        return (new BranchResource($branch))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * GET /branches/{branch}
     */
    public function show(Branch $branch): BranchResource
    {
        return new BranchResource($branch->load('tills')->loadCount(['tills', 'staff']));
    }

    /**
     * PATCH /branches/{branch}
     */
    public function update(UpdateBranchRequest $request, Branch $branch): BranchResource
    {
        $branch->update($request->validated());

        return new BranchResource($branch->fresh());
    }

    /**
     * DELETE /branches/{branch}
     */
    public function destroy(Branch $branch): JsonResponse
    {
        $branch->delete();

        return response()->json(['message' => 'Branch deleted.']);
    }
}
