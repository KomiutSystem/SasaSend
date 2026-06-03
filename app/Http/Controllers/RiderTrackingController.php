<?php

namespace App\Http\Controllers;

use App\Events\RiderLocationUpdated;
use App\Models\Parcel;
use App\Models\ParcelLocationPing;
use App\Models\Rider;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Real-time rider tracking (spec §11).
 *
 *  - assign()         provider staff assign a rider + mint a delivery token
 *  - pushLocation()   the rider PWA posts GPS pings (token auth, no login)
 *  - latestLocation() public latest position for a tracking code
 *  - riderPage()      minimal rider PWA (Geolocation -> pushLocation)
 *
 * Privacy: live position is exposed/broadcast ONLY while the parcel is
 * out_for_delivery, and never carries the rider's identity or phone.
 */
class RiderTrackingController extends Controller
{
    // -------------------------------------------------------------------------
    // Provider staff: assign a rider (auth:sanctum + tenant)
    // -------------------------------------------------------------------------

    public function assign(Request $request, string $code): JsonResponse
    {
        // Tenant-scoped lookup (global scope filters to the current provider).
        $parcel = Parcel::where('tracking_code', $code)->firstOrFail();

        $this->authorize('assignRider', $parcel);

        $validated = $request->validate([
            'rider_id' => ['required', 'integer'],
        ]);

        // Rider lookup is tenant-scoped too, so a cross-tenant rider_id 404s.
        $rider = Rider::findOrFail($validated['rider_id']);

        $token = $parcel->assignRider($rider);

        return response()->json([
            'data' => [
                'tracking_code'     => $parcel->tracking_code,
                'assigned_rider_id' => $rider->id,
                'delivery_token'    => $token,
                'rider_link'        => url('/rider/'.$token),
            ],
            'message' => 'Rider assigned. Share the rider_link so the rider can stream their location.',
        ], 201);
    }

    // -------------------------------------------------------------------------
    // Rider PWA: post a GPS ping (token capability — no auth, no tenant scope)
    // -------------------------------------------------------------------------

    public function pushLocation(Request $request, string $token): JsonResponse
    {
        $parcel = $this->parcelForToken($token);

        if (! $parcel->isLiveTrackable()) {
            throw ValidationException::withMessages([
                'state' => 'Location tracking is only active while the parcel is out for delivery.',
            ]);
        }

        $validated = $request->validate([
            'lat'      => ['required', 'numeric', 'between:-90,90'],
            'lng'      => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0'],
        ]);

        $recordedAt = now();

        // provider_id set explicitly: there is no authenticated tenant context here.
        ParcelLocationPing::create([
            'provider_id' => $parcel->provider_id,
            'parcel_id'   => $parcel->id,
            'rider_id'    => $parcel->assigned_rider_id,
            'lat'         => $validated['lat'],
            'lng'         => $validated['lng'],
            'accuracy'    => $validated['accuracy'] ?? null,
            'recorded_at' => $recordedAt,
        ]);

        event(new RiderLocationUpdated(
            trackingCode: $parcel->tracking_code,
            lat: (float) $validated['lat'],
            lng: (float) $validated['lng'],
            recordedAt: $recordedAt->toIso8601String(),
        ));

        return response()->json(['status' => 'ok'], 201);
    }

    // -------------------------------------------------------------------------
    // Public: latest position for a tracking code (no auth)
    // -------------------------------------------------------------------------

    public function latestLocation(string $code): JsonResponse
    {
        $parcel = Parcel::withoutGlobalScopes()
            ->where('tracking_code', $code)
            ->firstOrFail();

        if (! $parcel->isLiveTrackable()) {
            return response()->json([
                'tracking' => false,
                'state'    => $parcel->state->value,
                'location' => null,
            ]);
        }

        $ping = $parcel->locationPings()
            ->withoutGlobalScopes()
            ->latest('recorded_at')
            ->first();

        return response()->json([
            'tracking' => true,
            'state'    => $parcel->state->value,
            'channel'  => 'parcel.'.$parcel->tracking_code,
            'location' => $ping ? [
                'lat'         => (float) $ping->lat,
                'lng'         => (float) $ping->lng,
                'recorded_at' => $ping->recorded_at->toIso8601String(),
            ] : null,
        ]);
    }

    // -------------------------------------------------------------------------
    // Rider PWA page (web)
    // -------------------------------------------------------------------------

    public function riderPage(string $token): View
    {
        $parcel = $this->parcelForToken($token);

        return view('rider.track', [
            'token'        => $token,
            'trackingCode' => $parcel->tracking_code,
            'trackable'    => $parcel->isLiveTrackable(),
        ]);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function parcelForToken(string $token): Parcel
    {
        return Parcel::withoutGlobalScopes()
            ->where('delivery_token', $token)
            ->firstOrFail();
    }
}
