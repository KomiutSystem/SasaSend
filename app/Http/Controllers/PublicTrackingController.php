<?php

namespace App\Http\Controllers;

use App\Http\Resources\TrackingResource;
use App\Models\Parcel;

/**
 * Public parcel tracking — no authentication required.
 *
 * The parcel lookup deliberately bypasses the BelongsToProvider global scope
 * because there is no authenticated provider in this context (public endpoint).
 * We use withoutGlobalScopes() so the lookup works across all tenants.
 *
 * PII is scrubbed by TrackingResource (masked names, no phones).
 */
class PublicTrackingController extends Controller
{
    /**
     * GET /track/{code}
     *
     * Returns public-safe parcel status + tracking event timeline.
     * No authentication or tenant middleware.
     *
     * @param  string  $code  The parcel tracking code (e.g. SS-ABCD1234)
     * @return TrackingResource
     *
     * @throws ModelNotFoundException  404 when the code does not exist
     */
    public function show(string $code): TrackingResource
    {
        /** @var Parcel $parcel */
        $parcel = Parcel::withoutGlobalScopes()
            ->with([
                'trackingEvents' => fn ($query) => $query
                    ->withoutGlobalScopes()
                    ->orderBy('occurred_at'),
            ])
            ->where('tracking_code', $code)
            ->firstOrFail();

        return new TrackingResource($parcel);
    }
}
