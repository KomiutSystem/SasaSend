<?php

namespace App\Http\Controllers;

use App\Enums\LegStatus;
use App\Http\Requests\ParcelLeg\StoreParcelLegRequest;
use App\Http\Requests\ParcelLeg\UpdateParcelLegRequest;
use App\Http\Resources\ParcelLegResource;
use App\Models\Parcel;
use App\Models\ParcelLeg;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Manages the routing legs of a parcel.
 *
 * Routes are nested under a parcel: /parcels/{code}/legs
 *
 * The parcel is identified by its `tracking_code` (public-friendly slug).
 * Tenant isolation is provided at three layers:
 *   1. BelongsToProvider global scope on both Parcel and ParcelLeg.
 *   2. Policy checks via $this->authorize().
 *   3. StoreParcelLegRequest validates that any pickup-point ids belong to the provider.
 */
class ParcelLegController extends Controller
{
    /**
     * GET /parcels/{code}/legs
     * List all legs for a parcel, ordered by sequence.
     */
    public function index(Request $request, string $code): AnonymousResourceCollection
    {
        $parcel = Parcel::where('tracking_code', $code)->firstOrFail();

        $this->authorize('viewAny', ParcelLeg::class);

        $legs = ParcelLeg::where('parcel_id', $parcel->id)
            ->orderBy('sequence')
            ->get();

        return ParcelLegResource::collection($legs);
    }

    /**
     * POST /parcels/{code}/legs
     * Add a new leg to the parcel.
     */
    public function store(StoreParcelLegRequest $request, string $code): JsonResponse
    {
        $parcel = Parcel::where('tracking_code', $code)->firstOrFail();

        $this->authorize('create', ParcelLeg::class);

        $leg = ParcelLeg::create(array_merge(
            $request->validated(),
            [
                'parcel_id' => $parcel->id,
                'status'    => LegStatus::Pending->value,
            ]
        ));

        return (new ParcelLegResource($leg))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * GET /parcels/{code}/legs/{leg}
     * Show a single leg.
     */
    public function show(Request $request, string $code, ParcelLeg $leg): ParcelLegResource
    {
        // Ensure the leg belongs to the parcel in the route (extra safety).
        $parcel = Parcel::where('tracking_code', $code)->firstOrFail();
        abort_unless($leg->parcel_id === $parcel->id, 404);

        $this->authorize('view', $leg);

        return new ParcelLegResource($leg);
    }

    /**
     * PATCH /parcels/{code}/legs/{leg}
     * Update a leg — including advancing its status.
     *
     * When a `status` field is included, the state-machine transition guard runs:
     * if the requested status is not a legal transition from the current status,
     * the request is rejected with 422.
     *
     * Idempotency: requesting the same status that the leg is already in is a no-op
     * (returns 200 with the unchanged resource).
     */
    public function update(UpdateParcelLegRequest $request, string $code, ParcelLeg $leg): ParcelLegResource
    {
        $parcel = Parcel::where('tracking_code', $code)->firstOrFail();
        abort_unless($leg->parcel_id === $parcel->id, 404);

        $this->authorize('update', $leg);

        $validated = $request->validated();

        if (isset($validated['status'])) {
            $newStatus = LegStatus::from($validated['status']);

            // Idempotent: same status → no-op, skip transition guard.
            if ($newStatus !== $leg->status) {
                if (! $leg->canTransitionTo($newStatus)) {
                    abort(422, "Cannot transition leg from '{$leg->status->value}' to '{$newStatus->value}'.");
                }
            } else {
                // Remove status from the update payload; nothing to change.
                unset($validated['status']);
            }
        }

        $leg->update($validated);

        return new ParcelLegResource($leg->fresh());
    }

    /**
     * DELETE /parcels/{code}/legs/{leg}
     * Delete a leg (provider-admin only).
     */
    public function destroy(Request $request, string $code, ParcelLeg $leg): JsonResponse
    {
        $parcel = Parcel::where('tracking_code', $code)->firstOrFail();
        abort_unless($leg->parcel_id === $parcel->id, 404);

        $this->authorize('delete', $leg);

        $leg->delete();

        return response()->json(null, 204);
    }
}
