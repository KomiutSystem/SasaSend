<?php

namespace App\Http\Controllers;

use App\Http\Requests\PickupPoint\StoreRequest;
use App\Http\Requests\PickupPoint\UpdateRequest;
use App\Http\Resources\PickupPointResource;
use App\Models\PickupPoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * CRUD for PickupPoint resources.
 *
 * All routes are under ['auth:sanctum', 'tenant'] middleware, so:
 *   - The user is authenticated.
 *   - CurrentProvider is bound from the authenticated user's provider_id.
 *   - The BelongsToProvider global scope auto-filters all PickupPoint queries.
 *
 * Route-model binding resolves PickupPoint within the current tenant's scope,
 * so a 404 is returned automatically when a point does not belong to the tenant.
 */
class PickupPointController extends Controller
{
    /**
     * GET /pickup-points
     * List all pickup points for the current provider.
     */
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', PickupPoint::class);

        $points = PickupPoint::query()
            ->orderBy('name')
            ->paginate(50);

        return PickupPointResource::collection($points);
    }

    /**
     * POST /pickup-points
     * Create a new pickup point for the current provider.
     */
    public function store(StoreRequest $request): PickupPointResource
    {
        $this->authorize('create', PickupPoint::class);

        $point = PickupPoint::create($request->validated());

        return new PickupPointResource($point);
    }

    /**
     * GET /pickup-points/{pickupPoint}
     * Show a single pickup point.
     */
    public function show(PickupPoint $pickupPoint): PickupPointResource
    {
        $this->authorize('view', $pickupPoint);

        return new PickupPointResource($pickupPoint);
    }

    /**
     * PUT/PATCH /pickup-points/{pickupPoint}
     * Update an existing pickup point.
     */
    public function update(UpdateRequest $request, PickupPoint $pickupPoint): PickupPointResource
    {
        $this->authorize('update', $pickupPoint);

        $pickupPoint->update($request->validated());

        return new PickupPointResource($pickupPoint->fresh());
    }

    /**
     * DELETE /pickup-points/{pickupPoint}
     * Delete a pickup point.
     */
    public function destroy(PickupPoint $pickupPoint): JsonResponse
    {
        $this->authorize('delete', $pickupPoint);

        $pickupPoint->delete();

        return response()->json(null, 204);
    }
}
